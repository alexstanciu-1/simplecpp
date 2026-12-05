"""One prepared unit to a linked executable. Run from dev002's configured checkout."""
from pathlib import Path
import json, os, random, shutil, statistics, subprocess as sp, sys, tempfile, time

here=Path(__file__).resolve().parent
sys.path[:0]=[str(here.parent/"02_bookings"),str(Path("compiler/tools/llvm").resolve())]
from fixture import fixture
from resident import NativeSession

output=Path(sys.argv[1])
rounds=int(sys.argv[2])
clang=shutil.which("clang++-18")
worker=NativeSession(1,Path("build/clang/scpp_llvm_worker").resolve())
mode=worker.qualify(clang)
assert mode
env=dict(os.environ,SCPP_LLVM_BACKEND="fresh",SCPP_LLVM_VERIFY_PLAN="0",SCPP_LLVM_DUMP_PLAN="0")
rng=random.Random(214)
results={}
clock=time.monotonic_ns
def run(work,php,case):
    obj,exe=work/"unit.o",work/"program"
    kind="ll" if case=="fresh" else "cpp"
    php.stdin.write(kind+"\n")
    php.stdin.flush()
    start,rendered,written,peak=json.loads(php.stdout.readline())
    begin=clock()
    assert start<=rendered<=written<=begin
    if kind=="ll":
        worker.compile(work/"unit.ll",obj,"-O2",mode)
    else:
        flags=["-ftime-trace","-ftime-trace-granularity=100"] if case=="trace" else []
        sp.run([clang,"-std=c++23","-stdlib=libc++","-Iruntime/generated/public","-O2",*flags,
                "-c",work/"unit.cpp","-o",obj],check=True)
    compiled=clock()
    sp.run([clang,"-stdlib=libc++","-fuse-ld=mold",obj,"build/clang/libscpp_runtime.a","-o",exe],check=True)
    end=clock()
    p=sp.run([exe],capture_output=True)
    assert (p.returncode,p.stdout,p.stderr)==(8,b"",b""),p
    row=dict(php_peak_bytes=peak,emit=(rendered-start)/1e6,write=(written-rendered)/1e6,
             compile=(compiled-begin)/1e6,link=(end-compiled)/1e6,total=(end-start)/1e6)
    if case=="trace":
        events=json.loads((work/"unit.json").read_text())["traceEvents"]
        intervals=sorted((e["ts"],e["ts"]+e["dur"],e["name"]) for e in events if e["name"] in ("Frontend","Backend"))
        assert all(a[1]<=b[0]+1 for a,b in zip(intervals,intervals[1:]))
        row["intervals_us"]=intervals
        for phase in ("Frontend","Backend"):
            row[phase]=sum(b-a for a,b,n in intervals if n==phase)/1000
            assert row[phase]>0
    if case=="fresh":
        row.update(Frontend=0,Backend=row["compile"])
    if case!="plain":
        row["other"]=row["total"]-sum(row[k] for k in ("emit","Frontend","Backend","link"))
    return row

try:
    with tempfile.TemporaryDirectory() as d:
        work=Path(d)
        app=work/"app"
        app.mkdir()
        (app/"module.json").write_text('{"entry":"main.phs"}')
        for scale in ((0,) if "--owned" in sys.argv else (0,1000)):
            for records in (("reuse","cycle") if "--owned" in sys.argv else (False,True)):
                source=fixture(records,True)["main"]
                fn=("function item_INDEX(int $n):Quote { $p=rate($n); $q=quote($p); $c=request($n); return revise($q,$c); }"
                    if records else "function item_INDEX(int $n):int { $a=rate($n); if ($a < 200) {return $a+1;} return request($n); }")
                (app/"main.phs").write_text("\n".join(fn.replace("INDEX",str(i)) for i in range(scale))+"\n"+source)
                key=records if isinstance(records,str) else f"{'records' if records else 'scalars'}+{scale}"
                rows=results[key]={k:[] for k in ["fresh","trace","plain"]}
                with sp.Popen(["php","-d","memory_limit=-1",here/"emit_link.php",app,work],env=env,
                              stdin=sp.PIPE,stdout=sp.PIPE,text=True) as php:
                    try:
                        for i in range(rounds+1):
                            for case in rng.sample(list(rows),3):
                                row=run(work,php,case)
                                if i: rows[case].append(row)
                    finally:
                        php.stdin.close()
                assert php.returncode==0
                output.write_text(json.dumps(results))
                print(key,{k:round(statistics.median(r["total"] for r in v),2) for k,v in rows.items()},flush=True)
finally:
    worker.close()
