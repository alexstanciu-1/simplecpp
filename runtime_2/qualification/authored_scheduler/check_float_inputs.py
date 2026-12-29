"""Check value arguments across direct and relayed cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, rejected, run


CASES = {
    'string_enum': (b':changed|', ((b'', b'0'), (b'left\0right', b'7'), (b'this string needs heap-backed text', b'31'))),
    'payload': (b':19|', ((b'0', b'0'), (b'-7', b'-7'), (b'31', b'31'))),
    'record': (b':19:9.5:no|', ((b'0:0:no', b'0'), (b'-7:-1.25:yes', b'-7'), (b'31:3.25:yes', b'31'))),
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
    project = f"async-{kind.replace('_', '-')}-input"
    app = work / f'{kind}-inputs'
    shutil.copytree(ROOT / f'{kind}_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep', values, rebound)
    archives = set()
    programs = []
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep', values, rebound)
        programs.append(program)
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
        producer = generated / manifest['sources'][f'{project}/producer.phs']
        ir = producer.read_text()
        assert 'llvm.coro.' not in ir
        capture = {'record': '%r_Input', 'payload': '%r_State'}.get(kind, 'i64')
        assert f'store {capture} %p0, ptr %capture.0' in ir
        assert f'%p0 = load {capture}, ptr %capture.0' in ir
        if kind == 'record':
            assert '%r_Input = type { i64, i64, i64 }' in ir
        if kind == 'payload':
            assert '%r_State = type { i64, i64, i64, i64 }' in ir
        if kind == 'string_enum':
            assert 'load i8' in ir and 'store i8' in ir
        if kind == 'byte':
            assert 'load i8' in ir and 'store i8' in ir and 'zext i8' in ir
        run('opt-18', '-passes=verify', '-disable-output', producer)
        print(f'{profile}: direct and relayed {kind} inputs preserve their value, order and failure cleanup.', flush=True)
    assert len(archives) == 1, archives
    if kind in ('record', 'payload'):
        producer = app / 'producer.phs'
        original = producer.read_text()
        if kind == 'record':
            name = b'Input'
            managed = original.replace('public int $id;', 'public int $id;\n    public string $owned;')
            expanded = original.replace('public int $id;', 'public int $id;\n    public int $extra = 6;')
            expanded_type = '%r_Input = type { i64, i64, i64, i64 }'
        else:
            name = b'State'
            managed = original.replace('case Empty;', 'case Empty;\n    case Text(string $value);')
            expanded = original.replace('case Empty;', 'case Empty;\n    case Other(int $a, int $b, int $c);')
            expanded = expanded.replace('State::Empty => 0,', 'State::Empty => 0,\n        State::Other($a, $b, $c) => $a,')
            expanded_type = '%r_State = type { i64, i64, i64, i64, i64 }'
        producer.write_text(managed)
        rejected(sdk / 'scpp', app, b'Async parameters require a supported owned by-value type: ' + name)
        for program in programs:
            observe(program, probe, b'clock_nanosleep', values, rebound)
        producer.write_text(expanded)
        edited = installed_build(sdk / 'scpp', app)
        observe(edited, probe, b'clock_nanosleep', values, rebound)
        generated = app / '.scpp/debug/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        ir = (generated / manifest['sources'][f'{project}/producer.phs']).read_text()
        assert expanded_type in ir
        producer.write_text(original)
        for flags in ((), ('--release',)):
            recovered = installed_build(sdk / 'scpp', app, *flags)
            observe(recovered, probe, b'clock_nanosleep', values, rebound)
    if kind == 'string_enum':
        producer = app / 'producer.phs'
        original = producer.read_text()
        producer.write_text(original.replace('case Empty = "";', 'case Empty = "changed";'))
        rejected(sdk / 'scpp', app, b'Duplicate enum value')
        for program in programs:
            observe(program, probe, b'clock_nanosleep', values, rebound)
        earlier_cases = ''.join(f'    case Prefix{i} = "prefix{i}";\n' for i in range(256))
        producer.write_text(original.replace('    case Empty', earlier_cases + '    case Empty'))
        for profile, flags in (('debug', ()), ('release', ('--release',))):
            edited = installed_build(sdk / 'scpp', app, *flags)
            observe(edited, probe, b'clock_nanosleep', values, rebound)
            generated = app / f'.scpp/{profile}/compiler/generated'
            manifest = json.loads((generated / 'llvm-manifest.json').read_text())
            ir = (generated / manifest['sources'][f'{project}/producer.phs']).read_text()
            assert 'load i16' in ir and 'store i16' in ir and 'zext i16' in ir
        producer.write_text(original)
        for flags in ((), ('--release',)):
            recovered = installed_build(sdk / 'scpp', app, *flags)
            observe(recovered, probe, b'clock_nanosleep', values, rebound)


def main(kind):
    parser = argparse.ArgumentParser(description=f'Check {kind} inputs across cooperative waits.')
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native, kind)


if __name__ == '__main__':
    main('float')
