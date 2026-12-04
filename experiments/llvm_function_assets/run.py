"""Run only on dev002. Use a new work directory for each benchmark invocation."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from hashlib import sha256
import json
import os
from pathlib import Path
from queue import Queue
from statistics import median
import subprocess as sp
from threading import Lock
from time import perf_counter

from fixture import modules, oracle

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('work',type=Path)
parser.add_argument('--repeats',type=int,default=5)
args=parser.parse_args()
root=args.work.resolve()
root.mkdir()
cpus=len(os.sched_getaffinity(0))
quota=Path('/sys/fs/cgroup/cpu.max')
if quota.exists():
    limit,period=quota.read_text().split()
    if limit!='max':cpus=min(cpus,int(limit)//int(period))
jobs=max(1,2*cpus//3)
print(f'{cpus} CPUs, {jobs} native workers',flush=True)
rows=[];startup=[];checks=[]
labels=['cold','one_body','five_bodies','append_field','swap_fields','signature','noop']

def checked(argv):
    return sp.check_output(argv,text=True).strip()

def ms(start):
    return (perf_counter()-start)*1000

def host(stack,command):
    p=sp.Popen([root.parent/'worker',command],stdin=sp.PIPE,stdout=sp.PIPE,text=True)
    def stop():
        p.stdin.close();p.wait()
    stack.callback(stop)
    if p.stdout.readline().strip()!='ready':raise RuntimeError('worker failed to start')
    return p

def send(p,line):
    p.stdin.write(line+'\n');p.stdin.flush()
    return p.stdout.readline().strip()

(root/'main.c').write_text('#include <stdio.h>\n#include <stdlib.h>\nextern unsigned long invoice_batch(unsigned long);\nint main(int argc,char**argv){printf("%lu\\n",invoice_batch(strtoul(argv[1],0,10)));}\n')
checked(['clang-18','-O2','-fPIC','-c',root/'main.c','-o',root/'main.o'])
answers=[str(oracle(r,64)) for r in range(6)]
runtime_answers=[str(oracle(r,512)) for r in range(6)]
for rep in range(args.repeats):
    combinations=[('unit','clang'),('function','clang'),('unit','resident'),('function','resident')]
    shift=rep%len(combinations)
    for gran,backend in combinations[shift:]+combinations[:shift]:
        work=root/f'{rep}-{gran}-{backend}'
        work.mkdir()
        with ExitStack() as stack:
            pool=stack.enter_context(ThreadPoolExecutor(jobs))
            idle=Queue()
            if backend=='resident':
                start=perf_counter()
                for proc in pool.map(lambda _:host(stack,'compile'),range(jobs)):idle.put(proc)
                startup.append(dict(rep=rep,granularity=gran,compiler_pool=ms(start)))
            start=perf_counter();jit=host(stack,'execute');jit_boot=ms(start)
            prev={}
            for revision,label in enumerate(labels):
                idx=min(revision,5)
                start=perf_counter();generated=dict(modules(idx,gran));dirty=[]
                for name,ir in generated.items():
                    if prev.get(name)!=ir:
                        (work/(name+'.ll')).write_text(ir);dirty.append(name)
                emit_ms=ms(start)
                objects=[str(work/(name+'.o')) for name in generated]
                active=peak=0;lock=Lock()
                def compile_one(name):
                    global active,peak
                    src=work/(name+'.ll');out=src.with_suffix('.o')
                    with lock:active+=1;peak=max(peak,active)
                    if backend=='clang':
                        checked(['clang-18','-w','-target','x86_64-pc-linux-gnu','-march=x86-64','-fPIC','-O2','-c',src,'-o',out])
                    else:
                        p=idle.get()
                        assert send(p,f'{src} {out}')=='ok'
                        idle.put(p)
                    with lock:active-=1
                t=perf_counter();list(pool.map(compile_one,dirty));compile_ms=ms(t)
                t=perf_counter()
                if dirty:checked(['clang-18',root/'main.o',*objects,'-o',work/'app'])
                link_ms=ms(t)
                t=perf_counter();assert checked([work/'app','64'])==answers[idx];launch_ms=ms(t)
                t=perf_counter()
                response=send(jit,'load 64 '+' '.join(objects) if dirty else 'run 64')
                jit_ms=ms(t);assert response==answers[idx]
                runs=[];aot_runs=[]
                for trial in range(3):
                    t=perf_counter();assert send(jit,'run 512')==runtime_answers[idx];runs.append(ms(t))
                    t=perf_counter();assert checked([work/'app','512'])==runtime_answers[idx];aot_runs.append(ms(t))
                rows.append(dict(rep=rep,granularity=gran,backend=backend,edit=label,dirty=dirty,
                                 modules=len(objects),workers=peak,emit=emit_ms,compile=compile_ms,link=link_ms,
                                 launch=launch_ms,jit_load_run=jit_ms,jit_boot=jit_boot,
                                 jit_batch=median(runs),exe_batch=median(aot_runs)))
                prev=generated
            if backend=='resident':
                p=idle.get();bad=work/'broken.ll';bad.write_text('define i64 @incomplete(')
                assert send(p,f'{bad} {work}/bad.o')=='invalid';idle.put(p)
                assert send(jit,'load 64 '+next(o for o in objects if 'checkout' not in o and 'invoice_batch' not in o))=='invalid'
                assert send(jit,'run 64')==answers[5]
                checks.append('invalid IR and incomplete generation preserved running result')
        print(rep,gran,backend,'verified',flush=True)
(root/'results.json').write_text(json.dumps(dict(cpus=cpus,jobs=jobs,rows=rows,startup=startup,checks=checks),indent=2))
