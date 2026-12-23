"""Run pinned on dev002 with two previously validated tests/run.sh output directories."""
import csv
from pathlib import Path
from statistics import median
import subprocess
import sys

before, after = map(Path, sys.argv[1:])
driver = Path(__file__).with_suffix('.cpp')
arms = {}
rows = {}
for backend in ('cpp', 'llvm'):
    for name, root in [('before', before), ('after', after)]:
        pkg = root/backend
        generation = pkg/(pkg/'current').read_text().strip()
        arm = name+'_'+backend
        binary = after/arm
        arms[arm] = binary
        archive = generation/'provider.a'
        for flags, suffix in [([], ''), (['-DCOUNT'], '-count')]:
            subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O2', *flags,
                            '-I', generation, driver, archive, '-o', str(binary)+suffix], check=True)
        print(arm, 'archive', archive.stat().st_size, 'binary', binary.stat().st_size, file=sys.stderr)
for i in range(-1, 10):
    names = list(arms)
    k = i % len(names)
    for name in names[k:]+names[:k]:
        output = subprocess.check_output([str(arms[name])+('-count' if i < 0 else '')], text=True)
        for op, n, value in csv.reader(output.splitlines()):
            if i == 0:
                continue
            if i < 0 and name.startswith('after'):
                size = int(n)
                expected = int(size > 22) + int(op in ('append','self') and
                                               (size+1 if op == 'append' else size*2) > 22)
                assert float(value) == (0 if op in ('scan','view','drop') else expected), (name, op, n, value)
            rows.setdefault((op, n), {}).setdefault(name+('_alloc' if i < 0 else '_ns'), []).append(float(value))
out = csv.writer(sys.stdout, lineterminator='\n')
columns = [arm+suffix for suffix in ('_ns','_alloc') for arm in arms]
out.writerow(['operation','bytes',*columns])
for key, data in rows.items():
    out.writerow([*key, *(median(data[column]) for column in columns)])
