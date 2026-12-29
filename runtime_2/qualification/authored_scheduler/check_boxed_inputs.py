"""Qualify packed mixed and dynamic inputs across cooperative waits."""

import argparse
import json
from pathlib import Path
import shutil

from check_installed import ROOT, check_cooperative_links, installed_build, rejected, run
from check_vector_inputs import REPORT, TIMER


TEXT = b'shared text with counted\0tail'
EXTRA = b'new heap-backed frame text\0tail'
PRIOR = b'delivery:77'


def rebound(mode):
    return mode % 4 >= 2 or mode >= 8


def seen(family, mode):
    value = b'19' if family == 'dynamic' and not rebound(mode) else b'3'
    return b'seen:' + value + b':' + TEXT + b'|'


def bindings(family, mode, wrote):
    if family == 'mixed':
        return b':19:3|'
    if rebound(mode):
        return b':19:23|' if wrote else b':19:3|'
    return b':23:23|' if wrote else b':19:19|'


def observe(program, wait, endpoint, family, allocation=None):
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
        if mode >= 8:
            expected = b'arg|operand|' + PRIOR
        else:
            expected = b'arg|start|' + seen(family, mode) + b'finally:23:' + EXTRA + b'|'
            expected += b'replacement|' + PRIOR if mode % 2 else b'delivery:23'
        assert (result.stdout, stderr) == (expected + bindings(family, mode, mode < 8),
                                          (endpoint + TIMER) * (2 if mode < 8 else 0)), result
    return counts


def faults(program, wait, allocation, family, counts):
    preload = f'{allocation}:{wait}'
    endpoint = b'clock_nanosleep' + TIMER
    for mode in (0, 2, 4, 6):
        for delay, selected in ((1, 'first'), (2, 'late')):
            result = run(program, *(['mode'] * mode), env={'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': selected})
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed and not denied and not live, result
            expected = b'arg|start|' + (seen(family, mode) if delay == 2 else b'')
            expected += b'runtime_2 cooperative wait failed|' + PRIOR + bindings(family, mode, delay == 2)
            assert (result.stdout, result.stderr[:-REPORT.size]) == (expected, endpoint * delay), result

    for mode in (0, 4):
        delivered = 0
        for ordinal in range(1, counts[mode] + 1):
            result = run(program, *(['mode'] * mode), expected=1, env={
                'LD_PRELOAD': preload, 'SCPP_WAIT_MODE': 'real', 'SCPP_VECTOR_ALLOC_AT': str(ordinal),
            })
            observed, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert observed >= ordinal and denied and not live, (ordinal, result)
            assert result.stderr[:-REPORT.size] in tuple(endpoint * n + b'allocation_failed\n' for n in range(3)), result
            if result.stdout:
                started = b'|start|' in result.stdout
                wrote = seen(family, mode) in result.stdout
                if started or family == 'dynamic':
                    tails = (bindings(family, mode, wrote),)
                else:
                    tails = (bindings(family, mode, False), b':3:3|')
                assert result.stdout.endswith(tuple(PRIOR + tail for tail in tails)), result
                delivered += 1
        assert 0 < delivered < counts[mode]
        print(f'{family} mode {mode}: {counts[mode]} allocation denials, {delivered} prior-destination observations, zero live blocks.')


def verify_plan(generated, manifest, family):
    producer = generated / manifest['sources']['async-boxed-input/producer.phs']
    ir = producer.read_text()
    box = f'%r2.box.{family}'
    assert f'{box} = type {{ i64, i64, i64 }}' in ir and 'llvm.coro.' not in ir
    for name in ('inspect_box', 'relay_box'):
        make = ir.split(f'define hidden ptr @fn_{name}(', 1)[1].split('\n}', 1)[0]
        assert make.startswith('ptr %p0, i64 %p1)')
        assert make.split('failed:\n', 1)[1].split('initialize:\n', 1)[0] == '  ret ptr null\n'
        assert f'load {box}, ptr %p0' in make and f'store {box} zeroinitializer, ptr %p0' in make
        drop = ir.split(f'define internal void @fn_{name}.destroy(', 1)[1].split('\n}', 1)[0]
        assert drop.count('@boxed.reset(ptr %p0)') == 1
    run('opt-18', '-passes=verify', '-disable-output', producer)


def verify(sdk, work, family, natives):
    app = work / f'{family}-inputs'
    shutil.copytree(ROOT / 'boxed_inputs', app)
    if family == 'dynamic':
        for source in app.glob('*.phs'):
            source.write_text(source.read_text().replace('mixed', 'dynamic'))
    wait = work / 'wait-error.so'
    allocation = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'wait_modes' / 'probe.c', '-ldl', '-o', wait)
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        ROOT / 'vector_inputs' / 'allocation.c', '-o', allocation)
    for program in natives:
        observe(program, wait, b'nanosleep', family)
    archives = set()
    for profile, flags in (('debug', ()), ('release', ('--release',))):
        program = installed_build(sdk / 'scpp', app, *flags)
        counts = observe(program, wait, b'clock_nanosleep', family, allocation)
        faults(program, wait, allocation, family, counts)
        generated = app / f'.scpp/{profile}/compiler/generated'
        manifest = json.loads((generated / 'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls'))
        assert not any(manifest['adapters'].values()) and not list(generated.rglob('*.cpp'))
        archives.add(check_cooperative_links(manifest, sdk))
        verify_plan(generated, manifest, family)
        print(f'{profile}: {family} ownership, cancellation and counted rollback.', flush=True)
    assert len(archives) == 1, archives

    producer = app / 'producer.phs'
    original = producer.read_text()
    producer.write_text(original.replace(f'relay_box({family} $input', f'relay_box(const {family} &$input'))
    rejected(sdk / 'scpp', app, b'Async parameters require a supported owned by-value type')
    producer.write_text(original)
    recovered = installed_build(sdk / 'scpp', app)
    observe(recovered, wait, b'clock_nanosleep', family, allocation)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('family', choices=('mixed', 'dynamic'))
    parser.add_argument('--native', type=Path, action='append', default=[])
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve(), args.family, args.native)
