"""Run from a configured checkout with a generated billing model and an empty output folder."""
from pathlib import Path
import json
import os
import re
import shutil
import statistics
import subprocess as sp
import sys
import time

sys.path.insert(0,str(Path("compiler/tests").resolve()))
from app_namespace_native import service, invoke, write_build

model,out=map(Path,sys.argv[1:3])
out.mkdir()
rows=[]
for mode in ("cpp","cpp_via_middleware"):
    os.environ["SCPP_CPP_BACKEND"]=mode
    app,ir,native=[out/mode/n for n in ("app","ir","native")]
    shutil.copytree(model,app)
    ir.mkdir()
    native.mkdir()
    manifest=json.loads((app/"openm3.module.json").read_text())
    (app/"module.json").write_text(json.dumps(manifest))
    edits={}
    for name in ("carrier_manifest","contract_calendar","milestone_billing","remittance","returns"):
        path,=[app/u for u in manifest["sources"] if Path(u).name==name+".phs"]
        source=path.read_text()
        changed,n=re.subn(r'^(\s*)throw new Exception\("([^"\n]+)"\);',lambda m:m[1]+'throw new Exception(\n'+m[1]+f'    "[edit {name}] '+m[2]+'");',source,count=10,flags=re.M)
        assert n==10
        edits[path]=(source,changed)
    proc=None
    try:
        for label in ("cold","edit","revert","restart-edit","noop"):
            if label in ("edit","revert","restart-edit"):
                for path,versions in edits.items():path.write_text(versions[label!="revert"])
            if label=="restart-edit":
                proc.stdin.close()
                proc.wait()
                proc=None
            before={p:p.stat().st_mtime_ns for p in native.glob("*.o")}
            begin=time.monotonic_ns()
            if proc is None:proc=service(app,ir)
            report=invoke(proc)
            assert "error" not in report,report
            files=json.loads((ir/"manifest.json").read_text())["translation_units"]
            command=write_build(native,[ir/u for u in files])
            command[2]="8"
            start=time.monotonic_ns()
            sp.run(command,cwd=native,check=True,stdout=sp.DEVNULL)
            end=time.monotonic_ns()
            times=[]
            for _ in range(7):
                t=time.monotonic_ns()
                r=sp.run([native/"program"],capture_output=True)
                times.append((time.monotonic_ns()-t)/1e6)
                assert (r.returncode,r.stdout,r.stderr)==(0,b"Billing workflows passed.\n",b""),r
            objects=[p.name for p in native.glob("*.o") if before.get(p)!=p.stat().st_mtime_ns]
            if label!="cold":assert len(objects)==(0 if label=="noop" else 5),(label,objects)
            rows.append(dict(mode=mode,stage=label,total_ms=(end-begin)/1e6,native_ms=(end-start)/1e6,
                             php_ms=report["php_ms"],program_ms=statistics.median(times),objects=objects))
            (out/"observations.json").write_text(json.dumps(rows,indent=2))
    finally:
        if proc:
            proc.stdin.close()
            proc.wait()
