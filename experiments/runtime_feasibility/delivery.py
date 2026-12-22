"""Measure DELIVERY=1 authored arms in isolation, e.g. taskset -c 6 python3 delivery.py OUT cpp ll.

Kinds 2, 4 and 8 time one complete operation. Add 10 to replace the final
checksum with field count or 20 to traverse the same constructed result eight
times. Subtract the ordinary time from the repeated time per round to isolate
seven additional traversals, including their loop overhead. Construction
includes count, destruction and return. Only the count executable wraps SDK
calls. Counters measure crossing those ABI entries, including inline values.
"""
import csv
from pathlib import Path
import statistics
import subprocess
import sys

out = Path(sys.argv[1])
arms = sys.argv[2:] or ['cpp', 'll']
counters = ['allocations', 'bytes', 'copies', 'assignments', 'moves', 'replacements']
scores = {}
samples = {}
counts = {}


def read_counts(arm):
    rows = {}
    with (out/arm/'count.csv').open() as stream:
        for record in csv.reader(stream):
            kind, length, score, *values = map(int, record)
            assert len(values) == len(counters), record
            key = kind, length
            assert key not in rows
            rows[key] = (score, values)
            # Byte and range split implement the same corpus operation.
            base = (kind - 6 if kind % 10 == 8 else kind, length)
            assert scores.setdefault(base, score) == score, (arm, record)
    assert rows and {kind % 10 for kind, _ in rows} == {2, 4, 8}
    for (kind, length), (score, values) in rows.items():
        if kind >= 10:
            continue
        _, construction = rows[kind+10, length]
        repeated_score, repeated = rows[kind+20, length]
        assert repeated_score == 8*score
        traversal = [x-y for x, y in zip(values, construction)]
        assert all(x >= 0 for x in traversal)
        assert repeated == [x+7*y for x, y in zip(values, traversal)], (arm, kind, length)
        for stage, data in [('build', construction), ('full', values), ('traversal', traversal)]:
            counts[kind, length, arm, stage] = data
    return rows


expected = {arm: read_counts(arm) for arm in arms}
assert all(rows.keys() == expected[arms[0]].keys() for rows in expected.values())
with (out/'delivery_samples.csv').open('w') as stream:
    writer = csv.writer(stream)
    writer.writerow(['round', 'arm', 'kind', 'length', 'checksum', 'ns'])
    for step in range(13):
        i = step % len(arms)
        for arm in arms[i:] + arms[:i]:
            times = {}
            rows = subprocess.check_output([out/arm/'time'], text=True).splitlines()
            for row in csv.reader(rows):
                kind, length, score = map(int, row[:3])
                assert expected[arm][kind, length][0] == score, (arm, row)
                times[kind, length] = float(row[3])
                if step:
                    writer.writerow([step, arm, *row])
            assert times.keys() == expected[arm].keys()
            if step:
                for (kind, length), elapsed in times.items():
                    if kind >= 10:
                        continue
                    stages = dict(build=times[kind+10, length], full=elapsed,
                                  traversal=(times[kind+20, length]-elapsed)/7)
                    for stage, ns in stages.items():
                        samples.setdefault((kind, length, arm, stage), []).append(ns)

with (out/'delivery.csv').open('w') as stream:
    writer = csv.writer(stream)
    writer.writerow(['kind', 'length', 'arm', 'stage', 'median_ns', 'min_ns', 'max_ns', *counters])
    for key, times in sorted(samples.items()):
        writer.writerow([*key, *(round(f(times), 3) for f in (statistics.median, min, max)), *counts[key]])
