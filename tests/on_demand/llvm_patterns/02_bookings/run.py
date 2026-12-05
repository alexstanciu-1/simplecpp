"""Run on configured dev002 from checkout root, passing a fresh output directory."""
from pathlib import Path
import gzip
import hashlib
import json
import os
import random
import re
import shutil
import statistics
import subprocess as sp
import sys
import time

from fixture import fixture, expected
root = Path.cwd()
build = root/"build/clang"
archive = build/"libscpp_runtime.a"
clang = shutil.which("clang++-18")
sys.path.insert(0,str(root/"compiler/tests"))
from app_namespace_native import invoke, service, write_build
from extends_native import source_edit

out=Path(sys.argv[1]).resolve()
evidence=out/"evidence"
evidence.mkdir(parents=True)
programs={}
observations=[]

def symbols(obj):
    return [line.split()[-1] for line in sp.check_output(["nm","--defined-only",obj],text=True).splitlines() if " T " in line]

def instrument(folder,key,ir,native,cpp):
    objs=list(native.glob("*.o"))
    target=next(s for o in objs for s in symbols(o) if "bookings" in s or "626f6f6b696e6773" in s)
    for tag,flags in [("time",[]),("count",["-DCOUNT"])]:
        obj=folder/"meter.o"
        sp.run([clang,"-x","c","-O2",*flags,f'-DBOOKINGS="{target}"',"-c",Path(__file__).with_name("meter.c"),"-o",obj],check=True)
        sp.run([clang,"-stdlib=libc++","-Wl,--wrap=main",obj,*objs,archive,"-o",folder/tag],check=True)
    programs[key]=folder
    dest=evidence/key
    dest.mkdir()
    files=(ir/"units").glob("*.cpp") if cpp else ir.glob("*.ll")
    for path in files:
        base=[clang,"-O2","-S","-emit-llvm","-Wno-override-module"]
        if cpp:
            base+=["-stdlib=libc++","-std=c++23","-I"+str(root/"runtime/generated/public")]
        after=sp.check_output([*base,path,"-o","-"])
        before=sp.check_output([*base,"-Xclang","-disable-llvm-passes",path,"-o","-"]) if cpp else path.read_bytes()
        unit="booking" if re.search(r"^define [^\n]*@"+re.escape(target)+r"\(",before.decode(),re.M) else (
            "rules" if re.search(r"^define [^\n]*(reserve_|72657365727665)",before.decode(),re.M) else "main")
        for tag,data in [("before",before),("after",after)]:
            f=dest/f"{unit}.{tag}.ll.gz"
            assert not f.exists(), (key,path,unit)
            f.write_bytes(gzip.compress(data,mtime=0))
    assert (dest/"booking.after.ll.gz").exists(), (key,target)
    if key.endswith("fresh"):
        (dest/"plans.json").write_text(json.dumps([json.loads(l) for l in (folder/"log").read_text().splitlines() if l.startswith("{")]))

