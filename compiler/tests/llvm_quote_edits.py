"""Drive one retained LLVM project and measure Ninja's actual compile/link work."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import signal
import shlex
import shutil
import subprocess
import tempfile
import time

from quote_layout import stay_layout_objects

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser()
parser.add_argument("sample", type=Path)
parser.add_argument("--build", type=Path, default=root / "build/clang")
parser.add_argument("--php", default="php")
parser.add_argument("--clang", default="clang++")
parser.add_argument("--smoke", action="store_true", help="Only cold, unchanged and shared-body revisions")
args = parser.parse_args()
facts = args.build.resolve() / "native-layout/facts.json"
archive = args.build.resolve() / "libscpp_runtime.a"


batch = "filesystem" in json.loads((args.sample / "module.json").read_text())["dependencies"]["runtime"]["modules"]
archives = ([args.build.resolve() / "libscpp_filesystem.a"] if batch else []) + [archive]


def output(executable, prices, discount, weekend_b_adjustment=0):
    runs = []
    for argv, delta in [((), 0), (("discounted",), discount)]:
        expected = f"A {prices[0]-delta}\nB {prices[1]-delta}\nC {prices[2]}\n".encode()
        with tempfile.TemporaryDirectory() as isolated:
            result = subprocess.run([executable, *argv], cwd=isolated, capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b""), result
        runs.append(result.stdout.hex())
    if batch:
        with tempfile.TemporaryDirectory() as isolated:
            directory = Path(isolated)
            weekend = subprocess.run([executable, "weekend"], cwd=directory, capture_output=True)
            totals = f"A {24330 + prices[0]-12000}\nB {18650 + prices[1]-9000 + weekend_b_adjustment}\nC {2*prices[2]}\n".encode()
            assert (weekend.returncode, weekend.stdout, weekend.stderr) == (0, totals, b""), weekend
            assert subprocess.run([executable, "unknown"], cwd=directory, capture_output=True).returncode == 2
            requests = directory / "requests"
            requests.mkdir()
            (requests / "01-member").write_text("discounted\n")
            (requests / "02-invalid").write_text("unknown")
            def run():
                return subprocess.run([executable], cwd=directory, capture_output=True)
            assert run().returncode == 2
            assert sorted(directory.iterdir()) == [requests]
            (requests / "02-invalid").unlink()
            (requests / "03-standard").write_text("standard")
            (requests / "ignored-dir").mkdir()
            result = run()
            assert (result.returncode, result.stdout, result.stderr) == (0, b"", b""), result
            reports = directory / "reports"
            assert {p.name: p.read_bytes().hex() for p in reports.iterdir()} == {
                "01-member": runs[1], "03-standard": runs[0]}
            assert run().returncode == 1
    return runs


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def edit(path, old, new):
    source = path.read_text()
    assert source.count(old) == 1, (path, old)
    temporary = path.with_suffix(".tmp")
    temporary.write_text(source.replace(old, new))
    os.replace(temporary, path)


with tempfile.TemporaryDirectory() as temp:
    work = Path(temp)
    app = work / "app"
    shutil.copytree(args.sample, app)
    prices = [12000, 9000, 8000]
    discount = 500
    all_bodies = set()
    hashes = {}
    revision = 0
    exe = work / "quotes"
    driver = [args.php, root / "compiler/main.php", "llvm", "resident", app, facts, work / "ir"]
    with subprocess.Popen(driver, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as resident:
        def request():
            resident.stdin.write("build\n")
            resident.stdin.flush()
            report = json.loads(resident.stdout.readline())
            assert report["pid"] == resident.pid
            return report

        def verify(label, objects=None, weekend_b_adjustment=0):
            global revision
            revision += 1
            start = time.perf_counter()
            report = request()
            assert "error" not in report, report
            modules = {Path(key).stem: Path(path) for key, path in report["modules"].items()}
            rendered = sorted(Path(key).stem for key in report["rendered"])
            if label == "cold":
                all_bodies.update(report["bodies"])
                def ninja_path(path):
                    return str(path).replace("$", "$$").replace(" ", "$ ")
                rules = ["rule compile", f"  command = {shlex.quote(args.clang)} -w -c $in -o $out",
                         "  description = compile $out", "rule link",
                         f"  command = {shlex.quote(args.clang)} -stdlib=libc++ $in -o $out",
                         "  description = link $out"]
                rules.extend(f"build {unit}.o: compile {ninja_path(path)}" for unit, path in modules.items())
                rules.append("build quotes: link " + " ".join(f"{unit}.o" for unit in modules) + " " + " ".join(map(ninja_path, archives)))
                (work / "build.ninja").write_text("\n".join(rules) + "\n")
                objects = set(modules)
            current = {unit: sha(path) for unit, path in modules.items()}
            changed = sorted(unit for unit, digest in current.items() if hashes.get(unit) != digest)
            log = subprocess.check_output(["ninja", "quotes"], cwd=work, text=True)
            compiled = sorted(unit for unit in modules if f"compile {unit}.o" in log)
            links = log.count("link quotes")
            elapsed = round(1000 * (time.perf_counter()-start), 2)
            prepared = sorted(report["bodies"])
            reused = sorted(all_bodies - set(prepared))
            row = dict(edit=label, revision=revision, pid=resident.pid, observed=report["revision"], published=report["published_ir_revision"], prepared=prepared, reused=reused,
                       rendered=rendered, changed=changed, objects=compiled, links=links, elapsed_ms=elapsed,
                       stdout_hex=output(exe, prices, discount, weekend_b_adjustment), exit=0)
            print(json.dumps(row), flush=True)
            assert len(prepared) == report["prepared"] and len(reused) == report["reused"], report
            assert compiled == changed == sorted(objects) and links == bool(compiled), row
            if label == "unchanged":
                assert not prepared and not rendered
            hashes.update(current)
            return modules

        try:
            verify("cold")
            verify("unchanged", [])
            tariff = app / "tariff.phs"
            edit(tariff, "$discount int = 500", "$discount int = 600")
            discount = 600
            modules = verify("shared-body", ["tariff"])
            if not args.smoke:
                edit(tariff, "function discounted", "\nfunction discounted")
                verify("whitespace", [])
                edit(app / "provider_c.phs", "= 8000;", "= 8100;")
                prices[2] = 8100
                verify("independent-body", ["provider_c"])
                edit(app / "fees.phs", "= 100;", "= 105;")
                prices[:2] = [12005, 9005]
                verify("constant", ["provider_a", "provider_b"])
                if batch:
                    garden = app / "garden.phs"
                    rate = "$hotel->shoulderSeasonPremiumCents = 0;"
                    raised = "$hotel->shoulderSeasonPremiumCents = 10;"
                    edit(garden, rate, raised)
                    verify("garden-terrace-premium", ["garden"], weekend_b_adjustment=20)
                    edit(garden, raised, rate)
                    verify("restore-garden-premium", ["garden"])
                    booking = app / "booking.phs"
                    edit(booking, "public int $season = 0;", "public string $currency = \"USD\";\n    public int $season = 0;")
                    verify("record-layout", stay_layout_objects())
                previous = sha(exe)
                parameter = "$member" if batch else "$argc"
                edit(tariff, f"int {parameter})", f"int {parameter}, int $extra)")
                failed = request()
                revision += 1
                assert all(unit in failed["error"] for unit in ["provider_a", "provider_b"]), failed
                assert sha(exe) == previous
                assert {unit: sha(path) for unit, path in modules.items()} == hashes
                assert failed["published_ir_revision"] < failed["revision"]
                assert all("Argument count mismatch" in line for line in failed["error"].splitlines())
                print(json.dumps(dict(edit="invalid-signature", revision=revision, runnable=revision-1,
                                      prepared_before_error=failed["bodies"], objects=[], links=0, diagnostic=failed["error"], observed=failed["revision"], published=failed["published_ir_revision"], last_executable=previous,
                                      stdout_hex=output(exe, prices, discount))), flush=True)
                for unit in ["provider_a", "provider_b"]:
                    arg = "$stay->member" if batch else "$argc"
                    edit(app / f"{unit}.phs", f", {arg});", f", {arg}, 0);")
                modules = verify("repair", ["provider_a", "provider_b", "tariff"])
                clean = work / "clean"
                subprocess.run([args.php, root / "compiler/main.php", "llvm", "project", app, facts, clean],
                               check=True, stdout=subprocess.DEVNULL)
                for path in modules.values():
                    assert path.read_bytes() == (clean / path.name).read_bytes()
                fresh = work / "fresh"
                subprocess.run([args.clang, "-w", "-stdlib=libc++", *clean.glob("*.ll"), *archives, "-o", fresh], check=True)
                output(fresh, prices, discount)
                cpp = work / "cpp"
                subprocess.run([args.php, root / "compiler/main.php", "project", app, facts, cpp], check=True, stdout=subprocess.DEVNULL)
                bundle = json.loads((cpp / "manifest.json").read_text())
                native = work / "cpp-quotes"
                subprocess.run([args.clang, "-std=c++23", "-stdlib=libc++", "-I", root / "runtime/generated/public",
                                *(cpp / unit for unit in bundle["translation_units"]), *bundle["link_inputs"], "-o", native], check=True)
                output(native, prices, discount)
                print(json.dumps({"fresh_ir_matches": len(modules), "cpp_parity": True}), flush=True)
        finally:
            resident.stdin.close()

    if not args.smoke:
        # Keep the watch process alive across an editor rename and an explicit full source rescan.
        watch_dir = work / "watch"
        watch = [args.php, root / "compiler/main.php", "llvm", "watch", app, facts, watch_dir]
        with subprocess.Popen(watch, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as host:
            def event():
                import selectors
                with selectors.DefaultSelector() as selector:
                    selector.register(host.stdout, selectors.EVENT_READ)
                    assert selector.select(10), "the LLVM observer did not report the edit"
                data = json.loads(host.stdout.readline())
                assert data["pid"] == host.pid and "error" not in data, data
                return data

            try:
                first = event()
                edit(tariff, "$discount int = 600", "$discount int = 625")
                second = event()
                assert second["revision"] == first["revision"] + 1 and second["rendered"] == [
                    key for key in first["modules"] if Path(key).stem == "tariff"], second
                host.stdin.write("rescan\n")
                host.stdin.flush()
                last = event()
                assert last["revision"] == second["revision"] and last["rendered"] == [], last
                # Hold the observer through an in-place, same-size save with a preserved modification time.
                # Queue rescan before it can poll. This revision must reach IR without a file event.
                host.send_signal(signal.SIGSTOP)
                os.waitpid(host.pid, os.WUNTRACED)
                try:
                    stamp = tariff.stat()
                    contents = tariff.read_text()
                    assert contents.count("$discount int = 625") == 1
                    tariff.write_text(contents.replace("$discount int = 625", "$discount int = 650"))
                    os.utime(tariff, ns=(stamp.st_atime_ns, stamp.st_mtime_ns))
                    host.stdin.write("rescan\n")
                    host.stdin.flush()
                finally:
                    host.send_signal(signal.SIGCONT)
                recovered = event()
                assert recovered["revision"] == last["revision"] + 1 and recovered["trigger"] == "rescan", recovered
                assert recovered["rendered"] == second["rendered"]
                observed = work / "observed"
                subprocess.run([args.clang, "-w", "-stdlib=libc++", *recovered["modules"].values(), *archives, "-o", observed], check=True)
                observed_bytes = output(observed, prices, 650)
                print(json.dumps(dict(edit="observed-atomic-save-and-rescan", pid=host.pid, atomic_revision=second["revision"], revision=recovered["revision"],
                                      published=recovered["published_ir_revision"], stdout_hex=observed_bytes)), flush=True)
            finally:
                host.stdin.close()
