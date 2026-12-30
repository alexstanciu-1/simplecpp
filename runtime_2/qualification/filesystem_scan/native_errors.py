"""Run typed scan and false-sentinel checks against an installed Linux or Windows filesystem module."""

import argparse
import os
from pathlib import Path
import subprocess
import tempfile

from check import HERE, project, run


def verify(stage, work):
    windows = os.name == 'nt'
    php = [os.getenv('PHP', 'php.exe'), '-n'] if windows else [os.getenv('PHP', 'php8.5')]
    app = project(work, 'scan', (HERE/'native_errors.phs').read_text())
    output = subprocess.check_output([*php, stage/'scpp', 'build', app], cwd=stage, timeout=30)
    program = Path(os.fsdecode(output.strip()))
    assert program.is_absolute() and program.is_file(), program
    names = work/'names'
    names.mkdir()
    (names/'a-valid').touch()

    def check(path, case, expected, trace=b'', **env):
        for role, result in [('fs_scan', expected), ('scandir', b'false')]:
            run([program, path, case, role], cwd=work, env=dict(os.environ, **env), expected=(0, result, trace))

    check(work/'missing'/'nested', 'missing', b'3' if windows else b'2')
    check(names, 'nul', b'ordinary')
    if windows:
        # NTFS accepts an unpaired surrogate, which fails the UTF-8 conversion during iteration.
        (names/'z-\ud800').touch()
        check(names, 'encoding', b'1113')
        return
    for probe in ('trace', 'records'):
        run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
             HERE/(probe+'.c'), '-o', work/(probe+'.so')], expected=(0, b'', b''))
    check(names, 'denied', b'13', b'open failed\n', LD_PRELOAD=str(work/'trace.so'), SCAN_OPEN_ERRNO='13')
    check(names, 'read', b'5', b'opened\nread fault\nclosed\nclose fault\n',
          LD_PRELOAD=str(work/'trace.so'), SCAN_READ_AFTER='1', SCAN_CLOSE_FAIL='1')
    check(names, 'malformed', b'ordinary', b'closed\n', LD_PRELOAD=str(work/'records.so'), SCAN_RECORD='short')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    with tempfile.TemporaryDirectory() as scratch:
        verify(parser.parse_args().stage.resolve(), Path(scratch))
    print('filesystem scan native errors passed')
