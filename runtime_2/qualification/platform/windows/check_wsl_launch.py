"""Exercise the native entry protocol using local Python processes, without WSL interop."""

from contextlib import redirect_stderr
from pathlib import Path
import subprocess
import sys
import tempfile
from unittest.mock import patch

import wsl_launch


TIMEOUT = '<3>WSL (749497 - ) ERROR: UtilAcceptVsock:271: accept4 failed 110'
POPEN = subprocess.Popen


def simulate(command, failures, **options):
    attempts = []

    def start(gate, **kwargs):
        attempts.append(gate)
        if failures:
            message, status, claimed = failures.pop(0)
            if claimed:
                permit = Path(gate[5])
                permit.rename(permit.with_name('started'))
            code = f'import sys;sys.stderr.write({message!r});sys.exit({status})'
            return POPEN([sys.executable, '-c', code], **kwargs)
        return POPEN(gate, **kwargs)

    with patch.object(wsl_launch, 'win', str), patch.object(subprocess, 'Popen', start), patch('time.sleep'):
        try:
            result = wsl_launch.launch(sys.executable, command, **options)
        except subprocess.CalledProcessError as error:
            result = error.returncode
    assert len({gate[5] for gate in attempts}) == 1
    assert not Path(attempts[0][5]).parent.exists()
    return len(attempts), result


def check():
    timeout = (TIMEOUT, 1, False)
    command = ['--python', '-c', 'print("ok")']
    assert simulate(command, [timeout, timeout], capture=True) == (3, b'ok\n')
    assert simulate(command, [timeout] * 4, capture=True) == (3, 1)
    for message, code, claimed in [(TIMEOUT, 1, True), (TIMEOUT, 2, False),
                                   (TIMEOUT + '\nother error', 1, False), (TIMEOUT[:-1], 1, False),
                                   ('', 1, False)]:
        assert simulate(command, [(message, code, claimed)], capture=True) == (1, code)

    with tempfile.TemporaryDirectory(prefix='launch test ') as folder:
        root = Path(folder)
        script = root / 'client test.py'
        script.write_text('import json,sys\nprint(json.dumps(sys.argv[1:]))\n')
        assert simulate(['--script', script, 'test arg'], [timeout], capture=True) == (2, b'["test arg"]\n')
        script.write_text('import sys\nfrom pathlib import Path\n'
                          'with Path("count").open("a") as out: out.write("x")\n'
                          'print(sys.argv[1], file=sys.stderr)\nraise SystemExit(1)\n')
        assert simulate(['--script', script, TIMEOUT], [], cwd=root) == (1, 1)
        assert (root / 'count').read_text() == 'x'

        def exchange(process):
            packet = b'\x00\xff\n\x1a'
            process.stdin.write(packet)
            assert process.stdout.read(4) == packet
        script.write_text('import sys\nsys.stdout.buffer.write(sys.stdin.buffer.read(4))\n')
        assert simulate(['--script', script], [timeout], transport=exchange) == (2, None)
        assert simulate([sys.executable, '-c', 'raise SystemExit(9)'], []) == (1, 9)


if __name__ == '__main__':
    if not __debug__:
        raise RuntimeError('Assertions required')
    with tempfile.TemporaryFile(mode='w+') as errors, redirect_stderr(errors):
        check()
        errors.seek(0)
        assert errors.read().count('WSL handoff timed out before entry') == 6
    print('PASS bounded WSL handoff, consumed permit, command failures and binary transport')
