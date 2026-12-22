"""Run pinned on dev002. Arguments are the C8D checkout, new checkout and scratch directory."""
from pathlib import Path
from statistics import median
import csv
import subprocess
import sys
import time

old, current, out = (Path(arg).resolve() for arg in sys.argv[1:])
out.mkdir(exist_ok=True)
driver = Path(__file__).with_name('inline_bench.cpp')
arms = [('previous',old,'clang'),('cpp',current,'clang'),('llvm',current,'provider-llvm')]
for arm, root, build in arms:
    archive = root/'build'/build/'libscpp_runtime.a'
    exe = out/arm
    cmd = ['clang++','-std=c++23','-stdlib=libc++','-O2','-DPRODUCTION','-I',root/'runtime/generated/public',driver,archive]
    times = []
    for i in range(4):
        start = time.perf_counter()
        subprocess.run([*cmd,'-o',exe],check=True)
        times.append((time.perf_counter()-start)*1000)
    print(arm, 'archive',archive.stat().st_size,'exe',exe.stat().st_size,
          'client_ms',round(median(times[1:]),2),file=sys.stderr)
    subprocess.run([*cmd,'-DCOUNT','-o',out/(arm+'-count')],check=True)
data = {}
for i in range(-1,10):
    k = i % len(arms)
    for name,_,_ in arms[k:]+arms[:k]:
        binary = out/(name+('-count' if i < 0 else ''))
        for op,n,value in csv.reader(subprocess.check_output([binary],text=True).splitlines()):
            if i == 0:
                continue
            if i < 0 and name != 'previous' and op in ('construct','copy','join','fresh'):
                assert float(value) == int(int(n) > 22), (name,op,n,value)
            data.setdefault((op,n),{}).setdefault(name+('_alloc' if i<0 else '_ns'),[]).append(float(value))
columns = [arm+suffix for suffix in ('_ns','_alloc') for arm,_,_ in arms]
out_csv = csv.writer(sys.stdout,lineterminator='\n')
out_csv.writerow(['operation','bytes',*columns])
for key,results in data.items():
    out_csv.writerow([*key,*(median(results[c]) for c in columns)])
