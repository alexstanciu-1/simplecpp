"""Measure resident preparation and native work for a provider-only edit."""
import json
from pathlib import Path
import shlex
import shutil
import subprocess
import sys
import tempfile

php, clang, facts, runtime = sys.argv[1:]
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
    shutil.copytree(compiler / "examples/llvm/cross_file", app)
    source = app / "price.phs"
    original = source.read_text()
    with subprocess.Popen([php, "-r", driver, compiler / "boot.php", app, facts, work / "ir"],
                          stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as resident:
        def request():
            resident.stdin.write("build\n")
            resident.stdin.flush()
            return json.loads(resident.stdout.readline())

        def verify(prepared, rendered, objects, status):
            report = request()
            assert (report["prepared"], report["reused"]) == (prepared, 2 - prepared), report
            assert sorted(Path(key).stem for key in report["rendered"]) == rendered, report
            modules = {Path(key).stem: Path(path) for key, path in report["modules"].items()}
            assert set(modules) == {"main", "price"}, modules
            if not (work / "build.ninja").exists():
                def ninja_path(path):
                    return str(path).replace("$", "$$").replace(" ", "$ ")
                rules = [f"clang = {shlex.quote(clang)}", "rule compile", "  command = $clang -c $in -o $out",
                         "  description = compile $out", "rule link", "  command = $clang -stdlib=libc++ $in -o $out",
                         "  description = link $out"]
                rules.extend(f"build {name}.o: compile {ninja_path(path)}" for name, path in modules.items())
                rules.append(f"build app-bin: link main.o price.o {ninja_path(runtime)}")
                (work / "build.ninja").write_text("\n".join(rules) + "\n")
            log = subprocess.check_output(["ninja", "app-bin"], cwd=work, text=True)
            compiled = sorted(name for name in modules if f"compile {name}.o" in log)
            assert compiled == objects and log.count("link app-bin") == bool(objects), log
            result = subprocess.run([work / "app-bin"], capture_output=True)
            assert (result.returncode, result.stdout, result.stderr) == (status, b"", b""), result
            print(f"prepared={prepared} reused={2-prepared} modules={rendered} objects={compiled} "
                  f"links={int(bool(objects))} exit={status}")
            return modules

        try:
            modules = verify(2, ["main", "price"], ["main", "price"], 5)
            caller = modules["main"].read_bytes()
            caller_object = (work / "main.o").stat().st_mtime_ns
            verify(0, [], [], 5)
            source.write_text(original.replace("return 5;", "return 17;"))
            verify(1, ["price"], ["price"], 17)
            assert modules["main"].read_bytes() == caller and (work / "main.o").stat().st_mtime_ns == caller_object
            source.write_text(source.read_text() + "\n")
            verify(1, ["price"], [], 17)
            source.write_text("")
            assert "error" in request()
            assert subprocess.run([work / "app-bin"]).returncode == 17
            source.write_text(original)
            verify(2, ["main", "price"], ["price"], 5)
            fresh = json.loads(subprocess.check_output([php, compiler / "main.php", "llvm", "project",
                                                        app, facts, work / "fresh"]))
            for key, path in fresh["modules"].items():
                assert Path(path).read_bytes() == modules[Path(key).stem].read_bytes()
        finally:
            resident.stdin.close()
    assert resident.returncode == 0
