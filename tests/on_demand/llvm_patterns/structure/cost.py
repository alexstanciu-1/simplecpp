"""Compare prepared emission on one CPU, alternating isolated PHP processes."""
from pathlib import Path
import json, os, statistics, subprocess as sp, sys, tempfile

here=Path(__file__).resolve().parent
sys.path.insert(0,str(here.parent/"02_bookings"))
from fixture import fixture
baseline,output=map(Path,sys.argv[1:3])
pairs=int(sys.argv[3])
cpu=sorted(os.sched_getaffinity(0))[len(os.sched_getaffinity(0))//2]
os.sched_setaffinity(0,{cpu})
results={}
with tempfile.TemporaryDirectory() as folder:
    project=Path(folder)
    (project/"module.json").write_text('{"entry":"main.phs"}')
    for records in (False,True):
        for scale in (1,1000):
            source=fixture(records,True)["main"]
            if scale>1:
                fn=("function item_INDEX(int $n):Quote { $p=rate($n); $q=quote($p); $c=request($n); return revise($q,$c); }"
                    if records else "function item_INDEX(int $n):int { $a=rate($n); if ($a < 200) {return $a+1;} return request($n); }")
                source="\n".join(fn.replace("INDEX",str(i)) for i in range(scale))+"\n"+source
            (project/"main.phs").write_text(source)
            key=f"{'records' if records else 'scalars'}-{scale}"
            rows=results[key]={"before":[],"after":[]}
            for i in range(pairs):
                for tag in (list(rows) if i%2==0 else list(reversed(rows))):
                    cmd=["php","-d","memory_limit=-1",here/"lower.php",baseline if tag=="before" else Path.cwd(),
                         "build/clang/native-layout/facts.json",project,"11" if scale>1 else "101"]
                    row=json.loads(sp.check_output(cmd,env=dict(os.environ,SCPP_LLVM_BACKEND="fresh",SCPP_LLVM_DUMP_PLAN="0")))
                    rows[tag].append(row)
            assert len({r["hash"] for v in rows.values() for r in v})==1
            print(key,[(tag,round(statistics.median(statistics.median(r["ms"]) for r in v),4),
                        max(r["rss_kib"] for r in v)) for tag,v in rows.items()],flush=True)
            output.write_text(json.dumps(dict(cpu=cpu,results=results)))
