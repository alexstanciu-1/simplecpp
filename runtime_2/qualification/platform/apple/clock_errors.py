"""Inject Darwin clock failures only while relinking a disposable installed SDK client."""

import errno
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

HERE = Path(__file__).resolve().parent


def inputs(program):
    # Reuse the exact compiled client and archive members selected by scpp.
    generation = program.resolve(strict=True).parent
    plan = json.loads((generation / 'build.json').read_bytes())['plan']
    native = generation.parents[1]
    result = []
    for name, digest in plan['objects'] + plan['inputs']:
        path = native / name
        if path.suffix not in ('.o', '.a'):
            continue
        if hashlib.sha256(path.read_bytes()).hexdigest() != digest:
            raise RuntimeError(f'Changed clock qualification input {path}')
        result.append(path)
    return result


def observe(program):
    for role in ('wall', 'mono', 'sleep', 'timer'):
        reading = role in ('wall', 'mono')
        faults = (errno.EIO, errno.EINVAL, -1)
        for code in (*faults, 0) if reading else faults:
            if reading:
                message = 'datetime host clock read failed' if code >= 0 else 'datetime host clock sample is invalid'
            elif role == 'timer':
                message = 'N1N2FD2D1runtime_2 cooperative wait failed'
            else:
                message = 'datetime host sleep failed'
            detail = str(code) if code > 0 else 'ordinary'
            env = dict(os.environ, PROBE_ROLE=role, PROBE_FAULT=str(code))
            result = subprocess.run([program, role], env=env, capture_output=True, timeout=5)
            if (result.returncode, result.stdout, result.stderr) != (0, f'{message}|{detail}'.encode(), b''):
                raise RuntimeError(f'{role} fault {code} failed: {result}')


def check(sdk, work):
    work.mkdir()
    app = work / 'clock_errors'
    app.mkdir()
    shutil.copyfile(HERE / 'clock_errors.phs', app / 'main.phs')
    shutil.copyfile(HERE.parents[1] / 'authored_scheduler/retirement/worker.phs', app / 'worker.phs')
    (app / 'module.json').write_text(json.dumps({
        'name': app.name, 'entry': 'main.phs', 'general_api': True, 'sources': ['main.phs', 'worker.phs'],
        'dependencies': {'runtime': {'modules': ['datetime']}},
    }))
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        product = subprocess.check_output([sdk / 'scpp', 'build', app, *flags], cwd=work, timeout=45)
        program = Path(os.fsdecode(product.strip()))
        if subprocess.check_output([program, 'real'], timeout=5) != b'ready':
            raise RuntimeError('Expected native clock and sleep success')
        objects = inputs(program)
        if sdk / 'compiler/metadata/clock.o' not in objects:
            raise RuntimeError('Missing installed Darwin sleep adapter')
        probe = work / ('faults-' + mode)
        subprocess.run(['xcrun', '--sdk', 'macosx', 'clang', '-target', 'arm64-apple-macosx15.0.0',
                        '-std=c17', '-Wall', '-Wextra', '-Werror', HERE / 'clock_errors.c',
                        *objects, '-o', probe], check=True, timeout=30)
        observe(probe)
        print(mode, 'verified native clocks, interrupted sleep, invalid samples and nested timer retirement', flush=True)


if __name__ == '__main__':
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
