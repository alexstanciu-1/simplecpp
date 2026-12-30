"""Check nullable text snapshots across direct and relayed cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


VALUES = ((b'Header\0' * 8, b'Header\0' * 8 + b'!'),
          (b'', b'!'), (b'absent', b'fallback!'))
PRIOR = b'previous destination'


def observe(program, probe, endpoint):
    for mode in range(12):
        before, after = VALUES[mode // 2 % len(VALUES)]
        failure = mode % 2 == 1
        expected = b'arg|saved:' + before + b'|finally:' + after + b'|'
        if failure:
            expected += b'replacement|'
        expected += b'delivery:' + (PRIOR if failure else after) + b':changed|'
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        waits = (endpoint + b':0.001000000\n') * 2
        assert (result.stdout, result.stderr) == (expected, waits), result


def verify(sdk, work, natives, worker_pin):
    app = work / 'nullable-inputs'
    shutil.copytree(ROOT / 'nullable_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep')
    archives = set()
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep')
        for count in (0, 2, 4, 6, 8, 10):
            before, _ = VALUES[count // 2 % len(VALUES)]
            for delay in (1, 2):
                result = run(program, *(['mode'] * count), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = b'arg|'
                if delay == 2:
                    expected += b'saved:' + before + b'|'
                expected += b'runtime_2 cooperative wait failed|delivery:' + PRIOR + b':changed|'
                assert (result.stdout, result.stderr) == (
                    expected, b'clock_nanosleep:0.001000000\n' * delay,
                ), result
        generated = app / f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archive = check_cooperative_links(manifest, sdk, worker_pin)
        archives.add(archive)
        producer = generated / manifest['sources']['async-nullable-input/producer.phs']
        ir = producer.read_text()
        assert 'llvm.coro.' not in ir and '@nullable.nullable_string.deliver(' in ir
        run('opt-18', '-passes=verify', '-disable-output', producer)
        print(f'{mode}: direct and relayed nullable text retain null, empty and counted bytes.', flush=True)
    assert len(archives) == 1, archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    parser.add_argument('--worker-pin', help='Require this worker archive alongside the scheduler archive')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native, args.worker_pin)
