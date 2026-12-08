"""Compare daemon frames, client request bytes and PHP views against a baseline checkout."""
from pathlib import Path
import socket
import subprocess
import sys
import tempfile
import time

ROOT = Path(__file__).resolve().parents[2]


def connect(path):
    client = socket.socket(socket.AF_UNIX)
    client.settimeout(4)
    try:
        client.connect(str(path))
    except OSError:
        client.close()
        raise
    return client


def frame(path, payload):
    with connect(path) as client:
        client.sendall(payload)
        client.shutdown(socket.SHUT_WR)
        with client.makefile('rb') as stream:
            reply = stream.readline()
            assert reply.endswith(b'\n') and not stream.read(), reply
            return reply


def exercise(root, app, clock):
    source = app/'main.phs'
    source.write_text('return 0;')
    path = app/'.scpp/compiler.sock'
    cli = ['php', root/'compiler/main.php', 'frontend', app]
    views = {}
    def command(cmd, status=0):
        p = subprocess.run(cmd, capture_output=True, timeout=5)
        assert p.returncode == status, (cmd, p.stdout, p.stderr)
        return p.stdout, p.stderr, p.returncode

    views['absent'] = command([*cli, 'status'])
    php = r"""require $argv[1].'/boot.php'; require $argv[1].'/host/frontend_service.php';
    try { echo serialize(\scpp\compiler\Frontend_Service::request($argv[2], 'status')); }
    catch (RuntimeException $e) { fwrite(STDERR,$e->getMessage()); exit(1); }"""
    client = ['php', '-r', php, root/'compiler', app]
    views['absent PHP'] = command(client)
    daemon = subprocess.Popen(['php', '-d', f'auto_prepend_file={clock}', root/'compiler/host/frontend_daemon.php', app],
                              stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
    try:
        deadline = time.monotonic() + 5
        while not path.exists():
            if daemon.poll() is not None:
                raise RuntimeError(daemon.stderr.read().decode())
            if time.monotonic() >= deadline:
                raise RuntimeError('Timed out waiting for frontend socket')
            time.sleep(.01)
        for label, payload in [('status', b'{"command":"status"}\n'), ('full', b'{"command":"frontend"}\n'),
                               ('reuse', b'{"command":"frontend"}\n'), ('error', b'{"command":"bad"}\n'),
                               ('truncated', b'{"command":"status"}')]:
            views[label] = frame(path, payload)
        views['live PHP'] = command(client)
        views['live CLI'] = command([*cli, 'status'])
        views['stop'] = frame(path, b'{"command":"stop"}\n')
        assert daemon.wait(timeout=5) == 0
    finally:
        if daemon.poll() is None:
            daemon.kill()
            daemon.wait()
        daemon.stderr.close()

    # Supply identical replies to each actual client. Capture its outgoing bytes before replying.
    with socket.socket(socket.AF_UNIX) as server:
        server.settimeout(5)
        server.bind(str(path))
        server.listen()
        try:
            for label, reply, status in [
                ('extensions', b'{"generation":0,"running":false,"extra":[],"frontend_ms":0}\n', 0),
                ('remote error', b'{"error":"fixture failure"}\n', 1),
                ('short', b'{"running":false}', 1),
            ]:
                with subprocess.Popen(client, stdout=subprocess.PIPE, stderr=subprocess.PIPE) as p:
                    conn, _ = server.accept()
                    with conn, conn.makefile('rb') as stream:
                        conn.settimeout(5)
                        request = stream.readline()
                        assert request == b'{"command":"status"}\n', request
                        conn.sendall(reply)
                    stdout, stderr = p.communicate(timeout=5)
                    assert p.returncode == status, (label, stdout, stderr)
                    views[label] = request, stdout, stderr, status
        finally:
            path.unlink()
    return views


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as tmp:
        app = Path(tmp)/'app'
        app.mkdir()
        (app/'module.json').write_text('{}')
        clock = Path(tmp)/'clock.php'
        clock.write_text('<?php namespace scpp\\compiler; function getmypid(): int { return 12345; } '
                         'function hrtime(bool $number): int { static $ns=0; return $ns+=1250000; }')
        old = exercise(Path(sys.argv[1]).resolve(), app, clock)
        current = exercise(ROOT, app, clock)
        for key in old:
            assert old[key] == current[key], (key, old[key], current[key])
        print(f'{len(old)} service observations matched, including raw socket frames, CLI and serialized PHP replies.')
