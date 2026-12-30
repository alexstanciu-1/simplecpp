"""Exercise the published FastCGI listener with private Unix-socket requests."""
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import time


def exchange(client, path, body):
    env = dict(REQUEST_METHOD='POST', REQUEST_URI='/mounted?key=s', QUERY_STRING='key=s',
               CONTENT_LENGTH=str(len(body)), HTTP_X_SAMPLE='abc')
    result = subprocess.run([client, '-bind', '-connect', path], env=env, input=body,
                            capture_output=True, timeout=5)
    assert (result.returncode, result.stderr) == (0, b''), result
    return result.stdout


def check(sdk, fixture, app, client):
    app.mkdir()
    for file in ('main.phs', 'module.json', 'responder.phs'):
        shutil.copyfile(fixture / file, app / file)
    binary = subprocess.check_output([sdk / 'scpp', 'build', app, '--release'], text=True, timeout=45).strip()
    first = (b'Status: 201\r\nSet-Cookie: first=1\r\nSet-Cookie: second=2\r\n'
             b'Content-Type: application/json; charset=utf-8\r\nContent-Length: 3\r\n\r\na\0b')
    oversize = b'Status: 413 Payload Too Large\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'
    aborted = b'Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'
    with tempfile.TemporaryDirectory(dir='/tmp', prefix='scpp-fcgi-') as folder:
        path = Path(folder) / 'listener.sock'
        with subprocess.Popen([binary, path], stdout=subprocess.PIPE, stderr=subprocess.PIPE) as serving:
            try:
                for _ in range(150):
                    if path.exists() or serving.poll() is not None:
                        break
                    time.sleep(.01)
                assert path.exists(), serving.communicate(timeout=3)
                for body, expected in [(b'a\0b', first), (b'a' * 16385, oversize), (b'', aborted), (b'', aborted)]:
                    result = exchange(client, path, body)
                    assert result == expected, result
                out, err = serving.communicate(timeout=5)
                assert (serving.returncode, out, err) == (0, b'verified', b''), (serving.returncode, out, err)
                assert not path.exists()
            finally:
                if serving.poll() is None:
                    serving.kill()
    print('FastCGI binary response, oversize rejection, abandonment and cleanup verified')


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
