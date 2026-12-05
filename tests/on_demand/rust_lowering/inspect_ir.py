"""Check the saved study offline. Structural assertions are specific to the pinned target."""
import gzip
import hashlib
import json
from pathlib import Path
import re
import sys

here = Path(__file__).resolve().parent
root = Path(sys.argv[1]) if len(sys.argv) > 1 else here / "evidence"
report = json.loads((root / "report.json").read_text())
for name, checksum in report["inputs"].items():
    path = here.parent / "clang_lowering" / name if name == "expected.txt" else here / name
    assert hashlib.sha256(path.read_bytes()).hexdigest() == checksum, name


def read(label):
    return gzip.decompress((root / (label + ".gz")).read_bytes()).decode()


def body(ir, name):
    match = re.search(r"^define [^\n]*@" + name + r"\([^\n]*\n.*?^}", ir, re.M | re.S)
    assert match, name
    return match[0]


def counts(fn):
    names = re.findall(r"^\s*(?:%[^=]+ = )?(?:tail )?(?:call|invoke) [^\n]*?@([^(]+)\(", fn, re.M)
    return fn.count(" = alloca "), sum(not n.startswith("llvm.") for n in names)


for unit in ("provider", "opaque", "edited", "unity", "caller", "imported"):
    assert read(unit + ".before.mir") == read(unit + ".after.mir"), unit
for unit in ("unity", "caller", "imported"):
    previous = counts(body(read(unit + ".before.ll"), "dynamic_path"))
    print(unit, "before (allocas, named non-intrinsic call sites)", previous)
    for chunk in re.split(r"^\*\*\* IR Dump After ", read(unit + ".passes.txt"), flags=re.M)[1:]:
        if re.search(r"^define .*@dynamic_path\(", chunk, re.M):
            current = counts(body(chunk, "dynamic_path"))
            if current != previous:
                print(chunk.split(" on ")[0], current)
            previous = current
    actual = counts(body(read(unit + ".after.ll"), "dynamic_path"))
    print("after", actual)
    assert actual == ((3, 3) if unit == "caller" else (0, 0))

before = read("provider.before.ll")
assert "byval(" in body(before, "c_change").splitlines()[0]
assert "byval(" not in body(before, "change_step").splitlines()[0]
assert "sret(" in body(before, "make_note").splitlines()[0]
after = read("provider.after.ll")
for name in ("checked_quantity", "edit_in_place", "borrow_owner", "consume_guard"):
    assert counts(body(after, name))[1] == 0, name
assert "landingpad" in body(after, "unwind_guard")
assert "atomicrmw" in body(after, "arc_path")
assert "atomicrmw" not in body(read("caller.after.ll"), "owner_path")
assert "@read_hidden(" in body(read("caller.after.ll"), "opaque_path")
assert "getelementptr" in body(read("edited.after.ll"), "read_hidden")
assert "E0502" in (root / "invalid_borrow.txt").read_text()
print("allocator requests", report["allocations"])
for mode, results in report["body_edit"].items():
    print(mode, "caller object identical after body edit",
          results["initial"]["object"] == results["edit"]["object"])
    assert results["edit"] == results["repeat"] == results["fresh"]
    assert (results["initial"]["object"] != results["edit"]["object"]) == (mode == "imported")
assert report["allocations"] == ["clone invalid 0", "clone stale 1", "clone success 1",
                                 "borrow invalid 0", "borrow stale 0", "borrow success 0"]
