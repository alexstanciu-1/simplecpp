"""Qualify the private cooperative hash<string,int> input on an installed SDK."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, rejected, run
from check_vector_inputs import REPORT, TIMER


TEXT = b'heap-backed input with counted\0tail'
SEEN = b'seen:2:' + TEXT + b':|'
DELIVERY = b'delivery:77'


def caller(mode):
    return b':1:rebuilt|' if mode % 4 >= 2 or mode >= 8 else b':2:changed|'


def observe(program, wait, endpoint, allocation=None):
    preload = str(wait) if allocation is None else f'{allocation}:{wait}'
    counts = {}
    for mode in range(10):
        result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real'})
        stderr = result.stderr
        if allocation is not None:
            count, denied, live = REPORT.unpack(stderr[-REPORT.size:])
            assert count and not denied and not live, result
            counts[mode] = count
            stderr = stderr[:-REPORT.size]
        expected = b'arg|'
        if mode >= 8:
            expected += b'operand|' + DELIVERY
        else:
            expected += b'start|' + SEEN + b'finally:42:producer:added|'
            expected += b'replacement|' + DELIVERY if mode % 2 else b'delivery:42'
        assert (result.stdout, stderr) == (expected + caller(mode), (endpoint + TIMER) * (2 if mode < 8 else 0)), result
    return counts


def faults(program, wait, allocation, counts):
    preload = f'{allocation}:{wait}'
    endpoint = b'clock_nanosleep' + TIMER
    for mode in (0, 2, 4, 6):
        for delay, selected in ((1, 'first'), (2, 'late')):
            result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': selected})
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed and not denied and not live, result
            expected = b'arg|start|' + (SEEN if delay == 2 else b'')
            expected += b'runtime_2 cooperative wait failed|' + DELIVERY + caller(mode)
            assert (result.stdout, result.stderr[:-REPORT.size]) == (expected, endpoint * delay), result

    for mode in (0, 4):
        delivered = 0
        for ordinal in range(1, counts[mode] + 1):
            result = run(program, *(['mode'] * mode), expected=1, env={
                'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real', 'SCPP_VECTOR_ALLOC_AT': str(ordinal),
            })
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed >= ordinal and denied and not live, (ordinal, result)
            assert result.stderr[:-REPORT.size] in (b'allocation_failed\n', endpoint + b'allocation_failed\n'), result
            if b'delivery:' in result.stdout:
                tail = b':2:' + TEXT + b'|' if not result.stdout.startswith(b'arg|') else caller(mode)
                assert result.stdout.endswith(DELIVERY + tail), result
                delivered += 1
            else:
                assert not result.stdout, result
        assert 0 < delivered < counts[mode]
        print(f'mode {mode}: {counts[mode]} allocation denials, {delivered} prior-destination observations, zero live blocks.')


def verify_plan(generated, manifest):
    producer = generated / manifest['sources']['async-hash-input/producer.phs']
    ir = producer.read_text()
    assert 'llvm.coro.' not in ir
    for name in ('inspect_hash', 'relay_hash'):
        make = ir.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        assert make.startswith('ptr %p0, i64 %p1)')
        assert make.split('failed:\n', 1)[1].split('initialize:\n', 1)[0] == '  ret ptr null\n'
        assert 'ptr %capture.0, ptr %p0, i64 64, i1 false)' in make
        for field, key in enumerate(('i64', 'string', 'i64', 'i64')):
            place = f'%capture.0.field.{field}' if field else '%p0'
            assert f'@bytes.{key}.init(ptr {place})' in make
            drop = ir.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
            assert f'@bytes.{key}.drop(ptr {place})' in drop
    run('opt-18', '-passes=verify', '-disable-output', producer)


def verify(sdk, work, natives):
    app = work / 'hash-inputs'
    shutil.copytree(ROOT / 'hash_inputs', app)
    wait = work / 'wait-error.so'
    allocation = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocation)
    for program in natives:
        observe(program, wait, b'nanosleep')
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        counts = observe(program, wait, b'clock_nanosleep', allocation)
        faults(program, wait, allocation, counts)
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archives.add(check_cooperative_links(manifest, sdk))
        verify_plan(generated, manifest)
        print(f'{profile}: isolated hash inputs, growth, cancellation and counted rollback.', flush=True)
    assert len(archives) == 1, archives

    producer = app / 'producer.phs'
    original = producer.read_text()
    producer.write_text(original.replace('relay_hash(hash<string,int> $input', 'relay_hash(const hash<string,int> &$input'))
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
