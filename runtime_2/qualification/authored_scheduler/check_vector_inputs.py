"""Qualify private cooperative vector<int> and vector<bool> inputs on an installed SDK."""

import argparse
from dataclasses import dataclass
import json
from pathlib import Path
import re
import shutil
import struct

from check_installed import ROOT, check_cooperative_links, installed_build, rejected, run


REPORT = struct.Struct('@NNN')
TIMER = b':0.001000000\n'


@dataclass(frozen=True)
class VectorInput:
    slot: str
    stride: int
    seen: bytes
    finalizer: bytes
    result: bytes
    initial: bytes
    mutated: bytes
    rebound: bytes

    def caller_after_operand(self, mode):
        return self.rebound if mode % 4 >= 2 or mode >= 8 else self.mutated


INTEGER = VectorInput(
    'i64', 8, b'seen:2:3|', b'finally:3:13:9|', b'22',
    b':2:3:0|', b':3:33:12|', b':3:7:15|',
)
BOOLEAN = VectorInput(
    'u8', 1, b'seen:2:true|', b'finally:3:false:true|', b'2',
    b':2:true:false|', b':3:false:true|', b':3:false:false|',
)


def output(mode, vector):
    tail = vector.caller_after_operand(mode)
    if mode >= 8:
        return b'arg|operand|delivery:42' + tail
    delivery = b'replacement|delivery:42' if mode % 2 else b'delivery:' + vector.result
    return b'arg|start|' + vector.seen + vector.finalizer + delivery + tail


def observe(program, wait, endpoint, vector, allocation=None):
    preload = str(wait) if allocation is None else f'{allocation}:{wait}'
    for mode in range(10):
        result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real'})
        stderr = result.stderr
        if allocation is not None:
            observed, denied, live = REPORT.unpack(stderr[-REPORT.size:])
            assert observed and not denied and not live, result
            stderr = stderr[:-REPORT.size]
        assert (result.stdout, stderr) == (output(mode, vector), (endpoint + TIMER) * (2 if mode < 8 else 0)), result


def faults(program, wait, allocation, vector):
    preload = f'{allocation}:{wait}'
    endpoint = b'clock_nanosleep' + TIMER
    for mode in (0, 2, 4, 6):
        for delay, selected in ((1, 'first'), (2, 'late')):
            result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': selected})
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            expected = b'arg|start|' + (vector.seen if delay == 2 else b'')
            expected += b'runtime_2 cooperative wait failed|delivery:42' + vector.caller_after_operand(mode)
            assert observed and not denied and not live, result
            assert (result.stdout, result.stderr[:-REPORT.size]) == (expected, endpoint * delay), result

    # Deny the guarded caller copy, root frame, child copy/frame, and live resize in order.
    copy = 2 * vector.stride
    resize = 100 * vector.stride
    for mode, sizes in ((0, (copy, None, resize)), (4, (copy, None, copy, None, resize))):
        for ordinal, size in enumerate(sizes, start=3):
            result = run(program, *(['mode'] * mode), expected=1, env={
                'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real', 'SCPP_VECTOR_ALLOC_AT': str(ordinal),
            })
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed == ordinal and not live and denied > 0, result
            if size is not None:
                assert denied == size, result
            stdout = b'delivery:42' + vector.initial
            stderr = b'allocation_failed\n'
            if size == resize:
                stdout = b'arg|start|' + vector.seen + b'delivery:42' + vector.mutated
                stderr = endpoint + stderr
            elif ordinal > 3:
                stdout = b'arg|delivery:42' + vector.mutated
            assert (result.stdout, result.stderr[:-REPORT.size]) == (stdout, stderr), result


