"""Interleave B4/B5 binaries on one CPU to limit clock/load drift between builds."""
import csv
from pathlib import Path
import random
import statistics
import subprocess
import sys

before, after = map(Path, sys.argv[1:3])
arms = ['cpp', 'llvm', 'hand', 'published']
keys = [(root, arm) for root in (before, after) for arm in arms]
samples = {key: [] for key in keys}
randomizer = random.Random(5)
for round_index in range(22):
    randomizer.shuffle(keys)
    for root, arm in keys:
        output = subprocess.check_output(['taskset', '-c', '6', root/arm/'run'], text=True)
        values = list(map(float, output.split()))
        assert len(values) == 72
        if round_index:
            samples[root, arm].append(values)
writer = csv.writer(sys.stdout, lineterminator='\n')
writer.writerow(['arm','length','workload','b4_ns','b5_ns'])
for arm in arms:
    medians = [list(map(statistics.median, zip(*samples[root, arm]))) for root in (before, after)]
    for i, n in enumerate([0,1,15,16,21,22,23,64,4095,4096,4097,16384]):
        for j, mode in enumerate(['push','reserved','append','copy','copy_self','scan']):
            if mode != 'reserved' or arm != 'published':
                writer.writerow([arm,n,mode,*[row[6*i+j] for row in medians]])
