"""Measure resident preparation and native work across caller and provider edits."""
import json
from pathlib import Path
import shlex
import shutil
import subprocess
import sys
import tempfile

php, clang, facts, runtime = sys.argv[1:5]
if sys.argv[5:] == ["string"]:
    fixture, provider = "cross_file_string", "message"
    before, after = r"\0A", r"\0BC"
    prefix = b"0123456789abcdef" * 2
    initial, edited = (0, prefix + b"\0A"), (0, prefix + b"\0BC")
elif sys.argv[5:] in (["string-parameter"], ["string-mode"], ["string-literal-reference"]):
    fixture, provider = "cross_file_string_parameter", "message"
    before, after = '":old"', '":edited"'
    message = b"0123456789abcdef" * 2 + b"\0A"
    initial, edited = (0, message + message + b":old"), (0, message + message + b":edited")
elif sys.argv[5:] == ["defaults"]:
    fixture, provider = "cross_file_defaults", "price"
    before, after = "return $rate", "return 1.0 + $rate"
    initial, edited = (0, b"3"), (0, b"4")
elif sys.argv[5:] == ["string-reference"]:
    fixture, provider = "cross_file_string_reference", "message"
    before, after = '":old"', '":edited"'
    message = b"0123456789abcdef" * 2 + b"\0A"
    initial, edited = (0, message + b":old"), (0, message + b":edited")
elif sys.argv[5:] in (["parameter"], ["signature"]):
    fixture, provider = "cross_file_parameter", "price"
    before, after = "return $amount;", "return 5;"
    initial, edited = (17, b""), (5, b"")
else:
    fixture, provider = "cross_file", "price"
    before, after = "return 5;", "return 17;"
    initial, edited = (5, b""), (17, b"")
