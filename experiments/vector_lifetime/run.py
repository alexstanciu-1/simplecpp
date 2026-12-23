"""From root: python3 -B experiments/vector_lifetime/run.py <empty work directory>"""
import csv
import os
from pathlib import Path
import random
import statistics
import subprocess as sp
import sys
import time

src = Path(__file__).parent
root = Path(sys.argv[1]).absolute()
root.mkdir(parents=True, exist_ok=True)
cc = ['clang++','-std=c++23','-stdlib=libc++','-O2','-g0','-Icompiler/05_backend/native',
      '-Iruntime/src/sequence','-Iruntime/generated/public']
keys = [(b, size, mode) for b in ('cpp','llvm') for size in ('stored24','explicit24','explicit16') for mode in ('split','thin')]
names = 'append grow scan direct forward staged nested_scan nested_copy text_copy escaped native_borrow native_convert'.split()
rng = random.Random(42)
def run(args):
    return sp.check_output(args, text=True)
def build(key, inspect=False):
    backend,size,mode = key
    out = root / ('%s-%s-%s' % key)
    out.mkdir(exist_ok=True)
    opt = ['-flto=thin'] if mode=='thin' else []
    flags = [*cc,*opt,'-DSTORED='+dict(stored24='1',explicit24='2',explicit16='0')[size]]
    start = time.perf_counter()
    ops = src/'ops.cpp'
    if backend=='llvm':
        ops = out/'ops.ll'
        ops.write_text(run(['clang','-E','-P','-x','c',flags[-1],src/'ops.ll.in']))
    objects = []
    for f in (src/'storage.cpp',src/'bench.cpp',ops):
        obj=out/(f.stem+'.o')
        run([*flags,'-c',f,'-o',obj])
        objects.append(obj)
    compiled=time.perf_counter()
    run([*flags,'-fuse-ld=lld','-Wl,--threads=1','-Wl,--thinlto-jobs=1',*objects,
         'build/clang/libscpp_runtime.a','-o',out/'run'])
    end=time.perf_counter()
    if inspect:
        run(['strip','-o',out/'stripped',out/'run'])
        return [(out/'stripped').stat().st_size, int(run(['size',out/'run']).splitlines()[1].split()[0])]
    return [(compiled-start)*1000,(end-compiled)*1000,(end-start)*1000]
def execute(key,i):
    out=root/('%s-%s-%s' % key)
    a=list(map(float,run(['taskset','-c',os.getenv('CPU','6'),out/'run',str(i+1)]).split()))
    assert len(a)==len(names)
    return a
def rounds(n, action):
    result={k:[] for k in keys}
    for i in range(n):
        rng.shuffle(keys)
        for key in keys:
            result[key].append(action(key,i))
    return result
info = {}
for k in keys:
    info[k] = build(k,True)
    execute(k,0)
    print(k,'warm',flush=True)
builds=rounds(3,lambda k,i:build(k))
with (root/'builds.csv').open('w') as stream:
    writer=csv.writer(stream,lineterminator='\n')
    writer.writerow(['backend','layout','mode','round','compile_ms','link_ms','total_ms'])
    for key in sorted(keys):
        for i,r in enumerate(builds[key]):
            writer.writerow([*key,i,*r])
times=rounds(11,execute)
def med(values):
    return [round(statistics.median(col),4) for col in zip(*values)]
with (root/'results.csv').open('w') as stream, (root/'samples.csv').open('w') as raw:
    writer=csv.writer(stream,lineterminator='\n')
    samples=csv.writer(raw,lineterminator='\n')
    writer.writerow(['backend','layout','mode','compile_ms','link_ms','total_ms','stripped','text',*names])
    samples.writerow(['backend','layout','mode','round',*names])
    for key in sorted(keys):
        writer.writerow([*key,*med(builds[key]),*info[key],*med(times[key])])
        for i,r in enumerate(times[key]):
            samples.writerow([*key,i,*r])
