"""Qualify the private cooperative vector<int> input on an installed SDK."""

import argparse
import json
from pathlib import Path
import re
import shutil
import struct

from check_installed import ROOT, check_cooperative_links, installed_build, rejected, run


REPORT = struct.Struct('@NNN')
TIMER = b':0.001000000\n'


def prior_tail(mode):
    return b':3:7:15|' if mode % 4 >= 2 or mode >= 8 else b':3:33:12|'


def output(mode):
    start = b'arg|'
    if mode >= 8:
        return start + b'operand|delivery:42' + prior_tail(mode)
    start += b'start|seen:2:3|finally:3:13:9|'
    return start + (b'replacement|delivery:42' if mode % 2 else b'delivery:22') + prior_tail(mode)


def observe(program, wait, endpoint, allocation=None):
    preload = str(wait) if allocation is None else f'{allocation}:{wait}'
    for mode in range(10):
        result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real'})
        stderr = result.stderr
        if allocation is not None:
            observed, denied, live = REPORT.unpack(stderr[-REPORT.size:])
            assert observed and not denied and not live, result
            stderr = stderr[:-REPORT.size]
        assert (result.stdout, stderr) == (output(mode), (endpoint + TIMER) * (2 if mode < 8 else 0)), result


def faults(program, wait, allocation):
    preload = f'{allocation}:{wait}'
    endpoint = b'clock_nanosleep' + TIMER
    for mode in (0, 2, 4, 6):
        for delay, selected in ((1, 'first'), (2, 'late')):
            result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': selected})
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            expected = b'arg|start|' + (b'seen:2:3|' if delay == 2 else b'')
            expected += b'runtime_2 cooperative wait failed|delivery:42' + prior_tail(mode)
            assert observed and not denied and not live, result
            assert (result.stdout, result.stderr[:-REPORT.size]) == (expected, endpoint * delay), result

    # Deny the guarded caller copy, root frame, child copy/frame, and live resize in order.
    for mode, sizes in ((0, (16, None, 800)), (4, (16, None, 16, None, 800))):
        for ordinal, size in enumerate(sizes, start=3):
            result = run(program, *(['mode'] * mode), expected=1, env={
                'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real', 'SCPP_VECTOR_ALLOC_AT': str(ordinal),
            })
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed == ordinal and not live and denied > 0, result
            if size is not None:
                assert denied == size, result
            stdout = b'delivery:42:2:3:0|'
            stderr = b'allocation_failed\n'
            if size == 800:
                stdout = b'arg|start|seen:2:3|delivery:42:3:33:12|'
                stderr = endpoint + stderr
            elif ordinal > 3:
                stdout = b'arg|delivery:42:3:33:12|'
            assert (result.stdout, result.stderr[:-REPORT.size]) == (stdout, stderr), result


def verify_plan(generated, manifest):
    sources = [generated / manifest['sources'][f'async-vector-input/{name}.phs'] for name in ('main', 'producer')]
    caller, producer = (source.read_text() for source in sources)
    assert 'llvm.coro.' not in producer
    assert re.search(r'@bytes.i64.copy\(.*?@fn_later\(.*?call ptr @fn_inspect_vector\(ptr ', caller, re.S)
    for name in ('inspect_vector', 'relay_vector'):
        make = producer.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        assert make.startswith('ptr %p0, i64 %p1)')
        assert make.split('failed:\n', 1)[1].split('initialize:\n', 1)[0] == '  ret ptr null\n'
        assert 'ptr %capture.0, ptr %p0, i64 16, i1 false)\n  call void @bytes.i64.init(ptr %p0)' in make
        drop = producer.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
        assert drop.count('@bytes.i64.drop(ptr %p0)') == 1
        if name == 'relay_vector':
            assert re.search(r'%v0 = getelementptr .*?, ptr %s1, i32 0, i32 0', drop)
            assert 'task.cleanup.1:\n  call void @bytes.i64.drop(ptr %v0)' in drop
    for source in sources:
        run('opt-18', '-passes=verify', '-disable-output', source)


def verify(sdk, work, natives):
    app = work / 'vector-inputs'
    shutil.copytree(ROOT / 'vector_inputs', app, ignore=shutil.ignore_patterns('*.c'))
    wait = work / 'wait-error.so'
    allocation = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocation)
    for native in natives:
        observe(native, wait, b'nanosleep')
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, wait, b'clock_nanosleep', allocation)
        faults(program, wait, allocation)
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', program).stdout) == [b'libc.so.6']
        archives.add(check_cooperative_links(manifest, sdk))
        verify_plan(generated, manifest)
        print(f'{profile}: isolated vector snapshot, frame resize, cancellation and counted rollback.', flush=True)
    assert len(archives) == 1, archives

    # Rebuild after a denied neighboring family, then recover the same source.
    producer = app / 'producer.phs'
    original = producer.read_text()
    changed = original.replace('return await inspect_vector($input, $fail);', 'return await inspect_vector($input, !$fail);')
    producer.write_text(changed)
    edited = installed_build(sdk / 'scpp', app)
    assert run(edited, *(['mode'] * 4)).stdout == output(5)
    producer.write_text(changed.replace('relay_vector(vector<int>', 'relay_vector(vector<bool>'))
    rejected(sdk / 'scpp', app, b'Async parameters require a supported owned by-value type')
    producer.write_text(original)
    recovered = installed_build(sdk / 'scpp', app)
    observe(recovered, wait, b'clock_nanosleep', allocation)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native)
