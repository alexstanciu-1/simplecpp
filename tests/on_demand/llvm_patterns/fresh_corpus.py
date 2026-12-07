"""Replay the existing --llvm executable fixtures on fresh LLVM and retain per-test evidence."""
import argparse
import json
import os
from pathlib import Path
import re
import subprocess
import xml.etree.ElementTree as ET

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("output", type=Path)
parser.add_argument("--jobs", type=int, default=8)
args = parser.parse_args()
args.output.mkdir()
root = Path(__file__).resolve().parents[3]
env = dict(os.environ, SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
ctest = ["ctest", "--preset", "default"]
catalog = json.loads(subprocess.check_output([*ctest, "--show-only=json-v1"], cwd=root, env=env))
names = [test["name"] for test in catalog["tests"] if "--llvm" in test.get("command", [])
         and not test["name"].startswith("compiler_llvm_fresh_")]
assert names, "No cross-backend fixtures discovered"
xml = args.output.resolve() / "observations.xml"
with (args.output / "ctest.log").open("w") as log:
    status = subprocess.run([*ctest, "-R", "^(" + "|".join(map(re.escape, names)) + ")$",
                             "-j", str(args.jobs), "--output-junit", str(xml)],
                            cwd=root, env=env, stdout=log, stderr=subprocess.STDOUT).returncode
rows = []
for case in ET.parse(xml).getroot().findall("testcase"):
    output = case.findtext("system-out") or ""
    lines = output.splitlines()
    failure = case.find("failure") is not None
    detail = next((line for line in reversed(lines) if "AssertionError" in line or "Error:" in line), "")
    unsupported = re.search(r"Fresh LLVM does not support [^\n]*?\b(ast_\w+)", output)
    prepared = re.search(r"Fresh LLVM does not support [^\n]*?\bast_(?:parameter_declaration|instance_field|local_declaration) \(([^\n]*?)\)(?=[\"'\r\n]|$)", output)
    rows.append(dict(prepared_type=prepared[1] if prepared else None, node=unsupported[1] if unsupported else None, name=case.attrib["name"], status=case.attrib["status"], failed=failure,
                     detail=detail[:2000] if failure else ""))
assert {row["name"] for row in rows} == set(names)
(args.output / "summary.json").write_text(json.dumps(rows, indent=2) + "\n")
print(f"{len(rows)} registered cases, {sum(r['failed'] for r in rows)} failed; CTest exit {status}")
raise SystemExit(status)
