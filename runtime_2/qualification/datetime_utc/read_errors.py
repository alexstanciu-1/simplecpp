"""Check Linux clock failures across the four installed datetime archives."""

import argparse
import json
import os
from pathlib import Path
import subprocess
import tempfile


def verify(sdk, work):
    app = work/'app'
    app.mkdir()
    (app/'main.phs').write_bytes(Path(__file__).with_suffix('.phs').read_bytes())
    (app/'module.json').write_text(json.dumps({
        'name': 'clock_errors', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['datetime']}},
    }))
    command = [os.getenv('PHP', 'php8.5'), sdk/'scpp', 'build', app]
    program = Path(os.fsdecode(subprocess.check_output(command, cwd=sdk, timeout=30).strip()))
    hook = work/'clock.so'
    subprocess.run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC',
                    '-x', 'c', '-', '-o', hook], input=b'''
#define _POSIX_C_SOURCE 200809L
#include <errno.h>
#include <stdlib.h>
#include <time.h>

int clock_gettime(clockid_t clock, struct timespec *sample) {
    static int calls;
    if (++calls != 1 || clock != atoi(getenv("SELECTOR"))) _Exit(90);
    int status = atoi(getenv("FAULT"));
    *sample = (struct timespec){99, -1};
    errno = status < 0 ? EIO : status;
    return status < 0 ? 0 : -1;
}
''', check=True, timeout=20)
    for role in ('wall', 'mono', 'microtime', 'local', 'date', 'parse'):
        for code in (5, 22, 0, -1):
            env = dict(os.environ, LD_PRELOAD=str(hook), SELECTOR='1' if role == 'mono' else '0', FAULT=str(code))
            result = subprocess.run([program, role], cwd=work, env=env, capture_output=True, timeout=5)
            message = 'read failed' if code >= 0 else 'sample is invalid'
            expected = f'datetime host clock {message}|{code if code > 0 else "ordinary"}'.encode()
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (role, code, result)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    with tempfile.TemporaryDirectory() as scratch:
        verify(parser.parse_args().sdk.resolve(), Path(scratch))
    print('Clock read failures passed across all four datetime publishers')
