"""Compare a compiled caller of every selected string helper against C++."""
import json
from pathlib import Path
import re
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
fixtures = compiler / "examples/llvm"
runtime = compiler.parent / "runtime/generated"
helpers = (fixtures / "string_helpers.phs").read_text()
pad_source = 'string s = "b"; string p = s.pad_start(3,"a").pad_end(5,"c"); if (p != "aabcc") {return 1;} return strlen(p);'
plan = json.loads((runtime / "prepared.json").read_text())
required = set(plan["string_functions"]) | set(plan["text_helpers"]) | {"http_build_query", "parse_str"}
for name, builder in plan["text_builders"].items():
    required.update(f"{name}_{method}" for method in builder["operations"])
for operation in plan["string_functions"].values():
    required.update(operation.get("php_aliases", []))
missing = required - set(re.findall(r"\b(\w+)\(", helpers + pad_source))
assert not missing, sorted(missing)

with tempfile.TemporaryDirectory() as temp:
    work = Path(temp)
    project = work / "project"
    project.mkdir()
    (project / "module.json").write_text(json.dumps({
        "general_api": True, "dependencies": {"runtime": {"modules": ["numeric"]}}
    }))
    ir, cpp = work / "entry.ll", work / "entry.cpp"

    def compare(status=None, output=None):
        results = []
        for source in (ir, cpp):
            binary = work / source.suffix[1:]
            subprocess.run([clang, "-std=c++23", "-stdlib=libc++", "-I", runtime / "public",
                            source, archive, "-o", binary], check=True)
            run = subprocess.run([binary], capture_output=True)
            results.append((run.returncode, run.stdout, run.stderr))
        assert results[0] == results[1], results
        code, stdout, stderr = results[0]
        if status is None:
            assert code != 0 and stderr, results
        else:
            assert code == status and stderr == b"", results
        if output is not None:
            assert stdout == output, stdout
        return stdout

    driver = compiler / "tests/llvm_entry_resident.php"
    main = project / "main.phs"
    with subprocess.Popen([php, driver, project, facts, ir, cpp], stdin=subprocess.PIPE,
                          stdout=subprocess.PIPE, text=True) as server:
        try:
            def build(prepared):
                server.stdin.write("build\n")
                server.stdin.flush()
                report = json.loads(server.stdout.readline())
                assert report == {"prepared": prepared, "reused": 1 - prepared, "emitted": prepared}, report

            main.write_text(helpers)
            build(1)
            original = compare(0)
            fresh = work / "fresh.ll"
            subprocess.run([php, compiler / "main.php", "llvm", "project", project, facts, fresh], check=True)
            assert fresh.read_bytes() == ir.read_bytes()
            build(0)
            main.write_text(helpers.replace('"aB0"', '"aB01"'))
            build(1)
            assert compare(0) != original
            stamp = ir.stat().st_mtime_ns
            main.write_text(main.read_text() + "\n")
            build(1)
            assert ir.stat().st_mtime_ns == stamp

            valid = ir.read_bytes()
            main.write_text('echo str_repeat("x"); return 0;')
            server.stdin.write("build\n")
            server.stdin.flush()
            assert "error" in json.loads(server.stdout.readline())
            assert ir.read_bytes() == valid
            main.write_text(helpers)
            build(1)
            assert ir.read_bytes() == fresh.read_bytes()
            compare(0, original)

            main.write_bytes((fixtures / "string_library.phs").read_bytes())
            build(1)
            compare(0, b"Ab\0c|204162006320|6\nAB: AB\0c :1\na/b/|2\n11-1| Ab\0c !\n Zb\0c :90\n")
            main.write_text('echo "before", (string)hex2bin("!"), "after"; return 0;')
            build(1)
            compare(output=b"before")
        finally:
            server.stdin.close()
    assert server.returncode == 0

    main = work / "pads.scpp"
    main.write_text(pad_source)
    for backend, destination in (("llvm", ir), ("cpp", cpp)):
        subprocess.run([php, compiler / "main.php", backend, "cpp", main, facts, destination], check=True)
    compare(5, b"")
