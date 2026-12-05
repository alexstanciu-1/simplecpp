"""Summarize saved observations. Times in milliseconds, per-process peak RSS in MiB."""
from pathlib import Path
from statistics import median
import json
import sys

folder = Path(sys.argv[1])
def read(name):
    return json.loads((folder/(name+".json")).read_text())

times, rows = read("execution"), read("build")
modes = list(times["cycles"])
def table(head, data):
    for row in [head, ["---"]*len(head), *data]:
        print("|", " | ".join(str(v) for v in row), "|")
    print()

print("## Execution and optimized booking loop\n")
data = []
for m in modes:
    report = read(m+".calls")
    calls = report["calls"]
    data.append([m, *[round(median(times[k][m]),2) for k in ("cycles","audit","startup")],
                 report["phis"], sum(v for k,v in calls.items() if not k.startswith("@llvm.")),
                 *[calls.get("@scpp_llvm_"+k,0) for k in ("literal_int","mark","release")]])
table(["Mode","Cycles","Audit","Startup","i64 phis","Call sites","Integer slots","Marks","Releases"],data)

print("## Build phase medians\n")
data = []
for edit in ("cold","caller","body","layout","restart","noop"):
    for m in modes[:-1]:
        selected = [r for r in rows if r["edit"]==edit and r["mode"]==m]
        data.append([edit,m,*[round(median(r[k] or 0 for r in selected),1)
                              for k in ("frontend_ms","prepare_ms","emit_ms","compile","link","total")]])
table(["Build","Mode","Frontend","Prepare","Emit","Objects","Link","Total"],data)

print("## Memory and cold build ranges\n")
data = []
for m in modes:
    selected = [r for r in rows if r["mode"]==m]
    cold = [r["total"] for r in selected if r["edit"]=="cold"]
    data.append([m,*[round(max(r["rss_kib"].get(k,0) for r in selected)/1024,1) if selected else "–"
                     for k in ("php","scpp_llvm_worke")],
                 round(int((folder/(m+".rss")).read_text())/1024,2),
                 f"{min(cold):.0f}–{max(cold):.0f}" if cold else "–"])
table(["Mode","PHP","Largest worker","Booking process","Cold range (ms)"],data)
