"""Check owned async text arguments evaluated before a mutating sibling."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, installed_build, run


OUTPUTS = (
    b'finally|' + b'Header\0' * 8 + b'!|changed',
    b'finally|replacement|previous owned destination|changed',
)


def observe(program):
    for mode in range(4):
        result = run(program, *(['mode'] * mode))
        assert (result.stdout, result.stderr) == (OUTPUTS[mode % 2], b''), result


def verify(sdk, work, native):
    app = work / 'text-inputs'
    shutil.copytree(ROOT / 'text_inputs', app)
    if native is not None:
        observe(native)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program)
        for count in (0, 2):
            interrupted = run(program, *(['mode'] * count), env={
                'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'late',
            })
            assert (interrupted.stdout, interrupted.stderr) == (
                b'runtime_2 cooperative wait failed|previous owned destination|changed',
                b'clock_nanosleep:0.001000000\nclock_nanosleep:0.001000000\n',
            ), interrupted
        generated = app / f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values())
        for source in ('main.phs', 'producer.phs'):
            unit = generated / manifest['sources'][f'async-managed-input/{source}']
            frames = [line for line in unit.read_text().splitlines() if line.startswith('%r2.task.frame.')]
            assert any('[3 x i64]' in line for line in frames), frames
            run('opt-18', '-passes=verify', '-disable-output', unit)
        print(f'{mode}: direct and relayed owned text survive sibling mutation and both exits.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
