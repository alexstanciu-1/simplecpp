"""Interleave previously built cross-file record binaries, including intermediate prototypes."""
from pathlib import Path
import json, os, random, statistics, subprocess, sys
from fixture import expected

initial,byval,final=map(Path,sys.argv[1:])
cases={"initial":initial/"record-split-fresh", "byval":byval/"record-split-fresh",
       "final":final/"record-split-fresh","clang":final/"record-split-clang"}
cpu=sorted(os.sched_getaffinity(0))[len(os.sched_getaffinity(0))//2]
os.sched_setaffinity(0,{cpu})
times={k:[] for k in cases}
rng=random.Random(73)
for i in range(49):
    seed=rng.randrange(997)
    want=expected(seed)
    for key in rng.sample(list(cases),len(cases)):
        ns=int(subprocess.check_output([cases[key]/"time",str(seed),"40",str(want)]).split()[0])
        times[key].append(ns/40e6)
(final/"evidence/paired.json").write_text(json.dumps(dict(cpu=cpu,ms=times),indent=2))
print({k:statistics.median(v) for k,v in times.items()})
