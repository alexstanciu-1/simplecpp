"""Instrument application IR and fresh ownership/collection bridges on a configured dev002 checkout."""
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
import json
import os
import subprocess as sp
import tempfile
import argparse

root = Path(__file__).resolve().parents[3]
build = root / "build/clang"
parser = argparse.ArgumentParser()
parser.add_argument('--billing', type=Path, help='billing model directory containing module.json')
args = parser.parse_args()
sample = args.billing or root / "samples/llvm-reservations-200k"
env = dict(os.environ, SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1",
           ASAN_OPTIONS="detect_leaks=1:halt_on_error=1", UBSAN_OPTIONS="halt_on_error=1")
flags = ["clang++-18", "-O1", "-g", "-stdlib=libc++", "-fsanitize=address,undefined", "-fno-omit-frame-pointer"]
with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    publication = json.loads(sp.check_output(["php", root / "compiler/main.php", "llvm", "project", sample,
                                              build / "native-layout/facts.json", work / "ir"], env=env))
    inputs = [Path(p) for p in publication["modules"].values()]
    bridges = [root / "runtime/src/output" / name for name in ("llvm_fresh.cpp", "llvm_fresh_elements.cpp")]
    def compile_one(source):
        obj = work / (source.stem + ".o")
        sp.run([*flags, "-std=c++23", "-Wno-override-module", "-I", root / "runtime/generated/public",
                "-c", source, "-o", obj], check=True)
        return obj
    with ThreadPoolExecutor(max_workers=8) as pool:
        objects = list(pool.map(compile_one, inputs + bridges))
    exe = work / "booking"
    sp.run([*flags, *objects, build / "libscpp_runtime.a", "-o", exe], check=True)
    expected = b"quote 19850\nbooked R1\nsold out\nchanged 29650\nrefund 29400\nbooked R2\navailable 0\n"
    result = sp.run([exe], capture_output=True, env=env)
    if args.billing:
        expected = b"Billing workflows passed.\n"
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b""), result
    print(f"{len(inputs)} application modules and {len(bridges)} bridges passed ASan/UBSan with leak detection")
