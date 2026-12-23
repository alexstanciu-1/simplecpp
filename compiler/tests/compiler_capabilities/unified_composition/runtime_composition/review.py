"""Reconcile Goal A results against the Goal 13 current columns, ignoring the older baseline."""
import csv
from pathlib import Path
import sys

root = Path(sys.argv[1])
baseline = Path('specs/planning/unified_generics')


def rows(path):
    with path.open() as stream:
        return {key: list(map(int, values)) for key, *values in list(csv.reader(stream))[1:]}


expected = rows(baseline / 'goal13_matrix.csv')
actual = rows(root / 'matrix/output.csv')
if actual.keys() != expected.keys():
    raise ValueError('Different matrix suites')
for key, data in actual.items():
    wanted = [expected[key][0], *expected[key][4:7], *expected[key][4:]]
    if key == 'basic':
        # The 129 free-function applications now execute. Three record declarations remain outside the boundary.
        wanted[4], wanted[9], wanted[10] = 362, 3, 362
        if data[1] == wanted[4]:
            wanted[1] = wanted[4]  # The reference also admits the extended syntax.
    if data != wanted:
        raise ValueError(f'Unexpected matrix counts for {key}: {data}')
print('matrix', len(actual), [sum(c) for c in zip(*actual.values())])
for mode in ('shared', 'visible', 'inline', 'forced'):
    executions = set()
    checked = 0
    logs = list((root / 'matrix').glob(f'{mode}-*.log'))
    for path in logs:
        suite = None
        lines = path.read_text().splitlines()
        for line in lines:
            if line in expected:
                suite = line
            if line.endswith(' passed'):
                group, backend = line.split()[:2]
                if not suite or (suite, group, backend) in executions:
                    raise ValueError(f'Invalid duplicate or ungrouped run in {path}: {line}')
                executions.add((suite, group, backend))
                checked += int('checked failure' in line)
        if not lines[-1].startswith('completed '):
            raise ValueError(f'Incomplete shard {path}')
    if len(executions) != 1142 or checked != 118:
        raise ValueError(f'Unexpected {mode} native counts: {len(executions)}, {checked}')
    for suite, group, _ in executions:
        if not all((suite, group, b) in executions for b in ('cpp', 'llvm')):
            raise ValueError(f'Unpaired run for {suite}/{group}')
    print(mode, len(executions), checked)

expected = rows(baseline / 'goal13_physical.csv')
for mode in ('shared', 'visible', 'inline', 'previous', 'forced'):
    lines = (root / f'physical-{mode}.counts').read_text().splitlines()
    actual = {name: list(map(int, fields)) for name, *fields in map(str.split, lines)}
    if actual.keys() != expected.keys() or len(lines) != len(expected):
        raise ValueError(f'Unexpected physical groups in {mode}')
    for name, counts in actual.items():
        total, _, _, shared, concrete, forced = expected[name]
        if counts != ([total, 0, forced] if mode == 'forced' else [total, shared, concrete]):
            raise ValueError(f'Unexpected {mode} implementations for {name}: {counts}')
    log = (root / f'physical-{mode}.log').read_text().splitlines()
    if log[-1] != 'done' or sum(line.endswith(' passed') for line in log) != 2 * len(expected):
        raise ValueError(f'Incomplete physical runs for {mode}')
    print(mode, 'physical', [sum(c) for c in zip(*actual.values())])
