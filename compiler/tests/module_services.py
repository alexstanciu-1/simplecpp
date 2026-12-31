"""Execute the same service fixtures with the native runtime or an installed SDK."""
import os
import subprocess
import time


def check_fcgi(exe, out, error_env=None, *, exchange=None):
    sock = out / 'service.sock'
    idle = subprocess.run([exe, 'idle'], cwd=out, capture_output=True, timeout=5)
    assert (idle.returncode, idle.stdout, idle.stderr) == (0, b'', b''), idle
    assert not sock.exists()
    missing = subprocess.run([exe, 'idle', 'extract'], cwd=out, capture_output=True, timeout=5)
    assert (missing.returncode, missing.stdout, missing.stderr) == (1, b'', b'carrier_no_value\n'), missing
    missing_argument = subprocess.run([exe, 'idle', 'extract', 'argument'], cwd=out, capture_output=True, timeout=5)
    assert (missing_argument.returncode, missing_argument.stdout, missing_argument.stderr) == (1, b'', b'carrier_no_value\n'), missing_argument
    assert not sock.exists()
    server = subprocess.Popen([exe], cwd=out, env=error_env, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
    try:
        until = time.monotonic() + 5
        while not (sock.exists() if exchange else sock.is_socket()):
            if server.poll() is not None or time.monotonic() > until:
                raise AssertionError('FastCGI listener failed to start')
            time.sleep(.01)
        for body, expected in (
                (b'012345678', b'Status: 413 Payload Too Large\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'),
                (b'A\0B', b'Status: 201\r\nSet-Cookie: first=1\r\nSet-Cookie: second=2\r\nContent-Type: application/json; charset=utf-8\r\nContent-Length: 3\r\n\r\nA\0B'),
                (b'', b'Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n')):
            if exchange:
                assert exchange(sock, body) == expected
                continue
            response = subprocess.run(['cgi-fcgi', '-bind', '-connect', sock], input=body,
                                      env={'PATH': os.defpath, 'REQUEST_METHOD': 'POST', 'REQUEST_URI': '/receipt?k=7',
                                           'QUERY_STRING': 'k=7', 'HTTP_X_PROBE': 'seen', 'CONTENT_LENGTH': str(len(body))},
                                      capture_output=True, timeout=5, check=True)
            assert response.stdout == expected and response.stderr == b'', response
        stdout, stderr = server.communicate(timeout=5)
        assert (server.returncode, stdout, stderr) == (1, b'seen|POST|/receipt|k=7|A\0B', b'FastCGI exchange has finished\n'), (server.returncode, stdout, stderr)
        assert not sock.exists()
    finally:
        if server.poll() is None:
            server.kill()
        server.communicate()


def check_mysqli(exe, out, mode, socket, default_endpoint=False, db_env=None, error_env=None, *, named_pipe=False):
    cases = [([], (0, b'batch|closed', b'')),
             (['invalid'], (1, b'batch|closed|final', b'invalid typed cursor layout code\n'))]
    if socket or named_pipe:
        if not named_pipe:
            (out / 'live.sock').symlink_to(socket.resolve())
        cases.append((['live', 'database'], (0, b'batch|closed|floats:1.25,-7.5|sum:-6.25|slice:1.25|bound:-2.5,6.25|query:123|rows:17,41|commit|buffered:9:41', b'')))
        cases.append((['live', 'database', 'invalid'], (1, b'batch|closed|retained:1.25', b'typed cursor slot has wrong type or is null\n')))
        cases.append((['live', 'database', 'php', 'receiver', 'forms'], (0, b'batch|closed|score:2.5|rows:4,4,17', b'')))
        cases.append((['live', 'database', 'php', 'receiver', 'forms', 'missing'], (1, b'batch|closed|score:2.5|missing:|final', b'carrier_no_value\n')))
        cases.append((['live', 'database', 'query', 'extract'], (1, b'batch|closed|floats:1.25,-7.5|sum:-6.25|slice:1.25|bound:-2.5,6.25|retained rows:1', b'carrier_no_value\n')))
    if default_endpoint:
        cases.append((['default'] * 8, (0, b'batch|closed|default:3306,3306', b'')))
    for arguments, expected in cases:
        env = error_env if expected[0] and error_env is not None else db_env
        result = subprocess.run([exe, *arguments], cwd=out, capture_output=True, timeout=5, env=env)
        assert (result.returncode, result.stdout, result.stderr) == expected, (mode, result)


def check_curl(exe, out, mode, error_env=None):
    (out / 'empty.bin').touch()
    (out / 'receipt.bin').write_bytes(b'A\0B')
    run = subprocess.run([exe], cwd=out, capture_output=True, timeout=5)
    assert (run.returncode, run.stdout, run.stderr) == (0, b'A\0B|0|A\0B', b''), (mode, run)
    failed = subprocess.run([exe, 'closed-handle'], cwd=out, env=error_env, capture_output=True, timeout=5)
    assert (failed.returncode, failed.stdout, failed.stderr) == (1, b'A\0B|0', b'carrier_no_value\n'), (mode, failed)
