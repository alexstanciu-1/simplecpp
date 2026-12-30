"""Run normal installed filesystem clients without GNU dynamic loader interposition."""
from pathlib import Path
import os
import shutil
import subprocess
import sys


def check(installed, source, work):
    fixtures = source / 'runtime_2/qualification'
    work.mkdir()
    for name in ('lock', 'pin', 'filesystem'):
        app = work / name
        app.mkdir()
        original = app / 'original'
        renamed = app / 'renamed'
        link = app / 'link'
        fifo = app / 'fifo'
        if name == 'filesystem':
            shutil.copyfile(Path(__file__).with_suffix('.phs'), app / 'main.phs')
            (app / 'module.json').write_text(
                '{"name":"observations","sources":["main.phs"],"general_api":true,'
                '"dependencies":{"runtime":{"modules":["filesystem"]}}}\n')
            args = [app / 'files']
        else:
            for file in ('main.phs', 'relay.phs', 'module.json'):
                shutil.copyfile(fixtures / ('filesystem_' + name) / file, app / file)
            if name == 'pin':
                link.symlink_to(renamed)
                os.mkfifo(fifo)
                args = [original, renamed, link, fifo]
            else:
                link.symlink_to(original)
                args = [original, link]
        for mode, flags in [('debug', []), ('release', ['--release'])]:
            if name == 'pin':
                original.write_bytes(b'A\0B\n' + b'x' * 40000)
            run = subprocess.run([installed / 'scpp', 'run', app, *flags, '--', *args],
                                 capture_output=True, timeout=60)
            if (run.returncode, run.stdout, run.stderr) != (0, b'verified', b''):
                raise SystemExit(f'{name} {mode} failed {run}')
            print(name, mode, 'passed', flush=True)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
