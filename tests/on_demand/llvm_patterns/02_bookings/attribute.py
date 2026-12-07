"""dev002 only. Pass output of run.py --owned and a new scratch directory."""
import gzip, json, os, random, re, shutil, subprocess as sp, sys
from pathlib import Path
from fixture import expected
root=Path.cwd()
sys.path.insert(0,str(root/"compiler/tools/llvm"))
from resident import NativeSession
src,out=map(Path,sys.argv[1:3])
out.mkdir()
archive=root/"build/clang/libscpp_runtime.a"
clang=shutil.which("clang++-18")
worker=NativeSession(1,root/"build/clang/scpp_llvm_worker")
mode=worker.qualify(clang)
assert mode
def run(*cmd):
    sp.run(list(map(str,cmd)),check=True,stdout=sp.DEVNULL)

# Import the actual runtime implementation. Only the compact controls specialize
# for this always-complete invoice with no user destructor or owned members.
code=(root/"runtime/src/output/llvm_fresh.cpp").read_text().split("Cell* fresh_integer")[0]+"}\n"
code=code.replace("../../../tools",str(root/"tools")).replace("#include <iostream>","").replace("#include <scpp/arithmetic.hpp>","#include <stdint.h>")
helpers={}
for size in ("normal","compact","padded"):
    s=code
    if size!="normal":
        s=s.replace("Destroy destroy;","").replace("bool complete;","").replace(", destroy(d), complete(ready)","")
        s=s.replace("if (c->destroy) c->destroy(c + 1, c->complete);","").replace("c->complete = true;","")
        if size=="padded":s=s.replace("sizeof(Cell) + bytes","sizeof(Cell) + bytes + 16")
    (out/"h.cpp").write_text(s+f"static_assert(sizeof(Cell)=={32 if size=='normal' else 16});")
    run(clang,"-stdlib=libc++","-std=c++23","-O2","-S","-emit-llvm",out/"h.cpp","-o",out/"h.ll")
    helpers[size]=(out/"h.ll").read_text()
flags=dict(check="require",retain="retain",drop="drop",payload="payload",alloc="alloc")
variants=["base","provider","caller",*flags,"counts","access_counts","creation","all","padded","compact","once","check_once","all_once","compact_once"]
bins={}
for life in ("reuse","cycle"):
    for name in ("clang","original"):
        bins[life+"-"+name]=src/(life+"-split-"+("clang" if name=="clang" else "fresh"))
    ir=src/"evidence"/(life+"-split-fresh")
    for name in variants:
        folder=out/(life+"-"+name)
        folder.mkdir()
        bins[folder.name]=folder
        variant=name.removesuffix("_once")
        size=variant if variant in ("compact","padded") else "normal"
        for unit in ("booking","rules","main"):
            active=set()
            if variant in flags:active.add(flags[variant])
            if name in ("counts","access_counts"):active.update(["retain","drop"])
            if name=="access_counts" or (name,unit) in (("provider","rules"),("caller","booking")):active.add("require")
            if name=="creation":active.update(["alloc","payload"])
            if variant in ("all","padded","compact"):active=set(flags.values())
            ll=gzip.decompress((ir/(unit+".before.ll.gz")).read_bytes()).decode()
            assert all("i64 8, ptr null, i64 1" in line for line in ll.splitlines() if "call ptr @fresh_alloc" in line)
            if name.endswith("once") and unit=="rules":
                # Private by-value argument slot and heap field are disjoint.
                old="  %v8 = load ptr, ptr %v0, align 8\n  %v9 = call ptr @fresh_require(ptr %v8)"
                assert ll.count(old)==1
                ll=ll.replace(old,"  %v9 = getelementptr i8, ptr %v6, i64 0")
            # Rename only selected imports. All other calls still target the original archive.
            for op in active:ll=ll.replace("@fresh_"+op+"(","@visible_"+op+"(")
            (folder/"input.ll").write_text(ll)
            h=helpers[size].replace("@fresh_","@visible_")
            h=h.replace(" local_unnamed_addr ", " ")
            h=re.sub(r"^define dso_local (.*@visible_.*?\)) ",r"define linkonce_odr \1 alwaysinline ",h,flags=re.M)
            (folder/"helpers.ll").write_text(h)
            target=folder/(unit+".ll")
            run("llvm-link-18","-S","--only-needed",folder/"input.ll",folder/"helpers.ll","-o",target)
            worker.compile(target,folder/(unit+".o"),"-O2",mode)
            run(clang,"-O2","-S","-emit-llvm","-Wno-override-module",target,"-o",folder/(unit+".opt"))
            after=(folder/(unit+".opt")).read_text()
            assert not re.search(r"(call|invoke).*@visible_",after)
        for tag in ("time","count"):
            run(clang,"-x","c","-O2",*(["-DCOUNT"] if tag=="count" else []),
                '-DBOOKINGS="scalar_66756e633a626f6f6b696e6773_v"',"-c",Path(__file__).with_name("meter.c"),"-o",out/"meter.o")
            run(clang,"-stdlib=libc++","-Wl,--wrap=main",out/"meter.o",*folder.glob("*.o"),archive,"-o",folder/tag)
worker.close()
placed={}
if "--placement" in sys.argv:
    for j in range(10):
        (out/"pad.s").write_text(f'.text\n.fill {16*j},1,0x90\n.section .note.GNU-stack,"",@progbits\n')
        run(clang,"-c",out/"pad.s","-o",out/f"pad{j}.o")
    for key,folder in bins.items():
        objs=list((folder/"native" if key.endswith(("original","clang")) else folder).glob("*.o"))
        target="_ZN3App9bookings_El" if key.endswith("clang") else "scalar_66756e633a626f6f6b696e6773_v"
        run(clang,"-x","c","-O2",f'-DBOOKINGS="{target}"',"-c",Path(__file__).with_name("meter.c"),"-o",out/"meter.o")
        for j in range(10):
            exe=out/f"{key}-{j}"
            run(clang,"-stdlib=libc++","-Wl,--wrap=main",out/"meter.o",out/f"pad{j}.o",*objs,archive,"-o",exe)
            placed[key,j]=exe
cpu=sorted(os.sched_getaffinity(0))[len(os.sched_getaffinity(0))//2]
os.sched_setaffinity(0,{cpu})
seeds=[17,0,499,500,996,123,912]
oracle={s:expected(s) for s in seeds}
def measure(key,tag,n,seed):
    exe=placed[key,i//7] if placed and tag=="time" else bins[key]/tag
    return list(map(int,sp.check_output([exe,str(seed),str(n),str(oracle[seed])]).split()))
alloc={k:measure(k,"count",1,17)[1:] for k in bins}
for k,v in alloc.items():
    n=1 if k.startswith("reuse") else 30000
    assert v==[n,n*(24 if k.endswith(("clang","compact","compact_once")) else 40)],(k,v)
rng=random.Random(371)
ns={k:[] for k in bins}
for i in range(70):
    for k in rng.sample(list(bins),len(bins)):
        n=40 if k.startswith("reuse") else 24
        ns[k].append(measure(k,"time",n,seeds[i%7])[0]/n/30000)
    (out/"raw.json").write_text(json.dumps(dict(cpu=cpu,alloc=alloc,ns=ns)))

