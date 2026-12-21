"""Interleave already-built tests/bench.py executables from separate stage directories."""
from pathlib import Path
import statistics, subprocess, sys

roots = list(map(Path,sys.argv[1:]))
cases = [roots[-1]/'loop-native']
for mode in ('cpp-cpp','cpp-llvm','llvm-cpp','llvm-llvm'):
    cases.extend(root/('loop-'+mode) for root in roots)
samples = {case: [] for case in cases}
for i in range(10):
    shift = i * 7 % len(cases)
    for exe in cases[shift:] + cases[:shift]:
        samples[exe].append(float(subprocess.check_output([exe])))
for exe, row in samples.items():
    ns = statistics.quantiles(row[1:], n=4)
    count = float(subprocess.check_output([str(exe)+'-count']))
    print(exe, *(round(x,2) for x in ns), count, exe.stat().st_size)
