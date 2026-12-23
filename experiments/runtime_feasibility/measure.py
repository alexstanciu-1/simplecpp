"""Run under taskset after all builds are finished. First round warms the binaries."""
import csv
from pathlib import Path
import statistics
import subprocess
import sys

out = Path(sys.argv[1])
arms = sys.argv[2:] or ['production','manual','cpp','ll','cpp-visible','ll-visible']
values = {}
scores = {}
alloc = {}
with (out/'samples.csv').open('w') as stream:
    writer = csv.writer(stream)
    writer.writerow(['round','arm','kind','length','checksum','ns'])
    for step in range(13):
        i = step % len(arms)
        for arm in arms[i:] + arms[:i]:
            rows = subprocess.check_output([out/arm/'time'], text=True).splitlines()
            counts = (out/arm/'count.csv').read_text().splitlines()
            for row, count in zip(csv.reader(rows), csv.reader(counts), strict=True):
                kind, length, score, elapsed = row
                assert row[:3] == count[:3]
                base = {'8':'2','9':'1'}.get(kind,kind)
                assert scores.setdefault((base,length),score)==score, (arm,row)
                key = (kind,length,arm)
                alloc[key] = count[3:]
                if step:
                    writer.writerow([step,arm,*row])
                    values.setdefault(key,[]).append(float(elapsed))
with (out/'results.csv').open('w') as stream:
    writer = csv.writer(stream)
    writer.writerow(['kind','length','arm','median_ns','min_ns','max_ns','allocations','bytes'])
    for key, times in values.items():
        writer.writerow([*key,round(statistics.median(times),3),min(times),max(times),*alloc[key]])
