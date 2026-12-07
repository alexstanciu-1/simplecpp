"""Run from a configured checkout with a generated billing model and an empty output folder."""
from pathlib import Path
import json
import os
import shutil
import statistics
import subprocess as sp
import sys
import time

sys.path.insert(0,str(Path("compiler/tests").resolve()))
from billing_edits import five_file_edit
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
    edits=five_file_edit(app,manifest)
    proc=None
    try:
        for label in ("cold","edit","revert","restart-edit","noop"):
            if label in ("edit","revert","restart-edit"):
                for path,versions in edits.items():path.write_text(versions[label!="revert"])
            if label=="restart-edit":
                proc.stdin.close()
                proc.wait()
                proc=None
            ninja_log = native / ".ninja_log"
            offset = ninja_log.stat().st_size if ninja_log.exists() else 0
            begin=time.monotonic_ns()
            if proc is None:proc=service(app,ir)
            report=invoke(proc)
            assert "error" not in report,report
            published=json.loads((ir/"manifest.json").read_text())
            files=published["translation_units"]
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
            with ninja_log.open("rb") as log:
                log.seek(offset)
                outputs = [line.decode().split("\t")[3] for line in log if not line.startswith(b"#")]
            objects = [name for name in outputs if name.endswith(".o")]
            links = outputs.count("program")
            commands = json.loads(sp.check_output([command[0], "-t", "compdb", "compile"], cwd=native))
            owners = {(ir / unit).resolve(): source for source, unit in published["sources"].items()}
            sources = {c["output"]: owners.get(Path(c["file"]), Path(c["file"]).name) for c in commands}
            compiled = sorted(sources[name] for name in objects)
            if label != "cold":
                expected = [] if label == "noop" else sorted(str(Path(manifest["name"]) / path.relative_to(app)) for path in edits)
                assert compiled == expected, (label, compiled, expected)
            assert links == int(label != "noop"), (label, links)
            rows.append(dict(mode=mode,stage=label,total_ms=(end-begin)/1e6,native_ms=(end-start)/1e6,
                             php_ms=report["php_ms"],program_ms=statistics.median(times),objects=objects,compiled_sources=compiled,links=links))
            (out/"observations.json").write_text(json.dumps(rows,indent=2))
    finally:
        if proc:
            proc.stdin.close()
            proc.wait()
