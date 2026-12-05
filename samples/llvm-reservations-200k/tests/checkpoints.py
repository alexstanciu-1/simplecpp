"""Reproduce the Stage 2 scale and edit measurements in isolated project copies on dev002."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile
import threading
from time import perf_counter

sample = Path(__file__).resolve().parents[1]
repo = sample.parents[1]
driver = repo / "compiler/tools/llvm/native_build.py"
facts = repo / "build/clang/native-layout/facts.json"
archive = repo / "build/clang/libscpp_runtime.a"
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--size", type=int, nargs="+", default=[50000, 100000, 200000])
parser.add_argument("--php", default="php")
parser.add_argument("--clang", default="clang++")
parser.add_argument("--output", type=Path, required=True)
args = parser.parse_args()
cli = [args.php, repo / "compiler/main.php"]
rows = []


def checkpoint(app, target):
    metadata = json.loads((sample / "module.json").read_bytes())
    base = [k for k in metadata["sources"] if not k.startswith("suppliers/")]
    suppliers = []
    lines = (sample / "catalog.phs").read_text().splitlines(keepends=True)
    total = sum((sample / k).stat().st_size for k in base if k != "catalog.phs")
    for path in metadata["sources"]:
        if not path.startswith("suppliers/"):
            continue
        suppliers.append(path)
        total += (sample / path).stat().st_size
        included = {Path(p).stem for p in suppliers}
        catalog = "".join(line for line in lines if "_rooms();" not in line or
                          any(f"return {s}_rooms();" in line for s in included | {"harbor"}))
        if total + len(catalog.encode()) >= target:
            break
    metadata["sources"] = {k: "php" for k in base + suppliers}
    for path in metadata["sources"]:
        dest = app / path
        dest.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(sample / path, dest)
    (app / "catalog.phs").write_text(catalog)
    (app / "module.json").write_text(json.dumps(metadata))
    return sum((app/k).stat().st_size for k in metadata["sources"])


def replace(app, path, old, new, count=1):
    p = app/path
    text = p.read_text()
    assert text.count(old) == count, (path, old)
    p.write_text(text.replace(old, new))


def scenarios(exe, rate=9800, refund_fee=0):
    expected = (f"quote {2*rate+250}\nbooked R1\nsold out\nchanged {3*rate+250}\n"
                f"refund {3*rate-refund_fee}\nbooked R2\navailable 0\n")
    for argv, status, output in [
        ([], 0, expected),
        (["harbor", "harbor-double", "cancel", "quote"], 0,
         f"no active reservation\nquote {2*rate+250}\navailable 1\n"),
        (["airport_lodge", "single", "quote", "book", "change", "change", "cancel"], 0,
         f"quote 16710\nbooked R1\nchanged 25010\nchanged 32990\nrefund {32880-refund_fee}\navailable 4\n"),
        (["airport_inn", "single", "invoice"], 0, "Accommodation 15200\nService 80\nPackage 900\navailable 5\n"),
        (["airport_suites", "studio", "quote"], 0, "quote 26850\navailable 3\n"),
        (["airport_retreat", "studio", "quote"], 0, "quote 23320\navailable 4\n"),
        (["harbor", "missing", "book"], 2, "unknown room\n"),
    ]:
        result = subprocess.run([exe, *argv], capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (status, output.encode(), b""), (argv, result, output)


def cpp_oracle(app, folder):
    subprocess.run([*cli, "project", app, facts, folder], stdout=subprocess.DEVNULL, check=True)
    manifest = json.loads((folder/"manifest.json").read_bytes())
    def compile_unit(path):
        obj = (folder/path).with_suffix(".o")
        subprocess.run([args.clang, "-std=c++23", "-stdlib=libc++", "-I", repo/"runtime/generated/public",
                        "-c", folder/path, "-o", obj], check=True)
        return obj
    with ThreadPoolExecutor(max_workers=4) as pool:
        objs = list(pool.map(compile_unit, manifest["translation_units"]))
    exe = folder/"booking"
    subprocess.run([args.clang, "-stdlib=libc++", *objs, *manifest["link_inputs"], "-o", exe], check=True)
    scenarios(exe)


class PeakRSS:
    """Sample combined RSS of our child processes (PHP, native driver and its toolchain) on Linux."""
    def __init__(self):
        self.peak = 0
        self.done = threading.Event()
        self.thread = threading.Thread(target=self.sample)
    def sample(self):
        while not self.done.is_set():
            pending = [os.getpid()]
            seen = set(pending)
            rss = 0
            while pending:
                pid = pending.pop()
                try:
                    if pid != os.getpid():
                        rss += int(Path(f"/proc/{pid}/statm").read_text().split()[1]) * os.sysconf("SC_PAGE_SIZE")
                    for path in Path(f"/proc/{pid}/task").glob("*/children"):
                        children = set(map(int, path.read_text().split())) - seen
                        seen.update(children)
                        pending.extend(children)
                except (FileNotFoundError, ProcessLookupError):
                    pass
            self.peak = max(self.peak, rss)
            self.done.wait(.005)
    def __enter__(self):
        self.thread.start()
        return self
    def __exit__(self, *exc):
        self.done.set()
        self.thread.join()


def native(ir, out):
    return json.loads(subprocess.check_output([sys.executable, driver, ir, out, archive, "--clang", args.clang]))


def matrix(app, work, mode, size):
    ir, output = work/"ir", work/"native"
    host = None
    if mode == "resident":
        host = subprocess.Popen([*cli, "llvm", "resident", app, facts, ir], text=True,
                                stdin=subprocess.PIPE, stdout=subprocess.PIPE)
    def request():
        if host is None:
            result = subprocess.run([*cli, "llvm", "project", app, facts, ir], capture_output=True, text=True)
            return json.loads(result.stdout) if result.returncode == 0 else {"error": result.stderr}
        host.stdin.write("build\n")
        host.stdin.flush()
        return json.loads(host.stdout.readline())
    rate, fee = 9800, 0
    try:
        for edit in ["cold", "noop", "supplier", "refund", "layout", "signature-error", "signature-fixed", "enum"]:
            if edit == "supplier":
                replace(app,"harbor.phs","= 9800;", "= 9900;")
                rate = 9900
            elif edit == "refund":
                replace(app,"inventory.phs","Deposit: return $booking->price->room;", "Deposit: return $booking->price->room - 30;")
                fee = 30
            elif edit == "layout":
                replace(app,"model.phs","struct Stay {", "struct Stay {\n    public int $arrivalDay = 1;")
            elif edit == "signature-error":
                replace(app,"inventory.phs","refund(Reservation $booking)", "refund(Reservation $booking, int $withheld)")
                replace(app,"inventory.phs","$booking->price->room - 30;", "$booking->price->room - 30 - $withheld;")
            elif edit == "signature-fixed":
                replace(app,"desk.phs","$desk->refund($booking)", "$desk->refund($booking, 10)")
                fee += 10
            elif edit == "enum":
                replace(app,"model.phs","Deposit = 2;", "Deposit = 8;")
            with PeakRSS() as memory:
                start = perf_counter()
                report = request()
                if edit == "signature-error":
                    diagnostic = report.get("error", "").lower()
                    assert "argument" in diagnostic and "refund" in diagnostic, report
                    assert (ir/"llvm-state.json").read_bytes() == previous_state
                    scenarios(output/"program", rate, fee)
                    assert (output/"native-state.json").read_bytes() == previous_native
                    rows.append(dict(size=size, mode=mode, edit=edit, diagnostic=report["error"].replace(str(app), "<project>"),
                                     wall_ms=(perf_counter()-start)*1000, linked=False, objects=[]))
                    continue
                assert "error" not in report, report
                built = native(ir, output)
                elapsed = (perf_counter()-start)*1000
            previous_state = (ir/"llvm-state.json").read_bytes()
            previous_native = (output/"native-state.json").read_bytes()
            state = json.loads(previous_state)["state"]
            scenarios(output/"program", rate, fee)
            actual = set(built["objects"])
            expected = {"cold": set(report["modules"]), "noop": set(),
                        "supplier": {"reservations/harbor.phs"}, "refund": {"reservations/inventory.phs"},
                        "layout": {"reservations/model.phs"},
                        "signature-fixed": {"reservations/desk.phs", "reservations/inventory.phs"}}.get(edit)
            if edit == "layout" and os.environ.get("SCPP_LLVM_BACKEND") == "fresh":
                # These units embed Stay directly or through Reservation and its collection operations.
                expected = {"reservations/" + name + ".phs" for name in
                            ("model", "desk", "tariff", "inventory", "main", "invoice")}
            if edit == "enum":
                expected = {unit for unit in report["modules"] if "CancellationPolicy::Deposit" in
                            (app/unit.partition("/")[2]).read_text()}
            if edit == "enum":
                embedded = {unit for unit, cases in state["embedded_enum_cases"].items() if "class:CancellationPolicy::Deposit" in cases}
                assert embedded == expected, (expected, embedded)
            if edit == "refund":
                assert report["changes"]["symbols"]["changed"] == [], report
            assert actual == expected and built["linked"] == bool(actual), (edit, expected ^ actual, built)
            with tempfile.TemporaryDirectory(dir=work) as fresh:
                fresh = Path(fresh)
                oracle = json.loads(subprocess.check_output([*cli, "llvm", "project", app, facts, fresh/"ir"]))
                assert report["modules"].keys() == oracle["modules"].keys()
                for unit, name in report["modules"].items():
                    assert Path(name).read_bytes() == Path(oracle["modules"][unit]).read_bytes(), (edit, unit)
                scenarios(native(fresh/"ir", fresh/"native")["executable"], rate, fee)
            fanout = {}
            for watches in state["dependencies"].values():
                for symbol in set(watches):
                    fanout[symbol] = fanout.get(symbol, 0) + 1
            rows.append(dict(size=size,mode=mode,edit=edit,source_units=len(state["files"]),
                             bodies=sum(len(f["bodies"]) for f in state["files"].values()),
                             max_symbol_fanout=max(fanout.values(),default=0), prepared=report["prepared"],
                             emitted=len(report["rendered"]), objects=sorted(actual), linked=built["linked"],
                             frontend_ms=report["frontend_ms"], prepare_ms=report["prepare_ms"], emit_ms=report["emit_ms"],
                             compile_ms=built["compile_ms"],link_ms=built["link_ms"],peak_compile_jobs=built["peak_compile_jobs"],
                             wall_ms=elapsed,peak_rss_mib=memory.peak/1048576))
            args.output.write_text(json.dumps(rows, indent=2)+"\n")
            print(mode, size, edit, len(actual), round(elapsed), flush=True)
    finally:
        if host:
            host.stdin.close()
            assert host.wait() == 0


for target in args.size:
    with tempfile.TemporaryDirectory() as root:
        work = Path(root)
        for mode in ["resident", "restart"]:
            folder = work/mode
            app = folder/"app"
            size = checkpoint(app, target)
            if mode == "resident":
                cpp_oracle(app, work/"cpp")
            matrix(app, folder, mode, size)
