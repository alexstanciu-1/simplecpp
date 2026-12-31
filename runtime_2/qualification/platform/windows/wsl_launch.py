"""Retry only WSL's failed native handoff, before the operation claims its permit."""

from pathlib import Path
import re
import runpy
import subprocess
import sys
import tempfile
import threading
import time


READY = b'SCPP Windows launch claimed'
TIMEOUT = re.compile(rb'<3>WSL \([0-9]+ - \) ERROR: UtilAcceptVsock:[0-9]+: accept4 failed 110')
ATTEMPTS = 3


def win(path):
    return subprocess.check_output(['wslpath', '-w', Path(path).resolve()], text=True).strip()


def claim(permit, command):
    # Every attempt, including a delayed one, must consume the same existing file.
    permit.rename(permit.with_name('started'))
    sys.stderr.buffer.write(READY + b'\n')
    sys.stderr.buffer.flush()
    if command[0] == '--script':
        sys.argv = command[1:]
        runpy.run_path(sys.argv[0], run_name='__main__')
    else:
        if command[0] == '--python':
            command[0] = sys.executable
        raise SystemExit(subprocess.call(command))


def forward(stream):
    for line in stream:
        sys.stderr.buffer.write(line)
        sys.stderr.buffer.flush()


def launch(python, command, *, cwd=None, capture=False, transport=None):
    """Preserve stdout for either JSON capture, live output or the binary database relay."""
    with tempfile.TemporaryDirectory(prefix='scpp-launch-') as name:
        permit = Path(name) / 'pending'
        permit.touch(exist_ok=False)
        gate = [python, '-B', '-X', 'utf8', win(__file__), win(permit), *command]
        for attempt in range(1, ATTEMPTS + 1):
            with subprocess.Popen(gate, cwd=cwd, stdin=subprocess.PIPE if transport else None,
                                  stdout=subprocess.PIPE if transport or capture else None,
                                  stderr=subprocess.PIPE, bufsize=0) as process:
                try:
                    errors = []
                    for line in process.stderr:
                        if line.rstrip(b'\r\n') == READY:
                            break
                        sys.stderr.buffer.write(line)
                        errors.append(line.strip())
                    else:
                        status = process.wait()
                        if (status != 1 or not permit.is_file() or len(errors) != 1
                                or not TIMEOUT.fullmatch(errors[0]) or attempt == ATTEMPTS):
                            raise subprocess.CalledProcessError(status, gate)
                        print(f'WSL handoff timed out before entry, retry {attempt}/{ATTEMPTS - 1}',
                              file=sys.stderr, flush=True)
                        time.sleep(attempt)
                        continue

                    if permit.exists():
                        raise RuntimeError('Native launch did not claim its permit')
                    # Drain stderr independently. The database uses stdin and stdout for binary frames.
                    reader = threading.Thread(target=forward, args=(process.stderr,), daemon=True)
                    reader.start()
                    if transport:
                        transport(process)
                    output = process.stdout.read() if capture else None
                    status = process.wait(timeout=10 if transport else None)
                    reader.join()
                    if status:
                        raise subprocess.CalledProcessError(status, command, output=output)
                    return output
                finally:
                    if process.poll() is None:
                        process.kill()


if __name__ == '__main__':
    claim(Path(sys.argv[1]), sys.argv[2:])
