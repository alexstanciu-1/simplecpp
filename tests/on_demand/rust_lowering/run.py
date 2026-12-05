"""Capture Rust quantity cases on dev002 with stable rustc and a matching LLVM verifier."""
import argparse
import gzip
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile
from body_edit import compare

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("output", type=Path)
parser.add_argument("--rustc", default="rustc")
parser.add_argument("--opt", default="opt-18")
args = parser.parse_args()
here = Path(__file__).resolve().parent
oracle = here.parent / "clang_lowering/expected.txt"
out = args.output.resolve()
out.mkdir(parents=True)
flags = ["--edition=2021", "-Copt-level=2", "-Ccodegen-units=1", "-Clto=off", "-Cpanic=unwind"]


def run(cmd, **kwargs):
    r = subprocess.run(cmd, cwd=here, capture_output=True, **kwargs)
    if r.returncode:
        raise RuntimeError(f"{cmd}: {r.stderr.decode(errors='replace')[-2000:]}")
    return r


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def save(name, data):
    (out / (name + ".gz")).write_bytes(gzip.compress(data, mtime=0))


report = {"rustc": run([args.rustc, "-vV"]).stdout.decode(), "opt": run([args.opt, "--version"]).stdout.decode(),
          "flags": flags, "inputs": {p.name: digest(p) for p in [oracle, *sorted(here.glob("*.rs"))]},
          "runs": [], "reuse": {}}

# rustc removes some temporary linker inputs on return. Relink before returning to
# rustc to prove reuse of exactly the same caller code and Rust standard library.
link_script = """#!/usr/bin/env python3
import hashlib, json, os, subprocess, sys
from pathlib import Path
root = Path(os.environ["STUDY_WORK"])
inputs = sys.argv[1:]
original = str(root / "opaque.o")
assert inputs.count(original) == 1
inputs.remove(original)
inputs.insert(0, original)
def hashes():
    return {Path(s).name: hashlib.sha256(Path(s).read_bytes()).hexdigest()
            for s in inputs if s.endswith(".o") and s not in (original, str(root / "edited.o")) and Path(s).is_file()}
before = hashes()
assert any("caller" in s for s in before)
if subprocess.call(["cc", *inputs]): sys.exit(1)
inputs[inputs.index(original)] = str(root / "edited.o")
inputs[inputs.index("-o") + 1] = str(root / "layout")
if subprocess.call(["cc", *inputs]): sys.exit(1)
assert before == hashes()
(root / "reuse.json").write_text(json.dumps(before))
"""

with tempfile.TemporaryDirectory() as temp:
    work = Path(temp)
    linker = work / "link.py"
    linker.write_text(link_script)
    linker.chmod(0o700)
    for phase in ("before", "after"):
        cc = [args.rustc, *flags]
        if phase == "before":
            cc += ["-Cno-prepopulate-passes"]
        for unit in ("opaque", "edited", "provider", "unity", "caller"):
            source = {"unity": "caller", "edited": "opaque"}.get(unit, unit)
            options = []
            emit = "mir,llvm-ir,obj"
            if unit in ("opaque", "edited", "provider"):
                options += ["--crate-type=rlib"]
            if unit == "edited":
                options += ["--cfg", "add_field"]
            if unit == "unity":
                options += ["--cfg", "unity"]
            if unit == "caller":
                options += ["--extern", f"provider={work/'libprovider.rlib'}",
                            f"-Clink-arg={work/'opaque.o'}", "-Clinker-flavor=gcc", f"-Clinker={linker}"]
            if unit in ("provider", "caller", "unity"):
                emit += ",link"
            cmd = [*cc, source + ".rs", "--crate-name", unit, *options, "--out-dir", work]
            run([*cmd, "--emit=" + emit], env={**os.environ, "STUDY_WORK": str(work)})
            ir = work / (unit + ".ll")
            run([args.opt, "-passes=verify", "-disable-output", ir])
            for ext in ("ll", "mir"):
                save(f"{unit}.{phase}.{ext}", (work / (unit + "." + ext)).read_bytes())
            if phase == "after" and unit in ("unity", "caller"):
                trace = run([*cmd, "--emit=obj", "-o", work / "trace.o",
                             "-Cllvm-args=-print-changed=quiet -filter-print-funcs=dynamic_path"])
                save(unit + ".passes.txt", trace.stderr)
        assert digest(work / "opaque.o") != digest(work / "edited.o")
        report["reuse"][phase] = json.loads((work / "reuse.json").read_text())
        for unit in ("unity", "caller", "layout"):
            r = run([work / unit])
            assert (r.stdout, r.stderr) == (oracle.read_bytes(), b""), (unit, phase, r)
            report["runs"].append(unit + "." + phase)

        # Explicitly publish three bodies across the crate boundary without LTO.
        library = work / "libinline_provider.rlib"
        run([*cc, "provider.rs", "--crate-type=rlib", "--cfg", "export_body", "-o", library])
        imported = [*cc, "caller.rs", "--extern", f"provider={library}", "--crate-name", "imported",
                    "--out-dir", work, f"-Clink-arg={work/'opaque.o'}"]
        run([*imported, "--emit=link,llvm-ir,mir"])
        run([args.opt, "-passes=verify", "-disable-output", work / "imported.ll"])
        for ext in ("ll", "mir"):
            save(f"imported.{phase}.{ext}", (work / ("imported." + ext)).read_bytes())
        if phase == "after":
            trace = run([*imported, "--emit=obj", "-o", work / "trace.o",
                         "-Cllvm-args=-print-changed=quiet -filter-print-funcs=dynamic_path"])
            save("imported.passes.txt", trace.stderr)
        r = run([work / "imported"])
        assert (r.stdout, r.stderr) == (oracle.read_bytes(), b"")
        report["runs"].append("imported." + phase)

    invalid = subprocess.run([args.rustc, *flags, "invalid_borrow.rs", "--crate-type=lib",
                              "--emit=metadata", "--extern", f"provider={work/'libprovider.rlib'}",
                              "--out-dir", work], cwd=here, capture_output=True)
    assert invalid.returncode != 0 and b"E0502" in invalid.stderr, invalid
    (out / "invalid_borrow.txt").write_bytes(invalid.stderr)
    run([args.rustc, *flags, "allocations.rs", "--extern", f"provider={work/'libprovider.rlib'}",
         "-o", work / "allocations"])
    report["allocations"] = run([work / "allocations"]).stdout.decode().splitlines()
    report["body_edit"] = compare(work, here, [args.rustc, *flags], args.opt, run, oracle.read_bytes())

(out / "report.json").write_text(json.dumps(report, indent=2) + "\n")
print("8 executions matched the Clang oracle, 12 modules verified")