def test(records,unity,mode):
    key="-".join([records if isinstance(records,str) else "record" if records else "scalar","unity" if unity else "split",mode])
    folder=out/key
    app,ir,native=[folder/d for d in ("app","ir","native")]
    for d in (app,ir,native):d.mkdir(parents=True)
    (app/"module.json").write_text('{"entry":"main.phs"}')
    sources=fixture(records,unity)
    for name,source in sources.items():(app/(name+".phs")).write_text(source)
    cpp=mode in ("clang","middleware")
    os.environ["SCPP_CPP_BACKEND"]="cpp_via_middleware" if mode=="middleware" else "cpp"
    original=sources.get("rules","")
    body=original.replace("100+$n","101+$n")
    layout=original.replace("struct Quote {","struct Quote { public int $revision=17;")
    actions=[("cold",original)]
    if not unity:
        actions += [("body",body),("revert",original)]
        if records:actions += [("layout",layout),("restore",original)]
        actions += [("restart-body",body),("restore",original)]
        if records:actions += [("restart-layout",layout),("restore",original)]
        actions += [("noop",original),("restart-noop",original)]
    cmd=[sys.executable,root/"compiler/tools/llvm/native_build.py",ir,native,archive,
         "--project",app,"--facts",build/"native-layout/facts.json","--php",shutil.which("php"),"--clang",clang,
         "--resident","--worker",build/"scpp_llvm_worker","--compile-flag=-O2","--jobs","8"]
    env=dict(os.environ,SCPP_LLVM_BACKEND=mode,SCPP_LLVM_DUMP_PLAN="1",SCPP_LLVM_SCALARS="both",
             SCPP_LLVM_CLEANUP="off",SCPP_LLVM_QUANTITY_PLAN="baseline")
    proc=None
    mapping={}
    exe=native/"program"
    log=(folder/"log").open("w")
    try:
        for edit,source in actions:
            if edit.startswith("restart"):
                proc.stdin.close()
                assert proc.wait()==0
                proc=None
            if not unity and source!=(app/"rules.phs").read_text():
                source_edit(app/"rules.phs",source)
            before={o:o.stat().st_mtime_ns for o in native.glob("*.o")}
            old=exe.stat().st_mtime_ns if exe.exists() else None
            start=time.perf_counter()
            if proc is None:
                proc=service(app,ir) if cpp else sp.Popen(cmd,stdin=sp.PIPE,stdout=sp.PIPE,stderr=log,text=True,env=env)
            if cpp:
                r=invoke(proc)
                assert "error" not in r,r
                units=json.loads((ir/"manifest.json").read_text())["translation_units"]
                command=write_build(native,[ir/u for u in units])
                command[2]="8"
                sp.run(command,cwd=native,check=True,stdout=sp.DEVNULL)
            else:
                proc.stdin.write("build\n")
                proc.stdin.flush()
                r=json.loads(proc.stdout.readline())
                assert "error" not in r,r
            elapsed=(time.perf_counter()-start)*1000
            if cpp:
                if not mapping:
                    for u in units:
                        obj=native/("unit-"+hashlib.sha256(str(ir/u).encode()).hexdigest()+".o")
                        syms=" ".join(symbols(obj))
                        mapping[obj]="entry" if u=="entry.cpp" else "main" if unity else "booking" if "bookings" in syms else "rules" if "reserve" in syms else "main"
                names=sorted(v for o,v in mapping.items() if before.get(o)!=o.stat().st_mtime_ns)
                linked=exe.stat().st_mtime_ns!=old
            else:
                names=sorted(Path(k).stem for k in r["objects"])
                linked=r["linked"]
                assert r["compiled_objects"]>=len(names)
            if edit.endswith("noop"):assert not names and not linked,(key,edit,names)
            if edit.endswith("body"):assert names==["rules"] and linked,(key,edit,names)
            if edit.endswith("layout") and mode=="fresh":assert names==["booking","rules"] and linked
            res=sp.run([exe],capture_output=True)
            assert (res.returncode,res.stdout,res.stderr)==(9 if edit.endswith("body") else 8,b"",b""),(key,edit,res)
            observations.append(dict(case=key,edit=edit,objects=names,count=len(names) if cpp else r["compiled_objects"],link=linked,ms=elapsed))
            if edit=="cold":
                instrument(folder,key,ir,native,cpp)
                if not cpp:snapshot=sorted(p.read_bytes() for p in ir.glob("*.ll"))
            if not cpp and edit in ("restore","revert"):
                assert snapshot==sorted(p.read_bytes() for p in ir.glob("*.ll"))
    finally:
        if proc:
            proc.stdin.close()
            proc.wait()
        log.close()
    print(key,flush=True)
    (evidence/"build.json").write_text(json.dumps(observations,indent=2))

for records in (("reuse","cycle") if "--owned" in sys.argv else (False,True)):
    for unity in (False,True):
        for mode in (("fresh","middleware","clang") if "--middleware" in sys.argv else ("fresh","llvm_try1","clang")):
            test(records,unity,mode)

cpu=sorted(os.sched_getaffinity(0))[len(os.sched_getaffinity(0))//2]
os.sched_setaffinity(0,{cpu})
seeds=[17,0,499,500,996,123,912]
oracle={s:expected(s) for s in seeds}
def measure(key,tag,n,seed):
    return list(map(int,sp.check_output([programs[key]/tag,str(seed),str(n),str(oracle[seed])]).split()))
times={k:[] for k in programs}
alloc={k:measure(k,"count",1,17)[1:] for k in programs}
batch={k:max(1,min(1000,int(12000000/measure(k,"time",1,17)[0]))) for k in programs}
rng=random.Random(314)
for i in range(35):
    for k in rng.sample(list(programs),len(programs)):
        elapsed,_,_=measure(k,"time",batch[k],seeds[i%len(seeds)])
        times[k].append(elapsed/batch[k]/1e6)
(evidence/"execution.json").write_text(json.dumps(dict(cpu=cpu,batch=batch,oracle=oracle,alloc=alloc,ms=times),indent=2))
for k,t in times.items():print(k,round(statistics.median(t),4),alloc[k])
