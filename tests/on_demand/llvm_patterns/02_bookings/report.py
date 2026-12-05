"""Check and summarize the saved optimized function bodies and allocation observations."""
from pathlib import Path
import gzip, json, re, statistics, sys

folder=Path(sys.argv[1])
data=json.loads((folder/"execution.json").read_text())
print("| Case | ms per 30,000 | Heap requests | Requested bytes | Allocas | Calls |")
print("|---|---:|---:|---:|---:|---:|")
for key,values in data["ms"].items():
    ir=gzip.open(folder/key/"booking.after.ll.gz","rt").read()
    fn=next(f for f in re.findall(r"^define .*?^}",ir,re.M|re.S)
            if re.search("bookings|626f6f6b696e6773",f.splitlines()[0]) and "30000" in f)
    calls=len([l for l in fn.splitlines() if re.search(r"\b(call|invoke)\b",l) and "@llvm." not in l])
    slots=fn.count("alloca ")
    allocations,bytes_requested=data["alloc"][key]
    if not key.endswith("llvm_try1"):
        assert allocations==0, key
        if "unity" in key:assert calls==0 and slots==0,key
        if "record-split" in key:assert "sret(" in fn and "byval(" in fn and calls==8 and slots<=3,key
    print(f"| {key} | {statistics.median(values):.4f} | {allocations:,} | {bytes_requested:,} | {slots} | {calls} |")
