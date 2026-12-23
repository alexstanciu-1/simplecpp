"""Interleave binaries from build.sh. Output median ns, full-call allocations and executable bytes."""
from pathlib import Path
from statistics import median
import subprocess
import sys

roots = list(map(Path, sys.argv[1:]))
cases = [roots[-1]/'native']
for arm in ('cpp-cpp', 'cpp-llvm', 'llvm-cpp', 'llvm-llvm'):
    cases.extend(root/arm for root in roots)
samples = {case: [] for case in cases}
def run(case, mode):
    return list(map(float, subprocess.check_output([f'{case}-{mode}']).split()))

for i in range(10):
    shift = i * 7 % len(cases)
    for case in cases[shift:] + cases[:shift]:
        samples[case].append(run(case, 'plain'))
print('spare growth right left pair')
for case, rows in samples.items():
    counts = run(case, 'count')
    print(case, *(round(median(row), 2) for row in zip(*rows[1:])), counts, Path(f'{case}-plain').stat().st_size)
    if case.parent == roots[-1] and case.name != 'native':
        assert counts == [0, 0, 0, 0, 0]
