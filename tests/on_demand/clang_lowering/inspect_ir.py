"""Inspect the saved dev002 capture offline. Structural checks target Clang 18 on x86-64."""
from pathlib import Path
import gzip
import hashlib
import json
import re
import sys

here = Path(__file__).resolve().parent
root = Path(sys.argv[1]) if len(sys.argv) > 1 else here / "evidence"
report = json.loads((root / "report.json").read_text())
for name, path in [("caller", "caller.cpp"), ("provider", "provider.cpp"),
                   ("cases.hpp", "cases.hpp"), ("expected.txt", "expected.txt")]:
    assert hashlib.sha256((here / path).read_bytes()).hexdigest() == report["inputs"][name], path


def read(name):
    return gzip.decompress((root / (name + ".gz")).read_bytes()).decode()


def function(module, symbol):
    match = re.search(r"^define [^\n]*@" + re.escape(symbol) + r"\([^\n]*\n.*?^}", module, re.M | re.S)
    assert match, symbol
    return match[0]


def counts(body):
    calls = re.findall(r"\b(?:call|invoke)\b[^\n]*?@([^(]+)\(", body)
    return body.count(" = alloca "), sum(not call.startswith("llvm.") for call in calls)


for mode in ("before", "after"):
    provider = read(f"provider.{mode}.ll")
    assert "byval(" in function(provider, "change_step").splitlines()[0]
    assert "sret(" in function(provider, "change_step").splitlines()[0]
    assert "byval(" not in function(provider, "consume_guard").splitlines()[0]

for source in ("unity", "caller"):
    print(source, "dynamic_path    stack slots / direct non-intrinsic call sites")
    previous = counts(function(read(source + ".before.ll"), "dynamic_path"))
    print("frontend", *previous)
    for chunk in re.split(r"^\*\*\* IR Dump After ", read(source + ".passes.txt"), flags=re.M)[1:]:
        if not re.search(r"^define .*@dynamic_path\(", chunk, re.M):
            continue
        current = counts(function(chunk, "dynamic_path"))
        if current != previous:
            print(chunk.split(" on ")[0], *current)
        previous = current
    optimized = function(read(source + ".after.ll"), "dynamic_path")
    print("final", *counts(optimized))
    if source == "unity":
        assert counts(optimized) == (0, 0)
    else:
        for name in ("pair_step", "change_step", "checked_quantity"):
            assert "@" + name + "(" in optimized
            leaf = function(provider, name)
            assert not re.search(r"\b(?:call|invoke)\b", leaf), name

assert "@read_hidden(" in function(read("caller.after.ll"), "opaque_path")
assert "@read_hidden(" not in function(read("unity.after.ll"), "opaque_path")
assert "getelementptr" in function(read("edited.after.ll"), "read_hidden")

for name in ("stage-provider", "direct"):
    if name + ".before" not in report["functions"]:
        continue
    for mode in ("before", "after"):
        label = name + "." + mode
        symbols = report["functions"][label]
        symbol, = [key for key in symbols if key.startswith("_ZN3App22apply_quantity_change_")
                   or key.endswith("_body")]
        body = function(read(label + ".ll"), symbol)
        print(label, *counts(body), "invoke", len(re.findall(r"\binvoke\b", body)))
