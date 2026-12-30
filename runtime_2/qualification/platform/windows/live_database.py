"""Run from WSL. Keep MariaDB in a private temporary directory with --skip-networking."""

from pathlib import Path
import selectors
import socket
import struct
import subprocess
import sys
import tempfile


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parents[3] / 'compiler/tests'))
from database_desktop_native import private_database


def win(path):
    return subprocess.check_output(['wslpath', '-w', Path(path).resolve()], text=True).strip()


def relay(process, sock):
    # A zero-length packet opens or closes a stream. Stream zero ends the replay.
    def receive(size):
        data = bytearray()
        while len(data) < size:
            chunk = process.stdout.read(size - len(data))
            if not chunk:
                raise EOFError('Windows process ended without closing the transport')
            data.extend(chunk)
        return bytes(data)

    def send(data):
        while data:
            data = data[process.stdin.write(data):]

    peers = {}
    with selectors.DefaultSelector() as selector:
        selector.register(process.stdout, selectors.EVENT_READ, 0)
        try:
            while True:
                ready = selector.select(60)
                if not ready:
                    raise TimeoutError('No database activity')
                for key, _ in ready:
                    number = key.data
                    if number:
                        if number not in peers:
                            continue
                        chunk = key.fileobj.recv(65536)
                        if chunk:
                            send(struct.pack('!II', number, len(chunk)) + chunk)
                        else:
                            selector.unregister(key.fileobj)
                        continue
                    header = receive(8)
                    number, size = struct.unpack('!II', header)
                    if not number:
                        send(header)
                        return
                    if size > 65536:
                        raise ValueError('Unexpected database relay frame size')
                    if size:
                        peers[number].sendall(receive(size))
                    elif number in peers:
                        peer = peers.pop(number)
                        if peer in selector.get_map():
                            selector.unregister(peer)
                        peer.close()
                    else:
                        peer = socket.socket(socket.AF_UNIX)
                        peers[number] = peer
                        peer.connect(str(sock))
                        selector.register(peer, selectors.EVENT_READ, number)
        finally:
            for peer in peers.values():
                peer.close()


if __name__ == '__main__':
    python, sdk, work, *flags = sys.argv[1:]
    with tempfile.TemporaryDirectory(prefix='scpp-db-') as tmp:
        with private_database(Path(tmp), tls=True) as sock:
            command = [python, '-B', win(HERE / 'parity.py'), win(sdk), win(work), 'mysqli', '--database', *flags]
            with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, bufsize=0) as proc:
                try:
                    relay(proc, sock)
                    if proc.wait(timeout=10):
                        raise subprocess.CalledProcessError(proc.returncode, command)
                finally:
                    if proc.poll() is None:
                        proc.kill()
