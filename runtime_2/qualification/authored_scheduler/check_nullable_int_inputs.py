"""Check ordinary nullable scalar carriers across cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


CASES = {
    'int16': ('int16', 'ir_nullable_i16', b':9|',
              ((b'absent:-1', b'17'), (b'present:0', b'0'), (b'present:-32768', b'-32768'))),
    'int': ('word', 'ir_nullable_int64', b':9|',
            ((b'absent:-1', b'17'), (b'present:0', b'0'), (b'present:-7', b'-7'))),
    'bool': ('bool', 'ir_nullable_bool_t', b':present:true|',
             ((b'absent', b'17'), (b'present:false', b'0'), (b'present:true', b'1'))),
    'float': ('float', 'ir_nullable_float64', b':present:9.5|',
              ((b'absent', b'17'), (b'present:-0', b'3'), (b'present:0', b'3'), (b'present:1.25', b'3'))),
}


def value(values, mode):
    return values[mode // 2 % len(values)]


def observe(program, probe, endpoint, values, rebound):
    suspended_modes = len(values) * 4
    for mode in range(suspended_modes + 2):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        if mode >= suspended_modes:
            assert (result.stdout, result.stderr) == (b'arg|operand|delivery:42' + rebound, b''), result
            continue
        printed, delivered = value(values, mode)
        expected = b'arg|saved:' + printed + b'|finally:' + printed + b'|'
        expected += (b'replacement|delivery:42' if mode % 2 else b'delivery:' + delivered) + rebound
        waits = (endpoint + b':0.001000000\n') * 2
        assert (result.stdout, result.stderr) == (expected, waits), result


def verify(sdk, work, natives, kind='int'):
    function, carrier, rebound, values = CASES[kind]
    app = work / f'nullable-{kind}-inputs'
    shutil.copytree(ROOT / f'nullable_{kind}_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep', values, rebound)
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep', values, rebound)
        for mode in range(0, len(values) * 4, 2):
            printed, _ = value(values, mode)
            for delay in (1, 2):
                result = run(program, *(['mode'] * mode), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = b'arg|'
                if delay == 2:
                    expected += b'saved:' + printed + b'|'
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
        producer = generated / manifest['sources'][f'async-nullable-{kind}-input/producer.phs']
        ir = producer.read_text()
        assert 'llvm.coro.' not in ir
        fields = 'i8, i16' if kind == 'int16' else 'i64, i64'
        assert f'%{carrier} = type {{ {fields} }}' in ir
        for name in ('observe', 'relay'):
            assert f'define hidden ptr @fn_{name}_{function}(%{carrier} %p0, i64 %p1)' in ir
        assert f'store %{carrier} %p0, ptr %capture.0' in ir
        assert f'%p0 = load %{carrier}, ptr %capture.0' in ir
        if kind == 'int16':
            header = 'i64, i64, i64, i64, ptr, ptr, i32, i32'
            slots = f'{header}, %{carrier}, i64, %{carrier}, i64'
            for name in ('observe', 'relay'):
                assert f'%r2.task.frame.{name}_{function} = type {{ {slots},' in ir
            assert 'sext i16' in ir
        run('opt-18', '-passes=verify', '-disable-output', producer)
        print(f'{profile}: direct and relayed nullable {kind} inputs retain presence and value.', flush=True)
    assert len(archives) == 1, archives


def main(kind):
    parser = argparse.ArgumentParser(description=f'Check nullable {kind} inputs across cooperative waits.')
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native, kind)


if __name__ == '__main__':
    main('int')
