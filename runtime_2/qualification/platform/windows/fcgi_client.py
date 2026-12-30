"""Run the shared FastCGI responder over a Windows AF_UNIX socket in private storage."""

import ctypes
from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import socket
import struct
import subprocess
import sys
import tempfile
import time

from process import CASES, run


FIRST = (b'Status: 201\r\nSet-Cookie: first=1\r\nSet-Cookie: second=2\r\n'
         b'Content-Type: application/json; charset=utf-8\r\nContent-Length: 3\r\n\r\na\0b')
OVERSIZED = b'Status: 413 Payload Too Large\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'
ABANDONED = b'Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'


def frame(kind, data=b''):
    return struct.pack('!BBHHBB', 1, kind, 1, len(data), 0, 0) + data


def request(body, fields=None):
    fields = fields or {b'REQUEST_METHOD': b'POST', b'REQUEST_URI': b'/mounted?key=s', b'QUERY_STRING': b'key=s',
              b'CONTENT_LENGTH': str(len(body)).encode(), b'HTTP_X_SAMPLE': b'abc'}
    params = b''.join(bytes([len(k), len(v)]) + k + v for k, v in fields.items())
    start = frame(1, struct.pack('!HB5x', 1, 0)) + frame(4, params) + frame(4)
    return start + (frame(5, body) if body else b'') + frame(5)


def exchange(path, body, fields=None):
    # CPython on Windows does not expose sockaddr_un through socket.connect.
    winsock = ctypes.WinDLL('ws2_32')
    winsock.connect.argtypes = [ctypes.c_size_t, ctypes.c_char_p, ctypes.c_int]
    address = struct.pack('<H108s', 1, str(path).encode('utf-8'))
    with socket.socket(1, socket.SOCK_STREAM) as peer:
        if winsock.connect(peer.fileno(), address, len(address)):
            raise OSError(winsock.WSAGetLastError(), 'AF_UNIX connect')
        peer.settimeout(4)
        peer.sendall(request(body, fields))
        response = bytearray()
        with peer.makefile('rb') as stream:
            while True:
                header = stream.read(8)
                assert len(header) == 8, header
                version, kind, number, length, padding, _ = struct.unpack('!BBHHBB', header)
                assert version == 1 and number == 1
                content = stream.read(length)
                assert len(content) == length and len(stream.read(padding)) == padding
                if kind == 3:
                    assert content == bytes(8), content
                    return bytes(response)
                assert kind == 6 or (kind == 7 and not content), (kind, content)
                response.extend(content)


def check(sdk, work, receipt):
    php = [Path(shutil.which('php.exe')), '-n']
    data = json.loads(receipt.read_bytes())
    run([*php, sdk / 'publish_fcgi.php', '--activate', f'--fcgi-input={receipt}'], work)
    pkg = sdk / 'runtime_2/fcgi'
    generation = pkg / json.loads((pkg / 'module.json').read_bytes())['publication']
    archive = data['archive']['sha256']
    assert sha256((generation / (archive + '.a')).read_bytes()).hexdigest() == archive
    assert sha256((generation / 'LICENSE.fcgi.txt').read_bytes()).hexdigest() == data['notice']['sha256']
    assert json.loads((generation / 'fcgi-notice.json').read_bytes()) == {
        'format': 'runtime-2-fcgi-notice-v1', 'origin': data['origin'],
        'archive_sha256': archive, 'notice_sha256': data['notice']['sha256'],
    }
    app = work / 'responder'
    app.mkdir()
    for file in ('main.phs', 'module.json', 'responder.phs'):
        shutil.copyfile(CASES / 'fcgi' / file, app / file)
    failure = work / 'failure'
    failure.mkdir()
    module = json.loads((app / 'module.json').read_bytes()) | {'sources': ['main.phs']}
    (failure / 'module.json').write_text(json.dumps(module))
    shutil.copyfile(CASES / 'fcgi/failure.phs', failure / 'main.phs')
    path = work / 'é.sock'
    assert len(str(path).encode('utf-8')) < 108
    for profile, flags in [('debug', []), ('release', ['--release'])]:
        exe = Path(os.fsdecode(run([*php, sdk / 'scpp', 'build', *flags, app], work)))
        imports = run(['llvm-readobj', '--coff-imports', exe], work).lower()
        assert b'ws2_32.dll' in imports and b'advapi32.dll' in imports and b'fcgi.dll' not in imports
        with subprocess.Popen([exe, path], cwd=work, stdout=subprocess.PIPE, stderr=subprocess.PIPE) as serving:
            try:
                for _ in range(150):
                    if path.exists() or serving.poll() is not None:
                        break
                    time.sleep(.01)
                assert path.exists(), serving.communicate(timeout=4)
                # bind creates the reparse point before ACL installation and listen.
                # The shared responder also performs an initial zero-time idle check.
                time.sleep(.05)
                for body, expected in [(b'a\0b', FIRST), (b'a' * 16385, OVERSIZED), (b'', ABANDONED), (b'', ABANDONED)]:
                    result = exchange(path, body)
                    assert result == expected, result
                out, err = serving.communicate(timeout=5)
                assert (serving.returncode, out, err) == (0, b'verified', b''), (serving.returncode, out, err)
                assert not path.exists()
            finally:
                if serving.poll() is None:
                    serving.kill()
        errors = Path(os.fsdecode(run([*php, sdk / 'scpp', 'build', *flags, failure], work)))
        path.write_bytes(b'preserve this file')
        for mode, expected in [('relative', b'invalid FastCGI socket path or body limit'), ('occupied', b'FastCGI bind: ')]:
            result = subprocess.run([errors, mode, path], cwd=work, capture_output=True, timeout=10)
            assert result.returncode == 1 and result.stdout == b'finally' and result.stderr.startswith(expected), result
            assert path.read_bytes() == b'preserve this file'
        path.unlink()
        print(profile, 'FastCGI binary response, oversize rejection, abandonment, bind errors and cleanup passed', flush=True)


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__ or len(sys.argv) != 3:
        raise SystemExit('Use Windows Python with an isolated staged SDK and a pinned FastCGI receipt')
    with tempfile.TemporaryDirectory(prefix='scpp fcgi ') as root:
        check(Path(sys.argv[1]).resolve(), Path(root), Path(sys.argv[2]).resolve())
