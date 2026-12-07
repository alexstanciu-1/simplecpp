"""Measure multi-unit dispatch and closure fixtures. Use an idle dev002 with its staged runtime."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from statistics import median
import json
import os
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[2]
env = {**os.environ, 'XDEBUG_MODE': 'off'}
clang = ['clang++-18', '-O2', '-std=c++23', '-stdlib=libc++', '-I', root / 'runtime/generated/public']
modes = ['current-cpp', 'cpp', 'llvm']
expected = {'dispatch': b'5:15:16:R17:5S', 'callables': b'16:11:10:5:12:12:12:12:15:11:19DE'}

def run(cmd):
    return subprocess.run(cmd, check=True, capture_output=True, env=env, cwd=root).stdout

def elapsed(start):
    return (time.perf_counter_ns() - start) / 1e6

with tempfile.TemporaryDirectory() as tmp, ThreadPoolExecutor(max_workers=4) as pool:
    work = Path(tmp)
    helpers = []
    for name in ('entry', 'owners', 'cleanup'):
        obj = work / (name + '.o')
        run([*clang, '-c', root / f'compiler/05_backend/emit_llvm/native/{name}.cpp', '-o', obj])
        helpers.append(obj)
    for case, output in expected.items():
        rows = {mode: [] for mode in modes}
        for i in range(6):
            for mode in modes[i % 3:] + modes[:i % 3]:
                out = work / case / mode
                stats = json.loads(run(['php8.5', 'compiler/tools/lowered_ir.php', mode,
                                        root / 'compiler/tests/fixtures/lowered_ir' / case, out]))
                units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
                assert units
                objects = [out / f'application-{n}.o' for n in range(len(units))]
                start = time.perf_counter_ns()
                list(pool.map(run, [[*clang, '-c', unit, '-o', obj] for unit, obj in zip(units, objects)]))
                compile_ms = elapsed(start)
                start = time.perf_counter_ns()
                exe = out / 'app'
                run([*clang, '-fuse-ld=lld', *objects, *(helpers if mode == 'llvm' else []),
                     root / 'build/clang/libscpp_runtime.a', '-o', exe])
                link_ms = elapsed(start)
                start = time.perf_counter_ns()
                actual = run([exe])
                exec_ms = elapsed(start)
                assert actual == output, (mode, actual)
                if i:
                    rows[mode].append([stats[k] / 1e6 for k in ('publication_ns', 'body_ns', 'emit_ns', 'total_ns')]
                                      + [stats['process_peak_bytes'] / 2**20, compile_ms, link_ms, exec_ms])
        for mode, samples in rows.items():
            print(case, mode, *[round(median(column), 3) for column in zip(*samples)], flush=True)

    # Compare identical executable startup with zero and one million cross-unit calls.
    for mode in modes:
        out = work / 'cycles' / mode
        run(['php8.5', 'compiler/tools/lowered_ir.php', mode, root / 'compiler/tests/fixtures/lowered_ir/dispatch_cycles', out])
        units = sorted(out.rglob('*.ll' if mode == 'llvm' else '*.cpp'))
        exe = out / 'app'
        run([*clang, '-fuse-ld=lld', *units, *(helpers if mode == 'llvm' else []),
             root / 'build/clang/libscpp_runtime.a', '-o', exe])
        timings = [[], []]
        for i in range(10):
            for busy in [i % 2, 1 - i % 2]:
                start = time.perf_counter_ns()
                actual = run([exe, 'run'] if busy else [exe])
                duration = elapsed(start)
                assert actual == (b'1000002000000' if busy else b'0'), (mode, actual)
                if i:
                    timings[busy].append(duration)
        print('cycles', mode, *[round(median(series), 3) for series in timings], flush=True)
