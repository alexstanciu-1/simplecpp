"""Check by-value shared owners across direct and relayed cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


OUTPUTS = (
    b'arg|start|seen:3|finally:13|delivery:13:13:7|D13|D7|',
    b'arg|start|seen:3|finally:13|replacement|delivery:42:13:7|D13|D7|',
)
WAIT_FAILURE = (
    b'arg|start|runtime_2 cooperative wait failed|delivery:42:3:7|D3|D7|',
    b'arg|start|seen:3|runtime_2 cooperative wait failed|delivery:42:13:7|D13|D7|',
)


def observe(program, probe, endpoint):
    for mode in range(4):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        waits = (endpoint + b':0.001000000\n') * 2
        assert (result.stdout, result.stderr) == (OUTPUTS[mode % 2], waits), result


def verify(sdk, work, natives, worker_pin):
    app = work / 'shared-inputs'
    shutil.copytree(ROOT / 'shared_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep')
    archives = set()
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep')
        for count in (0, 2):
            for delay, expected in enumerate(WAIT_FAILURE, 1):
                result = run(program, *(['mode'] * count), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                assert (result.stdout, result.stderr) == (
                    expected, b'clock_nanosleep:0.001000000\n' * delay,
                ), result
        generated = app / f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archive = check_cooperative_links(manifest, sdk, worker_pin)
        archives.add(archive)
        for source in ('main.phs', 'producer.phs'):
            unit = generated / manifest['sources'][f'async-shared-input/{source}']
            assert 'llvm.coro.' not in unit.read_text()
            run('opt-18', '-passes=verify', '-disable-output', unit)
        print(f'{mode}: direct and relayed shared inputs preserve identity and release on every tested exit.', flush=True)
    assert len(archives) == 1, archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    parser.add_argument('--worker-pin', help='Require this worker archive alongside the scheduler archive')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native, args.worker_pin)