def verify_plan(generated, manifest, vector):
    sources = [generated / manifest['sources'][f'async-vector-input/{name}.phs'] for name in ('main', 'producer')]
    caller, producer = (source.read_text() for source in sources)
    assert 'llvm.coro.' not in producer
    provider = f'@bytes.{vector.slot}'
    assert re.search(rf'{re.escape(provider)}\.copy\(.*?@fn_later\(.*?call ptr @fn_inspect_vector\(ptr ', caller, re.S)
    for unit in (caller, producer):
        copy = unit.split(f'define internal i1 {provider}.copy(', 1)[1].split('\n}', 1)[0]
        assert f'%length = mul nuw i64 %n, {vector.stride}' in copy
    if vector == BOOLEAN:
        resume = producer.split('define internal void @fn_inspect_vector.resume(', 1)[1].split('\n}', 1)[0]
        assert 'load i8' in resume and 'zext i8' in resume and 'store i8' in resume
    for name in ('inspect_vector', 'relay_vector'):
        make = producer.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        assert make.startswith('ptr %p0, i64 %p1)')
        assert make.split('failed:\n', 1)[1].split('initialize:\n', 1)[0] == '  ret ptr null\n'
        assert f'ptr %capture.0, ptr %p0, i64 16, i1 false)\n  call void {provider}.init(ptr %p0)' in make
        drop = producer.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
        assert drop.count(f'{provider}.drop(ptr %p0)') == 1
        if name == 'relay_vector':
            assert re.search(r'%v0 = getelementptr .*?, ptr %s1, i32 0, i32 0', drop)
            assert f'task.cleanup.1:\n  call void {provider}.drop(ptr %v0)' in drop
    for source in sources:
        run('opt-18', '-passes=verify', '-disable-output', source)


def verify(sdk, work, natives):
    work.mkdir(parents=True, exist_ok=True)
    fixture = ROOT / 'vector_inputs'
    wait = work / 'wait-error.so'
    allocation = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocation)
    for native in natives:
        observe(native, wait, b'nanosleep', INTEGER)
    archives = set()
    for name, vector, source, directory in (
        ('int', INTEGER, fixture, 'vector-inputs'),
        ('bool', BOOLEAN, fixture / 'boolean', 'bool-vector-inputs'),
    ):
        app = work / directory
        app.mkdir()
        shutil.copyfile(fixture / 'module.json', app / 'module.json')
        for file in ('main.phs', 'producer.phs'):
            shutil.copyfile(source / file, app / file)
        archives.update(verify_case(sdk, app, name, vector, wait, allocation))
    assert len(archives) == 1, archives


def verify_case(sdk, app, name, vector, wait, allocation):
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        observe(program, wait, b'clock_nanosleep', vector, allocation)
        faults(program, wait, allocation, vector)
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        assert re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', program).stdout) == [b'libc.so.6']
        archives.add(check_cooperative_links(manifest, sdk))
        verify_plan(generated, manifest, vector)
        print(f'{profile}: vector<{name}> snapshot isolation, frame resize, failed waits and counted rollback.', flush=True)

    # Rebuild after a denied neighboring family, then recover the same source.
    producer = app / 'producer.phs'
    original = producer.read_text()
    changed = original.replace('return await inspect_vector($input, $fail);', 'return await inspect_vector($input, !$fail);')
    producer.write_text(changed)
    edited = installed_build(sdk / 'scpp', app)
    assert run(edited, *(['mode'] * 4)).stdout == output(5, vector)
    producer.write_text(changed.replace(f'relay_vector(vector<{name}>', 'relay_vector(vector<float>'))
    rejected(sdk / 'scpp', app, b'Async parameters require a supported owned by-value type')
    if vector == BOOLEAN:
        producer.write_text(original.replace('inspect_vector(vector<bool> $input', 'inspect_vector(vector<bool> &$input', 1))
        rejected(sdk / 'scpp', app, b'Async parameters require a supported owned by-value type')
        producer.write_text(original.replace('bool $fail): int', 'bool $fail): vector<bool>', 1))
        rejected(sdk / 'scpp', app, b'Unpublished async result')
    producer.write_text(original)
    recovered = installed_build(sdk / 'scpp', app)
    observe(recovered, wait, b'clock_nanosleep', vector, allocation)
    return archives


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.native)
