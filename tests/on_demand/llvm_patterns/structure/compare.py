"""Compare two complete booking runs. Retain hashes, typed plans and paired runtime observations."""
from pathlib import Path
import gzip, hashlib, json, os, random, statistics, subprocess, sys

sys.path.insert(0,str(Path(__file__).resolve().parents[1]/"02_bookings"))
from fixture import expected
before,after,out=map(Path,sys.argv[1:])
out.mkdir(exist_ok=True)
def data(run,name):
    return json.loads((run/"evidence"/name).read_text())
def builds(run):
    return [{k:v for k,v in row.items() if k!="ms"} for row in data(run,"build.json")]
assert builds(before)==builds(after)
assert data(before,"execution.json")["alloc"]==data(after,"execution.json")["alloc"]
checks={}
cases=data(after,"execution.json")["ms"]
for key in cases:
    files=sorted(p.name for p in (after/"evidence"/key).glob("*.ll.gz"))
    assert files and files==sorted(p.name for p in (before/"evidence"/key).glob("*.ll.gz"))
    for name in files:
        content=[gzip.decompress((d/"evidence"/key/name).read_bytes()).replace(str(d).encode(),b"/RUN")
                 for d in (before,after)]
        assert content[0]==content[1],(key,name)
        checks[key+"/"+name]=hashlib.sha256(content[0]).hexdigest()
    if key.endswith("fresh"):
        (out/(key+".plan.json.gz")).write_bytes(gzip.compress((after/"evidence"/key/"plans.json").read_bytes(),mtime=0))
for name in ["build.json","execution.json"]:
    (out/name).write_bytes((after/"evidence"/name).read_bytes())
(out/"ir-sha256.json").write_text(json.dumps(checks,indent=2))
cpu=sorted(os.sched_getaffinity(0))[len(os.sched_getaffinity(0))//2]
os.sched_setaffinity(0,{cpu})
rng=random.Random(2026)
results={}
for key in cases:
    if not key.endswith("fresh"):continue
    samples=results[key]={"before":[],"after":[],"clang":[]}
    dirs={"before":before/key,"after":after/key,"clang":after/key.replace("fresh","clang")}
    n=48 if "split" in key else 450
    for i in range(35):
        seed=rng.randrange(997)
        oracle=expected(seed)
        for tag in rng.sample(list(dirs),3):
            elapsed=int(subprocess.check_output([dirs[tag]/"time",str(seed),str(n),str(oracle)]).split()[0])
            samples[tag].append(elapsed/n/1e6)
    print(key,{tag:round(statistics.median(v),5) for tag,v in samples.items()},flush=True)
(out/"paired.json").write_text(json.dumps(dict(cpu=cpu,results=results)))
print("identical IR files",len(checks))
