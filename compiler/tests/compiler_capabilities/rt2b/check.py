"""Linux LP64. Run from a built checkout on dev002, with a fresh WORK directory.

python3 -B compiler/tests/compiler_capabilities/rt2b/check.py WORK --rounds 9 --iterations 200000
Run --sanitize separately. Only the emitted units are instrumented in that mode.
"""
import argparse
import json
import os
from pathlib import Path
import statistics
import subprocess
import time

HERE = Path(__file__).resolve().parent
ROOT = HERE.parents[3]
ENV = dict(os.environ, XDEBUG_MODE='off')


def run(*args):
    return subprocess.run(args, cwd=ROOT, env=ENV, check=True, text=True,
                          stdout=subprocess.PIPE, timeout=120).stdout


def build(mode, args):
    out = args.work / mode
    flags = ['clang++', '-std=c++23', '-stdlib=libc++', '-O2', '-Wno-override-module', '-Wno-unused-command-line-argument',
             '-I', ROOT / 'runtime/generated/public']
    if args.sanitize:
        flags.extend(['-fsanitize=address,undefined', '-fno-sanitize-recover=all'])
    source = out / 'main.cpp' if mode == 'cpp' else out / 'main.ll'
    libraries = [args.build / 'libscpp_runtime.a']
    if mode == 'llvm':
        libraries.insert(0, args.build / 'libscpp_llvm_support.a')
    started = time.monotonic()
    run(args.php, 'compiler/tools/lowered_ir.php', mode, HERE, out)
    emitted = time.monotonic()
    units = sorted(out.glob('*' + source.suffix))
    assert len(units) == 2 and source in units
    if mode == 'llvm':
        assert not list(out.rglob('*.cpp'))
    objects = []
    for unit in units:
        obj = unit.with_suffix('.o')
        if args.sanitize and mode == 'llvm':
            import re
            patched = unit.with_suffix('.asan.ll')
            patched.write_text(re.sub(r'^define (.*?)( personality| \{)', r'define \1 sanitize_address\2',
                                      unit.read_text(), flags=re.M))
            unit = patched
        run(*flags, '-ftime-trace', '-c', unit, '-o', obj)
        objects.append(obj)
    compiled = time.monotonic()
    run(*flags, '-fuse-ld=lld', *objects, *libraries, '-o', out / 'app')
    linked = time.monotonic()
    result = run(out / 'app')
    assert result == 'B2RXD1B1Y', (mode, result)
    trace = {}
    for obj in objects:
        for event in json.loads(obj.with_suffix('.json').read_text())['traceEvents']:
            name = event['name']
            if name in ('Total Frontend', 'Total Optimizer', 'Total CodeGenPasses'):
                trace[name] = trace.get(name, 0) + event['dur'] / 1000
    print(mode, 'verified', result, 'ms emit/compile/link/wall',
          *(round(1000 * x, 2) for x in (emitted-started, compiled-emitted, linked-compiled, linked-started)),
          trace, 'source_bytes', source.stat().st_size, 'binary_bytes', (out/'app').stat().st_size, flush=True)
    if args.sanitize:
        return
    run(*flags, '-S', '-emit-llvm', source, '-o', out / 'optimized.ll')
    (out / 'main.s').write_text(run('objdump', '-dr', source.with_suffix('.o')))
    if mode == 'cpp':
        flags.append('-DSCPP_TEST_CPP')
    for exe in ('time', 'count'):
        options = ['-DCOUNT_ALLOCATIONS'] if exe == 'count' else []
        run(*flags, '-fuse-ld=lld', *options, '-Wl,--wrap=main', HERE / 'driver.cpp',
            source.with_suffix('.o'), *libraries, '-o', out / exe)
    counts = run(out / 'count', '1')
    (out / 'counts.csv').write_text(counts)
    print(mode, 'calls,total,peak,peak_usable,weak,weak_usable,requests...', flush=True)
    print(counts, end='', flush=True)
    # Requested bytes are the representation contract. Allocator rounding is observational.
    rows = {name: list(map(int, row)) for name, *row in (x.split(',') for x in counts.splitlines())}
    for name in ('tiny', 'class', 'copy', 'lock'):
        assert rows[name][0:2] == [1, 16], (mode, name, rows[name])
    assert rows['managed'][6:] == [40, 45], rows
    assert rows['cast'][0:2] == [1, 40], rows
    assert rows['expired'][0:2] == [1, 136] and rows['expired'][4] == 136, rows


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('work', type=Path)
    parser.add_argument('--build', type=Path, default=ROOT / 'build/clang')
    parser.add_argument('--php', default='php')
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--rounds', type=int, default=0)
    parser.add_argument('--iterations', type=int, default=200000)
    args = parser.parse_args()
    args.work = args.work.resolve()
    args.work.mkdir(parents=True, exist_ok=True)
    modes = ['cpp', 'llvm']
    for mode in modes:
        build(mode, args)
    if args.sanitize or not args.rounds:
        return
    samples = {}
    with (args.work / 'times.csv').open('w') as stream:
        for r in range(args.rounds + 1):
            modes.reverse()
            for mode in modes:
                for line in run(args.work / mode / 'time', str(args.iterations)).splitlines():
                    name, elapsed = line.split(',')
                    if r:
                        samples.setdefault((mode, name), []).append(float(elapsed))
                        print(r, mode, name, elapsed, sep=',', file=stream)
    for (mode, name), values in sorted(samples.items()):
        print(mode, name, 'median ns', statistics.median(values))


if __name__ == '__main__':
    main()
