"""Compare the actual optimized Stage 4 callers. Run after a verification build."""
from pathlib import Path
from collections import Counter
import gzip
import json
import re
import subprocess as sp
import sys

out, cpp = map(Path, sys.argv[1:])
root = Path.cwd()
sys.path.insert(0,str(root/"samples/llvm-package-reservations-3200k/tests"))
import execution

modes = ["baseline","typed","private"]
scalars = (out/"off.ll").is_file()
if (out/"empty.ll").is_file():
    modes = ["off","empty","both"]
elif scalars:
    modes = ["off","calls","locals","both","combined"]
    assert (out/"both.ll").read_bytes()==(out/"combined.ll").read_bytes()
for mode in ([] if scalars else modes):
    assert (out/(mode+".ll")).read_bytes()==(out/"baseline.ll").read_bytes()
entry = next(p for p in (cpp/"units").rglob("*.cpp") if "30000" in p.read_text() and "apply_quantity_change" in p.read_text())


def reach(start, edges):
    done = set()
    pending = [start]
    while pending:
        key = pending.pop()
        if key not in done:
            done.add(key)
            pending.extend(edges[key])
    return done


direct = [(m,[out/(m+".ll")]) for m in modes] if scalars else [("direct",[out/"baseline.ll"])]
for tag,args in [("clang",["-std=c++23","-stdlib=libc++","-I"+str(root/"runtime/generated/public"),entry]), *direct]:
    ir = sp.check_output(["clang++-18","-O2","-S","-emit-llvm",*args,"-o","-"],text=True)
    (out/(tag+".loop.ll.gz")).write_bytes(gzip.compress(ir.encode(),mtime=0))
    function = next(f for f in re.findall(r"^define .*?^}",ir,re.M|re.S) if "30000" in f)
    pieces = re.split(r"^([-\w.]+):",function,flags=re.M)
    blocks = dict(zip(pieces[1::2],pieces[2::2]))
    start = next(k for k,v in reversed(blocks.items()) if "30000" in v)
    edges = {k:re.findall(r"label %([-\w.]+)",v) for k,v in blocks.items()}
    reverse = {k:[] for k in blocks}
    for k,targets in edges.items():
        for t in targets:
            reverse[t].append(k)
    cycle = reach(start,edges) & reach(start,reverse)
    code = "".join(v for k,v in blocks.items() if k in cycle)
    calls = Counter(re.findall(r"\b(?:call|invoke)\b[^\n]*?([@%][-\w.]+)\(",code))
    assert any("apply_quantity_change" in k or "6170706c795f7175616e746974795f6368616e6765" in k for k in calls)
    if scalars and tag in ("both","combined"):
        assert code.count("phi i64") >= 2, "Loop sum or counter lost promotion"
        call = next(line for line in code.splitlines() if "6170706c795f7175616e746974795f6368616e6765" in line)
        register = call.strip().split()[0]
        assert any("add i64 " in line and register in line.split(", ")[-1].split()
                   for line in code.splitlines()), "Quantity result did not reach the addition directly"
    (out/(tag+".calls.json")).write_text(json.dumps(dict(blocks=len(cycle),phis=code.count("phi i64"),calls=calls),indent=2))
if "empty" in modes:
    counts = {m:json.loads((out/(m+".calls.json")).read_text())["calls"] for m in modes}
    for op in ("@scpp_llvm_mark","@scpp_llvm_release"):
        assert counts["both"][op] < counts["off"][op], op
if scalars:
    for m in modes:
        (out/(m+".before.ll.gz")).write_bytes(gzip.compress((out/(m+".ll")).read_bytes(),mtime=0))
    sys.exit(0)
programs = {m:out/m for m in modes}
programs["clang"] = cpp/"program"
(out/"paired.json").write_text(json.dumps(execution.measure(programs,21)))
