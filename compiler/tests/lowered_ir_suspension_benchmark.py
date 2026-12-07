"""Measure the three backend paths on each suspension fixture on an idle benchmark host."""
from pathlib import Path
from statistics import median
import json
import os
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[2]
env = {**os.environ, 'XDEBUG_MODE': 'off'}
modes = ['current-cpp', 'cpp', 'llvm']
clang = ['clang++-18', '-stdlib=libc++', '-O2', '-std=c++23', '-I', root / 'runtime/generated/public']

def run(command):
    return subprocess.run(command, cwd=root, env=env, stdout=subprocess.PIPE, check=True)

def timed(command):
    start = time.perf_counter_ns()
    run(command)
    return (time.perf_counter_ns() - start) / 1e6

with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    # Runtime helpers are reusable. Exclude their compilation from application object timings.
    helpers = []
    for name in ['entry', 'owners', 'cleanup', 'tasks']:
        obj = work / (name + '.o')
        run([*clang, '-c', root / ('compiler/05_backend/emit_llvm/native/' + name + '.cpp'), '-o', obj])
        helpers.append(obj)
    for case in ['generator', 'await']:
        source = root / ('compiler/tests/fixtures/lowered_ir/suspension/' + case + '.phs')
        results = {m: [] for m in modes}
        for i in range(6):
            for mode in modes[i % 3:] + modes[:i % 3]:
                code = work / ('unit.ll' if mode == 'llvm' else 'unit.cpp')
                r = json.loads(run(['php8.5', 'compiler/tools/lowered_ir.php', mode, source, code]).stdout)
                obj, exe = work / 'unit.o', work / 'app'
                compile_ms = timed([*clang, '-c', code, '-o', obj])
                link_ms = timed([*clang, '-fuse-ld=lld', obj, *(helpers if mode == 'llvm' else []),
                                 root / 'build/clang/libscpp_runtime.a', '-o', exe])
                start = time.perf_counter_ns()
                proc = subprocess.run([exe, 'x', 'x'] if case == 'generator' else [exe], capture_output=True)
                process_ms = (time.perf_counter_ns() - start) / 1e6
                expected = (0, b'AS11BR22ELCX', b'') if case == 'generator' else (10, b'SRMDD', b'')
                assert (proc.returncode, proc.stdout, proc.stderr) == expected
                if i:
                    results[mode].append([r[k] / 1e6 for k in ['publication_ns','body_ns','emit_ns','total_ns']]
                                         + [r['process_peak_bytes'] / 2**20, compile_ms, link_ms, process_ms])
        for mode, rows in results.items():
            print(case, mode, *[round(median(col), 3) for col in zip(*rows)], flush=True)
