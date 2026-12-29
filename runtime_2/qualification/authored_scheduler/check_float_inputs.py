"""Check float argument bits across direct and relayed cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


VALUES = (b'-0', b'0', b'-1.25')
BLOCKED = b'runtime_2 cooperative wait failed|delivery:42:9.5|'


def value(mode):
    return VALUES[mode // 2 % len(VALUES)]


def observe(program, probe, endpoint):
    for mode in range(14):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        if mode >= 12:
            assert (result.stdout, result.stderr) == (b'arg|operand|delivery:42:9.5|', b''), result
            continue
        printed = value(mode)
        expected = b'arg|saved:' + printed + b'|finally:' + printed + b'|'
        expected += b'replacement|delivery:42:9.5|' if mode % 2 else b'delivery:17:9.5|'
        waits = (endpoint + b':0.001000000\n') * 2
        assert (result.stdout, result.stderr) == (expected, waits), result


def verify(sdk, work, natives):
    app = work / 'float-inputs'
    shutil.copytree(ROOT / 'float_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep')
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep')
        for mode in (0, 2, 4, 6, 8, 10):
            for delay in (1, 2):
                result = run(program, *(['mode'] * mode), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = b'arg|'
                if delay == 2:
                    expected += b'saved:' + value(mode) + b'|'
                assert (result.stdout, result.stderr) == (
                    expected + BLOCKED, b'clock_nanosleep:0.001000000\n' * delay,
                ), result
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archive = check_cooperative_links(manifest, sdk)
        archives.add(archive)
        producer = generated / manifest['sources']['async-float-input/producer.phs']
        ir = producer.read_text()
        assert 'llvm.coro.' not in ir
        assert 'store i64 %p0, ptr %capture.0' in ir and '%p0 = load i64, ptr %capture.0' in ir
        run('opt-18', '-passes=verify', '-disable-output', producer)
        print(f'{profile}: direct and relayed float inputs preserve sign, order and failure cleanup.', flush=True)
    assert len(archives) == 1, archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native)
