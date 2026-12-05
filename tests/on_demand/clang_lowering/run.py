"""Run on dev002. Output is a fresh evidence directory, without native objects."""
import argparse
import gzip
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("output", type=Path)
parser.add_argument("--clang", default="clang++-18")
parser.add_argument("--opt", default="opt-18")
parser.add_argument("--stage-cpp", type=Path, help="Generated Stage 4 C++ bundle directory")
parser.add_argument("--stage-ir", type=Path, help="Corresponding Simple C++ LLVM bundle")
parser.add_argument("--public", type=Path, help="Matching runtime/generated/public directory")
args = parser.parse_args()
out = args.output.resolve()
out.mkdir(parents=True)
cc = [args.clang, "-std=c++23", "-stdlib=libc++", "-O2", "-fno-lto"]
expected = (here / "expected.txt").read_bytes()
report = {"clang": subprocess.check_output([args.clang, "--version"], text=True),
          "opt": subprocess.check_output([args.opt, "--version"], text=True),
          "flags": cc[1:], "inputs": {}, "runs": [], "functions": {}}


def run(command, cwd=here):
    result = subprocess.run(command, cwd=cwd, capture_output=True)
    if result.returncode:
        raise RuntimeError(f"{command}: {result.stderr.decode(errors='replace')[-2000:]}")
    return result


def digest(file):
    return hashlib.sha256(file.read_bytes()).hexdigest()


def save(name, data):
    (out / (name + ".gz")).write_bytes(gzip.compress(data, mtime=0))


def inspect(name, ir):
    run([args.opt, "-passes=verify", "-disable-output", ir])
    save(name + ".ll", ir.read_bytes())
    selected = {}
    for header, symbol, body in re.findall(r"^(define [^\n]*?@([^(]+)\([^\n]*)\n(.*?)^}", ir.read_text(), re.M | re.S):
        if not any(x in symbol for x in ("scalar_path", "dynamic_path", "pair_step", "change_step", "checked_quantity",
                "apply_quantity_change", "guard_path", "consume_guard", "owner_path", "checked_owner",
                "make_note", "consume_note", "opaque_path", "read_hidden", "6170706c795f7175616e746974795f6368616e6765")):
            continue
        calls = re.findall(r"\b(?:call|invoke)\b[^\n]*?@([^(]+)\(", body)
        selected[symbol] = {"signature": header, "alloca": body.count(" = alloca "),
                            "invoke": len(re.findall(r"\binvoke\b", body)),
                            "calls": [c for c in calls if not c.startswith("llvm.")]}
    report["functions"][name] = selected


def capture(name, source, flags=(), cwd=here):
    report["inputs"][name] = digest(cwd / source)
    for stage in ("before", "after"):
        label = name + "." + stage
        ir = tmp / (label + ".ll")
        options = ["-Xclang", "-disable-llvm-passes"] if stage == "before" else []
        trace = stage == "after" and name in ("unity", "caller", "provider")
        command = [*cc, *flags, *options, "-S", "-emit-llvm", source]
        run([*command, "-o", ir], cwd)
        if trace:
            result = run([*command, "-o", "/dev/null", "-mllvm", "-print-changed=quiet",
                          "-mllvm", "-filter-print-funcs=scalar_path,dynamic_path,checked_quantity,opaque_path,consume_guard"], cwd)
            save(name + ".passes.txt", result.stderr)
        inspect(label, ir)


def check(label, inputs, flags):
    exe = tmp / "program"
    run([args.clang, "-stdlib=libc++", "-fno-lto", *flags, *inputs, "-o", exe])
    result = run([exe])
    assert (result.stdout, result.stderr) == (expected, b""), (label, result)
    report["runs"].append(label)


with tempfile.TemporaryDirectory() as scratch:
    tmp = Path(scratch)
    (tmp / "unity.cpp").write_text('#include "provider.cpp"\n#include "caller.cpp"\n')
    report["inputs"]["cases.hpp"] = digest(here / "cases.hpp")
    report["inputs"]["expected.txt"] = digest(here / "expected.txt")
    for name in ("unity", "caller", "provider", "edited"):
        file = "provider.cpp" if name == "edited" else name + ".cpp"
        cwd = tmp if name == "unity" else here
        flags = ["-I", here] if name == "unity" else ["-DADD_FIELD"] if name == "edited" else []
        capture(name, file, flags, cwd)
        run([*cc, *flags, "-c", file, "-o", tmp / (name + ".o")], cwd)
    caller = digest(tmp / "caller.o")
    for label, units in (("unity", ["unity"]), ("split", ["caller", "provider"]),
                         ("layout-edit", ["caller", "edited"])):
        check(label, [tmp / (unit + ".o") for unit in units], [])
        for stage in ("before", "after"):
            check(label + "." + stage, [tmp / (unit + "." + stage + ".ll") for unit in units], ["-O0"])
    assert digest(tmp / "caller.o") == caller
    assert digest(tmp / "provider.o") != digest(tmp / "edited.o")
    report["reused_caller_sha256"] = caller

    if args.stage_cpp:
        if not args.public:
            parser.error("--stage-cpp requires --public")
        units = [(p, p.read_text()) for p in (args.stage_cpp / "units").rglob("*.cpp")]
        provider, = [p for p, body in units if re.search(r"^\S+ apply_quantity_change_\(", body, re.M)]
        caller, = [p for p, body in units if "apply_quantity_change_(" in body and "30000" in body]
        for label, file in (("stage-provider", provider), ("stage-caller", caller)):
            capture(label, file.relative_to(args.stage_cpp), ["-I", args.public.resolve()], args.stage_cpp)
            save(label + ".cpp", file.read_bytes())
    if args.stage_ir:
        key = "apply_quantity_change".encode().hex()
        ir, = [p for p in args.stage_ir.glob("*.ll") if re.search(r"^define .*" + key, p.read_text(), re.M)]
        inspect("direct.before", ir.resolve())
        optimized = tmp / "direct.ll"
        run([args.clang, "-O2", "-S", "-emit-llvm", ir.resolve(), "-o", optimized])
        inspect("direct.after", optimized)

(out / "report.json").write_text(json.dumps(report, indent=2) + "\n")
print(len(report["runs"]), "executables matched expected.txt;", len(report["functions"]), "modules verified")
