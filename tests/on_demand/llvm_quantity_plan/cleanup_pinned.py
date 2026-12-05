"""Supplementary single-CPU comparison using already built Stage 4 programs."""
import json
import os
from pathlib import Path
import sys

sys.path.insert(0, str(Path.cwd()/"samples/llvm-package-reservations-3200k/tests"))
import execution

out = Path(sys.argv[1])
allowed = sorted(os.sched_getaffinity(0))
cpu = allowed[len(allowed)//2]
os.sched_setaffinity(0,{cpu})
programs = {mode:out/mode for mode in ("off","empty","both")}
programs["clang"] = Path(sys.argv[2])/"program"
(out/"pinned.json").write_text(json.dumps(dict(cpu=cpu,times=execution.measure(programs,81))))