units = sorted(["main", provider])
compiler = Path(__file__).resolve().parents[1]
driver = r"""
require $argv[1];
$project = new \scpp\compiler\Llvm_Project($argv[2], \scpp\compiler\Native_Target::load($argv[3]), $argv[4]);
while (fgets(STDIN) !== false) {
    try { $report = $project->run(); }
    catch (RuntimeException $error) { $report = ['error' => $error->getMessage()]; }
    echo json_encode($report, JSON_THROW_ON_ERROR), "\n";
}
"""
with tempfile.TemporaryDirectory() as temporary:
    work = Path(temporary)
    app = work / "app"
    shutil.copytree(compiler / "examples/llvm" / fixture, app)
    source = app / f"{provider}.phs"
    original = source.read_text()
    if sys.argv[5:] == ["string-literal-reference"]:
        main = app / "main.phs"
        local_call = main.read_text()
        literal = r'"0123456789abcdef0123456789abcdef\0A"'
        main.write_text(local_call.replace("append_suffix($original)", f"append_suffix({literal})"))
    with subprocess.Popen([php, "-r", driver, compiler / "boot.php", app, facts, work / "ir"],
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as resident:
        def request():
            resident.stdin.write("build\n")
            resident.stdin.flush()
            return json.loads(resident.stdout.readline())

        def verify(prepared, rendered, objects, expected):
            status, stdout = expected
            report = request()
            assert (report["prepared"], report["reused"]) == (prepared, 2 - prepared), report
            assert sorted(Path(key).stem for key in report["rendered"]) == rendered, report
            modules = {Path(key).stem: Path(path) for key, path in report["modules"].items()}
            assert set(modules) == set(units), modules
            if not (work / "build.ninja").exists():
                def ninja_path(path):
                    return str(path).replace("$", "$$").replace(" ", "$ ")
                rules = [f"clang = {shlex.quote(clang)}", "rule compile", "  command = $clang -c $in -o $out",
                         "  description = compile $out", "rule link", "  command = $clang -stdlib=libc++ $in -o $out",
                         "  description = link $out"]
                rules.extend(f"build {name}.o: compile {ninja_path(path)}" for name, path in modules.items())
                rules.append(f"build app-bin: link main.o {provider}.o {ninja_path(runtime)}")
                (work / "build.ninja").write_text("\n".join(rules) + "\n")
            log = subprocess.check_output(["ninja", "app-bin"], cwd=work, text=True)
            compiled = sorted(name for name in modules if f"compile {name}.o" in log)
            assert compiled == objects and log.count("link app-bin") == bool(objects), log
            result = subprocess.run([work / "app-bin"], capture_output=True)
            assert (result.returncode, result.stdout, result.stderr) == (status, stdout, b""), result
            print(f"prepared={prepared} reused={2-prepared} modules={rendered} objects={compiled} "
                  f"links={int(bool(objects))} exit={status} stdout={stdout.hex()}")
            return modules

        def snapshot(modules):
            products = [*modules.values(), work / "main.o", work / f"{provider}.o", work / "app-bin"]
            return [(p.read_bytes(), p.stat().st_mtime_ns) for p in products]

        try:
            modules = verify(2, units, units, initial)
            verify(0, [], [], initial)
            if sys.argv[5:] == ["string-mode"]:
                caller_ir = modules["main"].read_bytes()
                caller_stamp = (work / "main.o").stat().st_mtime_ns
                source.write_text(original.replace("string $text", "string &$text"))
                by_reference = (0, (message + b":old") * 2)
                verify(2, units, [provider], by_reference)
                assert modules["main"].read_bytes() == caller_ir
                assert (work / "main.o").stat().st_mtime_ns == caller_stamp
                verify(0, [], [], by_reference)
            elif sys.argv[5:] == ["string-literal-reference"]:
                good = snapshot(modules)
                source.write_text(original.replace("string $text", "string &$text"))
                error = request()["error"]
                print(error)
                assert "main.phs:2:32: Reference argument requires stable variable storage: a named local or parameter" in error, error
                assert snapshot(modules) == good
                previous = subprocess.run([work / "app-bin"], capture_output=True)
                assert (previous.returncode, previous.stdout, previous.stderr) == (*initial, b"")
                main.write_text(local_call)
                repaired = (0, (message + b":old") * 2)
                verify(1, units, units, repaired)
                verify(0, [], [], repaired)
            elif sys.argv[5:] == ["signature"]:
                main = app / "main.phs"
                good = snapshot(modules)
                source.write_text(original.replace("int $amount)", "int $amount, int $fee)"))
                error = request()["error"]
                print(error)
                assert "main.phs" in error and "Argument count mismatch for function: price" in error, error
                assert snapshot(modules) == good
                previous = subprocess.run([work / "app-bin"], capture_output=True)
                assert (previous.returncode, previous.stdout, previous.stderr) == (17, b"", b"")
                main.write_text("return price(17, 3);\n")
                verify(1, units, units, initial)
                verify(0, [], [], initial)
                # Select the other incoming parameter and reverse the written argument order.
                source.write_text(source.read_text().replace("return $amount;", "return $fee;"))
                main.write_text("return price(fee: 3, amount: 17);\n")
                verify(2, units, [provider], (3, b""))
            else:
                recovered = initial
                if fixture == "cross_file_defaults":
                    source.write_text(original.replace("= 1.0", "= 2.0"))
                    verify(2, units, ["main"], (0, b"4"))
                    source.write_text(original)
                    verify(2, units, ["main"], initial)
                if fixture == "cross_file_parameter":
                    unchanged_ir = modules[provider].read_bytes()
                    unchanged_object = (work / "price.o").stat().st_mtime_ns
                    main = app / "main.phs"
                    main.write_text(main.read_text().replace("price(17)", "price(23)"))
                    recovered = (23, b"")
                    verify(1, ["main"], ["main"], recovered)
                    assert modules[provider].read_bytes() == unchanged_ir
                    assert (work / "price.o").stat().st_mtime_ns == unchanged_object
                caller = modules["main"].read_bytes()
                caller_object = (work / "main.o").stat().st_mtime_ns
                source.write_text(original.replace(before, after))
                verify(1, [provider], [provider], edited)
                assert modules["main"].read_bytes() == caller and (work / "main.o").stat().st_mtime_ns == caller_object
                source.write_text(source.read_text() + "\n")
                verify(1, [provider], [], edited)
                source.write_text("")
                assert "error" in request()
                previous = subprocess.run([work / "app-bin"], capture_output=True)
                assert (previous.returncode, previous.stdout) == edited
                source.write_text(original)
                verify(2, units, [provider], recovered)
            fresh = json.loads(subprocess.check_output([php, compiler / "main.php", "llvm", "project",
                                                        app, facts, work / "fresh"]))
            for key, path in fresh["modules"].items():
                assert Path(path).read_bytes() == modules[Path(key).stem].read_bytes()
        finally:
            resident.stdin.close()
    assert resident.returncode == 0
