"""Check that cooperative tasks capture weak observers without retaining their payloads."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


OPERAND_FAILED = b'arg|D3|operand|delivery:42:7|D7|'


def state(mode):
    if mode % 4 >= 2:
        return b'arg|D3|start|', b'0', b'D7|'
    return b'arg|start|', b'3', b'D7|D3|'


def observe(program, probe, endpoint):
    for mode in range(10):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        if mode >= 8:
            assert (result.stdout, result.stderr) == (OPERAND_FAILED, b''), result
            continue
        entry, observed, drops = state(mode)
        expected = entry + b'seen:' + observed + b'|finally:' + observed + b'|'
        expected += b'replacement|delivery:42' if mode % 2 else b'delivery:' + observed
        assert (result.stdout, result.stderr) == (
            expected + b':7|' + drops, (endpoint + b':0.001000000\n') * 2,
        ), result


def verify_plan(generated, manifest):
    producer = generated / manifest['sources']['async-weak-input/producer.phs']
    ir = producer.read_text()
    assert 'llvm.coro.' not in ir
    for name in ('inspect_owner', 'relay_owner'):
        maker = ir.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        failure = maker.split('failed:\n', 1)[1].split('initialize:\n', 1)[0]
        assert failure == '  ret ptr null\n'
        assert 'store ptr %owner.0, ptr %capture.0\n  store ptr null, ptr %p0\n' in maker
        assert '@retain' not in maker
        drop = ir.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
        assert 'store ptr null, ptr %p0\n  call void @release.weak(ptr %release.input.0)' in drop
        assert '@release(ptr %release.input.0)' not in drop
    run('opt-18', '-passes=verify', '-disable-output', producer)


def verify(sdk, work, natives):
    app = work / 'weak-inputs'
    shutil.copytree(ROOT / 'weak_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep')
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep')
        for mode in (0, 2, 4, 6):
            entry, observed, drops = state(mode)
            for delay in (1, 2):
                result = run(program, *(['mode'] * mode), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = entry
                if delay == 2:
                    expected += b'seen:' + observed + b'|'
                expected += b'runtime_2 cooperative wait failed|delivery:42:7|' + drops
                assert (result.stdout, result.stderr) == (
                    expected, b'clock_nanosleep:0.001000000\n' * delay,
                ), result
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archive = check_cooperative_links(manifest, sdk)
        archives.add(archive)
        verify_plan(generated, manifest)
        print(f'{profile}: direct and relayed weak input preserves expiry and releases its control.', flush=True)
    assert len(archives) == 1, archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native)
