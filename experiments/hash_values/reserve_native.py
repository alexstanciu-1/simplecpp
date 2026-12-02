"""Known-count factorial controls with timing and heap measurement in separate builds."""
import argparse
import json
from pathlib import Path
import statistics
import subprocess as sp
import tempfile

from prototype import change
from replace import replacement_variants
from reservation import MODES, reserve_factory
from run import FLAGS, HERE, ROOT

NATIVE=HERE/'native'
CASES=[(0,0),(513,513),(1024,1024),(1025,1025),(1024,512),(512,1024)]


def run(work,width,count,order_trial,heap_only=False):
    phs=work/'model.phs'
    fields=''.join(f'public int $part{i}; ' for i in range(1,width))
    phs.write_text('struct Row0 { public int $id; '+fields+'}\nfunction make0():hash<Row0,string> '
                   '{ $h hash<Row0,string> = []; return $h; }\nreturn 0;')
    current=sp.check_output(['php',ROOT/'tests/vector_storage/emit.php',ROOT/'compiler',phs],text=True).split('int main(int argc, char** argv)')[0]
    base=dict(replacement_variants(current,1))['index']
    driver=(NATIVE/'bench.cpp').read_text()
    if count!=1024:
        import math
        if math.gcd(count,73)!=1:
            raise ValueError('The traversal stride must visit every key')
        driver=change(change(driver,'n=1024, reps=256',f'n={count}, reps=256'),'&1023','%n')
    heap=driver.split('int main()')[0]+(NATIVE/'heap.inc').read_text()
    samples={}
    memory={}
    modes = ('none','both','index_first') if order_trial else (*MODES,'unordered','unordered_reserved')
    if heap_only:
        modes=('production','none','both','unordered','unordered_reserved')
    for mode in modes:
        scpp = not mode.startswith('unordered')
        body=current if mode=='production' else reserve_factory(base,mode) if scpp else ''
        reservation=('table=Map::reserved_empty(hint);' if scpp and mode not in ('production','none') else
                     'table.reserve(hint);' if mode=='unordered_reserved' else '')
        samples[mode]=[]
        memory[mode]={}
        for instrumented in ((True,) if heap_only else (False,True) if count==1024 else (False,)):
            source=(heap.replace('// RESERVE',reservation) if instrumented else
                    change(driver,'auto t0=clock::now();','auto t0=clock::now();\n        '+reservation.replace('hint','n')))
            if scpp and mode!='production':
                source=change(source,'m.set(k,r);','m.set_stable(k,r);')
            src=work/'driver.cpp'
            src.write_text(body+source)
            exe=work/(mode+('_heap' if instrumented else ''))
            flags=['-DUSE_SCPP','-I',ROOT/'runtime/generated/public'] if scpp else []
            libs=[ROOT/'build/clang/libscpp_runtime.a'] if scpp else []
            sp.run([*FLAGS,*flags,'-DWIDTH='+str(width),src,*([NATIVE/'heap.cpp'] if instrumented else []),
                    *libs,'-fuse-ld=mold','-Wl,--gc-sections','-o',exe],check=True)
            if instrumented:
                for n,h in CASES:
                    memory[mode][f'{n}/{h}']=list(map(int,sp.check_output([exe,str(n),str(h)],text=True).split()))
    if heap_only:
        print(json.dumps(dict(width=width,memory=memory)),flush=True)
        return
    order=list(samples)
    for rep in range(12):
        for mode in order[rep%len(order):]+order[:rep%len(order)]:
            samples[mode].append(list(map(float,sp.check_output([work/mode],text=True).split())))
    print(json.dumps(dict(width=width,count=count,samples=samples,median={k:list(map(statistics.median,zip(*v))) for k,v in samples.items()},memory=memory)),flush=True)


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--counts',nargs='+',type=int,default=[1024])
    parser.add_argument('--order',action='store_true')
    parser.add_argument('--heap-only',action='store_true')
    args=parser.parse_args()
    for n in args.counts:
        for w in [1,8]:
            with tempfile.TemporaryDirectory() as work:
                run(Path(work),w,n,args.order,args.heap_only)
