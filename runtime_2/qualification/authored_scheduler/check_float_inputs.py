"""Check float argument bits across direct and relayed cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


CASES = {
    'byte': (b':19|', ((b'0', b'0'), (b'128', b'128'), (b'255', b'255'))),
    'float': (b':9.5|', ((b'-0', b'17'), (b'0', b'17'), (b'-1.25', b'17'))),
    'enum': (b':4294967297|', ((b'-7', b'-7'), (b'0', b'0'), (b'4294967297', b'4294967297'))),
}


def value(values, mode):
    return values[mode // 2 % len(values)]


def observe(program, probe, endpoint, values, rebound):
    for mode in range(14):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        if mode >= 12:
            assert (result.stdout, result.stderr) == (b'arg|operand|delivery:42' + rebound, b''), result
            continue
        printed, delivered = value(values, mode)
        expected = b'arg|saved:' + printed + b'|finally:' + printed + b'|'
        expected += (b'replacement|delivery:42' if mode % 2 else b'delivery:' + delivered) + rebound
        waits = (endpoint + b':0.001000000\n') * 2
        assert (result.stdout, result.stderr) == (expected, waits), result


def verify(sdk, work, natives, kind='float'):
    rebound, values = CASES[kind]
    app = work / f'{kind}-inputs'
    shutil.copytree(ROOT / f'{kind}_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep', values, rebound)
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep', values, rebound)
        for mode in (0, 2, 4, 6, 8, 10):
            for delay in (1, 2):
                result = run(program, *(['mode'] * mode), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = b'arg|'
                if delay == 2:
                    expected += b'saved:' + value(values, mode)[0] + b'|'
                assert (result.stdout, result.stderr) == (
                    expected + b'runtime_2 cooperative wait failed|delivery:42' + rebound,
                    b'clock_nanosleep:0.001000000\n' * delay,
                ), result
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archive = check_cooperative_links(manifest, sdk)
        archives.add(archive)
        producer = generated / manifest['sources'][f'async-{kind}-input/producer.phs']
        ir = producer.read_text()
        assert 'llvm.coro.' not in ir
        assert 'store i64 %p0, ptr %capture.0' in ir and '%p0 = load i64, ptr %capture.0' in ir
        if kind == 'byte':
            assert 'load i8' in ir and 'store i8' in ir and 'zext i8' in ir
        run('opt-18', '-passes=verify', '-disable-output', producer)
        print(f'{profile}: direct and relayed {kind} inputs preserve their value, order and failure cleanup.', flush=True)
    assert len(archives) == 1, archives


def main(kind):
    parser = argparse.ArgumentParser(description=f'Check {kind} inputs across cooperative waits.')
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native, kind)


if __name__ == '__main__':
    main('float')
