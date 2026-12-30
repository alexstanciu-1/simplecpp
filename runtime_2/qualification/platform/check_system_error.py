"""A failed installed lock open preserves the native code, message and prior output."""
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


def check(sdk, work):
    app = work / 'client'
    shutil.copytree(Path(__file__).with_name('system_error'), app)
    launch = ['php', '-n', sdk / 'scpp'] if sys.platform == 'win32' else [sdk / 'scpp']
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        path = work / mode
        command = [*launch, 'run', app, *flags, '--', path]
        expected = b'finally|lock open: ' + os.strerror(2).encode() + b'|Exception'
        def verify():
            result = subprocess.run(command, capture_output=True, timeout=60)
            if (result.returncode, result.stdout, result.stderr) != (0, expected, b''):
                raise RuntimeError(result)
            path.unlink()

        verify()
        if mode == 'debug':
            declaration = sdk / 'runtime_2/platform/system_error.phs'
            original = declaration.read_bytes()
            try:
                declaration.write_bytes(original + b' ')
                result = subprocess.run(command, capture_output=True, timeout=60)
                if not result.returncode or b'Incompatible SDK system error declaration' not in result.stderr or path.exists():
                    raise RuntimeError(result)
            finally:
                declaration.write_bytes(original)
            verify()
        print(mode, 'typed lock error, message, prior output, missing pin and contention passed', flush=True)


if __name__ == '__main__':
    with tempfile.TemporaryDirectory() as work:
        check(Path(sys.argv[1]).resolve(), Path(work))
