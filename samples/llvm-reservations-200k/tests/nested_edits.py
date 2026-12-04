"""Check nested-record and embedded enum dependencies against freshly published LLVM."""
import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[2]
sys.path.insert(0, str(repo / "compiler/tools/llvm"))
from native_build import build

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--php", default="php")
parser.add_argument("--clang", default="clang++")
parser.add_argument("--sanitize", action="store_true")
options = parser.parse_args()
cli = [options.php, repo / "compiler/main.php", "llvm"]
facts = repo / "build/clang/native-layout/facts.json"
archives = [repo / "build/clang/libscpp_runtime.a"]


def check(mode, work):
    app = work / "app"
    shutil.copytree(here / "nested", app)
    ir = work / "ir"
    flags = ["-fsanitize=address,undefined", "-fno-omit-frame-pointer"] if options.sanitize else []
    # Static libc++ lets ASan intercept both sides of exception-message allocation
    # on the Linux toolchain used for these tests.
    link_flags = [*flags, "-static-libstdc++"] if options.sanitize else []
    inputs = archives.copy()
    if options.sanitize:
        bridge = work / "llvm_record.o"
        subprocess.run([options.clang, "-std=c++23", "-stdlib=libc++", "-g", "-O1", *flags,
                        "-I", repo/"runtime/generated/public", "-c", repo/"runtime/src/output/llvm_record.cpp",
                        "-o", bridge], check=True)
        inputs.insert(0, bridge)
    host = None
    if mode == "resident":
        host = subprocess.Popen([*cli, "resident", app, facts, ir], text=True,
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE)
    try:
        cases = [
            ("", "", {"booking", "main", "stay"}),
            ("public int $nights", "public int $floor = 0; public int $nights", {"stay"}),
            ("Flexible = 1", "Flexible = 9", {"booking", "main"}),
        ]
        for number, (old, new, expected) in enumerate(cases):
            if old:
                path = app / "stay.phs"
                source = path.read_text()
                assert source.count(old) == 1
                path.write_text(source.replace(old, new))
            if host:
                host.stdin.write("build\n")
                host.stdin.flush()
                report = json.loads(host.stdout.readline())
            else:
                report = json.loads(subprocess.check_output([*cli, "project", app, facts, ir]))
            assert "error" not in report, report
            if number == 2:
                assert "nested/stay.phs#class:Policy::Flexible" in report["changes"]["symbols"]["changed"], report
            fresh_ir = work / f"fresh-{number}"
            fresh = json.loads(subprocess.check_output([*cli, "project", app, facts, fresh_ir]))
            assert report["modules"].keys() == fresh["modules"].keys()
            for unit, filename in report["modules"].items():
                assert Path(filename).read_bytes() == Path(fresh["modules"][unit]).read_bytes(), unit
            result = build(ir, work / "native", inputs, clang=options.clang, flags=flags, link_flags=link_flags)
            actual = {Path(path).stem for path in result["objects"]}
            assert actual == expected and result["linked"], result
            env = dict(os.environ, ASAN_OPTIONS="detect_leaks=1", UBSAN_OPTIONS="halt_on_error=1")
            for argv, status, stdout, stderr in [
                ([], 0, b"A\0B/Double", b""),
                (["missing-key"], 1, b"", b"hash_missing_key\n"),
                (["invalid-index"], 1, b"", b"sequence_index_out_of_range\n"),
            ]:
                run = subprocess.run([result["executable"], *argv], env=env, capture_output=True)
                assert (run.returncode, run.stdout, run.stderr) == (status, stdout, stderr), run
            print(mode, number, sorted(actual), "prepared", report["prepared"])
    finally:
        if host:
            host.stdin.close()
            assert host.wait() == 0


for mode in ("resident", "restart"):
    with tempfile.TemporaryDirectory() as work:
        check(mode, Path(work))
