"""Measure resident O2 compilation of the real Stage 3 source units and function assets."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from hashlib import sha256
import json
import os
from pathlib import Path
from queue import Queue
from statistics import median
import shutil
import subprocess as sp
import sys
import tempfile
from time import perf_counter

parser=argparse.ArgumentParser(description=__doc__)
parser.add_argument('repository',type=Path)
parser.add_argument('work',type=Path)
parser.add_argument('--repeats',type=int,default=3)
parser.add_argument('--observed', action='store_true', help='Trust private cached outputs between source events. Audit on restart/repair.')
parser.add_argument('--packed', action='store_true', help='Partially link function objects by source unit before the final link.')
parser.add_argument('--linker', choices=('system','lld'), default='system')
args=parser.parse_args()
repo=args.repository.resolve()
work=args.work.resolve()
work.mkdir()
tools=work.parent
sys.path.insert(0,str(repo/'samples/llvm-nightly-inventory-800k/tests'))
from checkpoint import materialize
from scenario import expected
from fixture import worker_limit

jobs=worker_limit()
link_flags = []
if args.linker == 'lld':
    lld = shutil.which('ld.lld-18')
    if not lld:
        parser.error('ld.lld-18 is required for --linker lld')
    link_flags = ['--ld-path='+lld, f'-Wl,--threads={jobs}']
archive=repo/'build/clang/libscpp_runtime.a'
facts=repo/'build/clang/native-layout/facts.json'
driver=['php8.5','-d','memory_limit=-1',repo/'compiler/main.php','llvm']
sample=repo/'samples/llvm-nightly-inventory-800k'
rows=[]

def elapsed(start):
    return (perf_counter()-start)*1000

def digest(path):
    return sha256(path.read_bytes()).hexdigest()

def send(p,line):
    p.stdin.write(line+'\n');p.stdin.flush()
    reply=p.stdout.readline()
    if not reply:raise RuntimeError('worker exited: '+line)
    return reply.strip()

def spawn(stack,command,ready):
    p=sp.Popen(command,text=True,stdin=sp.PIPE,stdout=sp.PIPE)
    def close():
        p.stdin.close();p.wait()
    stack.callback(close)
    if ready:assert p.stdout.readline().strip()=='ready'
    return p

def run(rep,gran):
    app=work/f'app-{rep}-{gran}';assert materialize(app,800000)==800169
    out=work/f'build-{rep}-{gran}';out.mkdir()
    gen=out/'published'
    state=out/'assets.json'
    exe=out/'program'
    argslist=[[],['quote','airport_business'],['quote','airport_retreat'],['quote','unknown'],['batch']]
    initial_quote=None
    with ExitStack() as stack:
        pool=stack.enter_context(ThreadPoolExecutor(jobs))
        workers=Queue();splitters=Queue()
        for p in pool.map(lambda _:spawn(stack,[tools/'worker','compile'],True),range(jobs)):workers.put(p)
        if gran=='function':
            for p in pool.map(lambda _:spawn(stack,[tools/'split'],True),range(jobs)):splitters.put(p)
        host=spawn(stack,[*driver,'resident',app,facts,gen],False)
        retained=None
        for edit in ['cold','rate','five','layout','restart','repair']:
            if edit=='rate':
                f=app/'contracts/airport_retreat.phs'
                text=f.read_text();assert text.count('8795;')==1
                f.write_text(text.replace('8795;','8796;'))
            if edit=='five':
                sp.run(['patch','--batch','--fuzz=0','-s','-p1','-i',sample/'tests/five-file-edit.patch'],cwd=app,check=True)
            if edit=='layout':
                f=app/'model.phs';text=f.read_text();assert 'struct NightlyStock {' in text
                f.write_text(text.replace('struct NightlyStock {','struct NightlyStock {\n    public int $maintenanceRooms = 0;'))
            if edit=='repair':
                old=json.loads(state.read_bytes())
                victim=next(iter(old['objects']))
                (out/(victim+'.o')).unlink()
            # Reload persisted inventories at every step. Cache is scoped to a fixed target/toolchain for this experiment.
            start=perf_counter()
            if edit=='restart':
                r=json.loads(sp.check_output([*driver,'project',app,facts,gen]))
            else:r=json.loads(send(host,'build'))
            assert 'error' not in r,r
            publish_ms=elapsed(start)
            checkpoint=json.loads((gen/'llvm-state.json').read_bytes())['state']
            audit=not args.observed or retained is None or edit in ('restart','repair')
            old=(json.loads(state.read_bytes()) if state.exists() else {'sources':{},'units':{},'objects':{}}) if audit else retained
            units=old['units'].copy()
            changed=[k for k,v in checkpoint['ir'].items() if old['sources'].get(k)!=v]
            def partition(unit):
                src=Path(r['modules'][unit])
                if gran=='unit':return unit,{src.stem:str(src)}
                folder=out/('split-'+src.stem);folder.mkdir(exist_ok=True)
                worker=splitters.get()
                assert send(worker,f'{src} {folder}')=='ok'
                splitters.put(worker)
                pairs=[line.split() for line in (folder/'index').read_text().splitlines()]
                return unit,{asset:str(folder/(asset+'.ll')) for asset,_ in pairs}
            for unit,parts in pool.map(partition,changed):units[unit]=parts
            paths={}
            for unit in checkpoint['ir']:
                assert not paths.keys() & units[unit].keys()
                paths.update(units[unit])
            def inspect(item):
                asset,path=item
                h=digest(Path(path));obj=out/(asset+'.o')
                cached=old['objects'].get(asset)
                return asset,h,cached is None or cached[0]!=h or not obj.exists() or cached[1]!=digest(obj)
            pending=[];content={}
            candidates=paths if audit else {a:p for unit in changed for a,p in units[unit].items()}
            for asset,h,dirty in pool.map(inspect,candidates.items()):
                content[asset]=h
                if dirty:pending.append(asset)
            plan_ms=elapsed(start)-publish_ms
            def compile_one(asset):
                worker=workers.get()
                assert send(worker,f'{paths[asset]} {out}/{asset}.o')=='ok'
                workers.put(worker)
                return asset,[content[asset],digest(out/(asset+'.o'))]
            t=perf_counter();objects=old['objects'].copy()
            for asset,ident in pool.map(compile_one,pending):objects[asset]=ident
            compile_ms=elapsed(t)
            pack_ms=0
            link_inputs=[out/(a+'.o') for a in sorted(paths)]
            if args.packed and gran=='function':
                t=perf_counter()
                dirty_set=set(pending)
                def pack(unit):
                    members=units[unit]
                    filename=out/('unit-'+sha256(unit.encode()).hexdigest()+'.o')
                    if dirty_set.intersection(members) or members.keys()!=old['units'].get(unit,{}).keys() or not filename.exists():
                        sp.run(['ld','-r','-o',filename,*[out/(a+'.o') for a in sorted(members)]],check=True)
                    return filename
                link_inputs=list(pool.map(pack,sorted(units)))
                pack_ms=elapsed(t)
            link_ms=0
            if pending or paths.keys()!=old['objects'].keys():
                t=perf_counter();rsp=out/'objects.rsp'
                rsp.write_text('\n'.join(str(f) for f in link_inputs)+'\n')
                sp.run(['clang++',*link_flags,'-stdlib=libc++','@'+str(rsp),archive,'-o',exe],check=True)
                link_ms=elapsed(t)
            retained=dict(sources=checkpoint['ir'],units=units,objects={a:objects[a] for a in paths})
            if pending or changed:
                temporary=state.with_suffix('.tmp')
                temporary.write_text(json.dumps(retained))
                temporary.replace(state)
            total_ms=elapsed(start)
            result=[sp.check_output([exe,*argv]) for argv in argslist]
            assert result[3]==b'not offered 0\n'
            if edit=='cold':
                assert result[0]==expected
                initial_quote=int(result[2].split()[-1])
            if edit=='rate':
                assert result[0]==expected and int(result[2].split()[-1])==initial_quote+6
            if edit in ['five','layout','restart','repair']:
                assert b'late retained 1575 refunded 17430' in result[0]
                assert b'free Friday 3' in result[4]
            assert (edit!='restart' or not pending) and (edit!='repair' or len(pending)==1)
            t=perf_counter();batch=[]
            for _ in range(5):
                t=perf_counter()
                assert sp.check_output([exe,'batch'])==result[4]
                batch.append(elapsed(t))
            row=dict(rep=rep,granularity=gran,edit=edit,source_units=len(units),assets=len(paths),changed_units=len(changed),dirty=len(pending),
                     pack=pack_ms,verified_assets=len(candidates),publish=publish_ms,plan=plan_ms,compile=compile_ms,link=link_ms,total=total_ms,batch=median(batch),
                     output=[sha256(x).hexdigest() for x in result])
            rows.append(row)
            print(rep,gran,edit,len(pending),round(total_ms),flush=True)
            (work/'results.json').write_text(json.dumps(rows,indent=2))
for rep in range(args.repeats):
    for gran in (['function'] if args.packed else (['unit','function'] if rep%2==0 else ['function','unit'])):run(rep,gran)
for label in {r['edit'] for r in rows}:
    assert len({tuple(r['output']) for r in rows if r['edit']==label})==1
