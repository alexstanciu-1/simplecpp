"""Interleave four executables in randomized blocks. Output milliseconds, CPU 4."""
import json
import os
from pathlib import Path
import random
import subprocess
import sys
import time

original, trial = map(Path, sys.argv[1:])
bins = dict(cpp=original/'cpp/program', fresh=original/'fresh/native/program',
            copy=trial/'copy', move=trial/'move')
os.sched_setaffinity(0, {4})
rng = random.Random(127)
rows = []
for i in range(310):
    names = list(bins)
    rng.shuffle(names)
    row = {}
    for name in names:
        start = time.perf_counter_ns()
        p = subprocess.run([bins[name], 'cycles'], capture_output=True, check=True)
        row[name] = (time.perf_counter_ns()-start)/1e6
        assert p.stdout == b'1290390000 1 1\n' and not p.stderr
    if i >= 10:
        rows.append(row)
print(json.dumps(rows))
