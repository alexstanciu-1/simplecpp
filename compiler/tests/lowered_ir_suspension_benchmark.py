"""Measure the three backend paths on each suspension fixture on an idle benchmark host."""
from pathlib import Path
from statistics import median
import argparse
import json
import os
import subprocess
import tempfile
import time

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--php', default='php')
parser.add_argument('--category11', action='store_true')
parser.add_argument('--clang', default='clang++-18')
parser.add_argument('--archive', type=Path, default=root / 'build/clang/libscpp_runtime.a')
args = parser.parse_args()
env = {**os.environ, 'XDEBUG_MODE': 'off'}
modes = ['current-cpp', 'cpp', 'llvm']
clang = [args.clang, '-stdlib=libc++', '-O2', '-std=c++23', '-I', root / 'runtime/generated/public']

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
    for name in ['entry', 'owners', 'cleanup', 'tasks'] + (['errors'] if args.category11 else []):
        obj = work / (name + '.o')
        run([*clang, '-c', root / ('compiler/05_backend/emit_llvm/native/' + name + '.cpp'), '-o', obj])
        helpers.append(obj)
    cases = {'generator': (['x', 'x'], 0, b'AS11BR22ELCX'), 'await': ([], 10, b'SRMDD')}
    if args.category11:
        cases = {'finally': ([], 0, b'DIRO' + b'A\0B' * 24), 'handler': ([], 0, b'R17DsameF'),
                 'keyed_text': (['x', 'x'], 0, b'ASA\0B:11BRsecond:22ELCXS11LC|')}
    print('case mode publication_ms body_ms emit_ms total_ms php_peak_MiB compile_ms link_ms process_ms')
    for case, (argv, status, output) in cases.items():
        source = root / ('compiler/tests/fixtures/lowered_ir/suspension/' + case + '.phs')
        results = {m: [] for m in modes}
        for i in range(6):
            for mode in modes[i % 3:] + modes[:i % 3]:
                code = work / ('unit.ll' if mode == 'llvm' else 'unit.cpp')
                r = json.loads(run([args.php, 'compiler/tools/lowered_ir.php', mode, source, code]).stdout)
                obj, exe = work / 'unit.o', work / 'app'
                compile_ms = timed([*clang, '-c', code, '-o', obj])
                link_ms = timed([*clang, '-fuse-ld=lld', obj, *(helpers if mode == 'llvm' else []),
                                 args.archive, '-o', exe])
                start = time.perf_counter_ns()
                proc = subprocess.run([exe, *argv], capture_output=True)
                process_ms = (time.perf_counter_ns() - start) / 1e6
                expected = (status, output, b'')
                assert (proc.returncode, proc.stdout, proc.stderr) == expected
                if i:
                    results[mode].append([r[k] / 1e6 for k in ['publication_ns','body_ns','emit_ns','total_ns']]
                                         + [r['process_peak_bytes'] / 2**20, compile_ms, link_ms, process_ms])
        for mode, rows in results.items():
            print(case, mode, *[round(median(col), 3) for col in zip(*rows)], flush=True)
