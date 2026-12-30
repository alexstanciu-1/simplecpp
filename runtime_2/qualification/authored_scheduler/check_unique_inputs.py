"""Check move-only task inputs and controlled-owner frame retirement."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, run


SUCCESS = b'arg|start|seen:3|finally:13|D13|delivery:13:empty|'
REPLACED = b'arg|start|seen:3|finally:13|D13|replacement|delivery:42:empty|'
OPERAND_FAILED = b'arg|D3|operand|delivery:42:empty|'
CLOSED_OWNER = b'D91|91|'


def observe(program, probe, endpoint):
    outputs = (SUCCESS, REPLACED, SUCCESS, REPLACED, OPERAND_FAILED, OPERAND_FAILED, CLOSED_OWNER)
    for mode, output in enumerate(outputs):
        result = run(program, *(['mode'] * mode), env={
            'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'real',
        })
        waits = (endpoint + b':0.001000000\n') * (2 if mode < 4 else 0)
        assert (result.stdout, result.stderr) == (output, waits), result


def verify_plan(generated, manifest):
    source = lambda name: generated / manifest['sources'][f'async-unique-input/{name}.phs']
    caller = source('main').read_text()
    closed = caller.split('@fn_closed_owner() {', 1)[1].split('\n}', 1)[0]
    entry = caller.split('define i32 @main(', 1)[1].split('\n}', 1)[0]
    assert '@dispose.unique.r_Captured.complete(' in closed and '%control' not in closed
    assert 'getelementptr { %control, %r_Captured }, ptr null' in entry
    assert 'store %control { i32 1, i32 1, i32 1, ptr @finish.r_Captured' in entry
    producer = source('producer').read_text()
    assert 'llvm.coro.' not in producer and 'call void @retain(' not in producer
    for name in ('inspect_owner', 'relay_owner'):
        maker = producer.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        failure = maker.split('failed:\n', 1)[1].split('initialize:\n', 1)[0]
        assert failure == '  ret ptr null\n'
        assert 'store ptr %owner.0, ptr %capture.0\n  store ptr null, ptr %p0\n' in maker
        drop = producer.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
        assert drop.count('@release(ptr %release.input.0)') == 1
        assert 'store ptr null, ptr %p0\n  call void @release(ptr %release.input.0)' in drop
    for name in ('main', 'producer'):
        run('opt-18', '-passes=verify', '-disable-output', source(name))


def verify(sdk, work, natives):
    app = work / 'unique-inputs'
    shutil.copytree(ROOT / 'unique_inputs', app)
    probe = work / 'wait-error.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', probe)
    for native in natives:
        observe(native, probe, b'nanosleep')
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, probe, b'clock_nanosleep')
        for mode in (0, 2):
            for delay in (1, 2):
                result = run(program, *(['mode'] * mode), env={
                    'LD_PRELOAD': str(probe), 'SCPP_WAIT_MODE': 'first' if delay == 1 else 'late',
                })
                expected = b'arg|start|D3|' if delay == 1 else b'arg|start|seen:3|D13|'
                expected += b'runtime_2 cooperative wait failed|delivery:42:empty|'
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
        print(f'{profile}: guarded unique staging, direct and relayed move, and exactly-once retirement.', flush=True)
    assert len(archives) == 1, archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native)
