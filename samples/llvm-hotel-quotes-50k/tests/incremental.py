"""Hotel application acceptance matrix. All edits, generations and executables live in temporary directories."""
import argparse
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

sample = Path(__file__).resolve().parents[1]
root = sample.parents[1]
sys.path.insert(0, str(root / "compiler/tools/llvm"))
from native_build import build, digest
sys.path.insert(0, str(root / "compiler/tests"))
from quote_layout import stay_layout_objects

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--php", default="php")
parser.add_argument("--clang", default="clang++")
parser.add_argument("--build", type=Path, default=root / "build/clang")
parser.add_argument("--mode", choices=["all", "resident", "restart"], default="all")
options = parser.parse_args()
build_dir = options.build.resolve()
archives = [build_dir / f"libscpp_{name}.a" for name in ("filesystem", "runtime")]
cli = [options.php, root / "compiler/main.php", "llvm"]
facts = build_dir / "native-layout/facts.json"


def rewrite(path, old, new):
    text = path.read_text()
    assert text.count(old) == 1, (path, old)
    temporary = path.with_suffix(".tmp")
    temporary.write_text(text.replace(old, new))
    os.replace(temporary, path)


def suite(work, mode):
    app = work / "app"
    shutil.copytree(sample, app)
    ir, native = work / "ir", work / "native"
    host = None
    target = work / "facts.json"
    shutil.copyfile(facts, target)
    fee_delta = 0
    price = 8000
    checkpoint = ir / "llvm-state.json"

    def stop():
        nonlocal host
        if host is not None:
            host.stdin.close()
            assert host.wait(timeout=10) == 0
            host = None

    def request():
        nonlocal host
        if mode == "restart":
            stop()
        if host is None:
            host = subprocess.Popen([*cli, "resident", app, target, ir], stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
        host.stdin.write("build\n")
        host.stdin.flush()
        result = json.loads(host.stdout.readline())
        assert result["pid"] == host.pid
        return result

    def run_program():
        result = subprocess.run([native / "program"], cwd=work, capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, f"A {12000+fee_delta}\nB {9000+fee_delta}\nC {price}\n".encode(), b""), result

    def verify(label, objects, *, linked=None, delta=None, prepared=None):
        report = request()
        assert "error" not in report, (label, report)
        # Compare every live module after every successful revision against an independent empty build.
        with tempfile.TemporaryDirectory(dir=work) as fresh:
            clean = json.loads(subprocess.check_output([*cli, "project", app, target, fresh]))
            assert report["modules"].keys() == clean["modules"].keys(), label
            for key, path in report["modules"].items():
                assert Path(path).read_bytes() == Path(clean["modules"][key]).read_bytes(), (label, key)
        assert set(ir.glob("*.ll")) == {Path(p) for p in report["modules"].values()}, label
        if delta:
            for kind, change, ids in delta:
                assert set(report["changes"][kind][change]) == set(ids), (label, kind, report["changes"][kind])
        if prepared is not None:
            assert report["prepared"] == prepared, (label, report["bodies"])
        result = build(ir, native, archives, options.clang)
        actual = {Path(p).stem for p in result["objects"]}
        if objects is None:
            objects = {Path(k).stem for k in report["modules"]}
        assert actual == set(objects), (label, actual, objects)
        assert result["linked"] == (bool(objects) if linked is None else linked), (label, result)
        run_program()
        print(f"{mode:8} {label:27} prepared={report['prepared']:3} objects={len(actual):2} link={int(result['linked'])}", flush=True)
        return report

    def reject(label, error):
        previous = [digest(p) for p in (checkpoint, native / "native-state.json", native / "program")]
        before = {p: digest(p) for p in ir.glob("*.ll")}
        report = request()
        assert error.lower() in report.get("error", "").lower(), (label, report)
        assert previous == [digest(p) for p in (checkpoint, native / "native-state.json", native / "program")]
        assert before == {p: digest(p) for p in ir.glob("*.ll")}
        run_program()

    config = app / "module.json"

    def select(remove=(), add=()):
        contents = json.loads(config.read_text())
        for name in remove:
            del contents["sources"][name]
        for name in add:
            contents["sources"][name] = "php"
        config.write_text(json.dumps(contents))

    try:
        verify("cold", None)
        first = digest(checkpoint)
        unchanged = verify("unchanged", [], prepared=0)
        if mode == "restart":
            assert unchanged["parsed"] is False
        assert digest(checkpoint) == first
        supplier = app / "provider_c.phs"
        key = "hotel-quotes/provider_c.phs"
        saved = supplier.stat()
        rewrite(supplier, "= 8000;", "= 8200;")
        os.utime(supplier, ns=(saved.st_atime_ns, saved.st_mtime_ns))
        price = 8200
        verify("same-size editor save", ["provider_c"], prepared=1, delta=[
            ("files", "changed", [key]), ("bodies", "changed", [key+"#func:quote_c"]), ("symbols", "changed", [])])
        rewrite(supplier, "function quote_c", "\nfunction quote_c")
        verify("whitespace", [], delta=[("files", "changed", [key]), ("bodies", "changed", []), ("symbols", "changed", [])])
        name = "inventory_test.phs"
        unit = "hotel-quotes/" + name
        extra = app / name
        extra.write_text("function available_rooms(): int { return 12; }\n")
        select(add=[name])
        member = unit + "#func:available_rooms"
        verify("add unit and declaration", ["inventory_test"], delta=[("files", "added", [unit]),
               ("symbols", "added", [member]), ("bodies", "added", [member])])
        rewrite(supplier, "= 8200;", "= 8200 + available_rooms();")
        price += 12
        verify("add consumer dependency", ["provider_c"])
        rewrite(extra, "return 12", "return 14")
        price += 2
        verify("used provider body", ["inventory_test"], prepared=1)
        rewrite(extra, "available_rooms()", "available_rooms(int $floor)")
        reject("invalid signature", "argument count")
        rewrite(supplier, "available_rooms()", "available_rooms(1)")
        verify("repair signature", ["provider_c", "inventory_test"])
        duplicate = "duplicate.phs"
        (app / duplicate).write_text(extra.read_text())
        select(add=[duplicate])
        reject("duplicate declaration", "duplicate")
        select(remove=[duplicate])
        verify("repair duplicate", [])
        select(remove=[name])
        reject("missing provider", "available_rooms")
        moved = "availability.phs"
        extra.rename(app / moved)
        select(add=[moved])
        verify("move declaration", ["availability"], delta=[("files", "added", ["hotel-quotes/"+moved]),
               ("files", "removed", [unit]), ("symbols", "removed", [member]), ("bodies", "removed", [member])])
        rewrite(supplier, "= 8200 + available_rooms(1);", "= 8214;")
        verify("remove consumer dependency", ["provider_c"])
        select(remove=[moved])
        verify("remove last unit", [], linked=True)
        fee = app / "fees.phs"
        rewrite(fee, "= 100;", "= 117;")
        fee_delta = 17
        verify("constant fan-out", ["provider_a", "provider_b"], delta=[
            ("symbols", "changed", ["hotel-quotes/fees.phs#const:STANDARD_FEE"]), ("bodies", "changed", [])])
        booking = app / "booking.phs"
        rewrite(booking, "public int $season", 'public string $currency = "USD";\n    public int $season')
        verify("record layout", stay_layout_objects(), delta=[("symbols", "added", ["hotel-quotes/booking.phs#class:Stay::$currency"])])
        rewrite(fee, "= 117;", "= 100;")
        rewrite(supplier, "= 8214;", "= 8100;")
        fee_delta, price = 0, 8100
        verify("batched independent edits", ["provider_a", "provider_b", "provider_c"])
        target.write_text(target.read_text() + "\n")
        verify("target fingerprint", [], prepared=137)
        restore_config = config.read_text()
        disabled = json.loads(restore_config)
        disabled["general_api"] = False
        config.write_text(json.dumps(disabled))
        reject("remove API visibility", "cli_arguments")
        config.write_text(restore_config)
        verify("restore API visibility", [])

        # Switch the selected executable entry and move its body in the same revision.
        config_data = json.loads(config.read_text())
        config_data["entry"] = "run.phs"
        config_data["sources"]["run.phs"] = config_data["sources"].pop("main.phs")
        config.write_text(json.dumps(config_data))
        (app / "main.phs").rename(app / "run.phs")
        verify("entry selection", ["run"])
        original = supplier.read_text()
        supplier.write_text(original + "function alternate(): int { return 7; }\n")
        verify("add symbol within unit", ["provider_c"], delta=[("symbols", "added", [key+"#func:alternate"]),
               ("bodies", "added", [key+"#func:alternate"])])
        supplier.write_text(original)
        verify("remove symbol within unit", ["provider_c"], delta=[("symbols", "removed", [key+"#func:alternate"])])
        supplier.write_text(original.replace("return $nightly", "return ("))
        reject("parse failure", "expected")
        supplier.write_text(original)
        verify("restore valid syntax", [])
        report = verify("warm before damage", [])
        module = Path(report["modules"][key])
        module.write_bytes(b"corrupt")
        verify("corrupt IR", [])
        module.unlink()
        verify("missing IR", [])
        obj = native / (hashlib.sha256(key.encode()).hexdigest()+".o")
        obj.write_bytes(b"bad object")
        verify("corrupt object", ["provider_c"], linked=False)
        obj.unlink()
        verify("missing object", ["provider_c"], linked=False)
        (native / "program").unlink()
        verify("missing executable", [], linked=True)
        (native / "program").write_bytes(b"damaged executable")
        verify("corrupt executable", [], linked=True)
        changed_flags = build(ir, native, archives, options.clang, flags=["-O1"])
        assert len(changed_flags["objects"]) == len(report["modules"])
        run_program()
        verify("restore compile flags", None)
        changed_link = build(ir, native, archives, options.clang, link_flags=["-Wl,--as-needed"])
        assert not changed_link["objects"] and changed_link["linked"]
        verify("restore link flags", [], linked=True)
        # A change in archive bytes affects the link even when every application object is identical.
        copied = [work / a.name for a in archives]
        for src, dst in zip(archives, copied):
            shutil.copyfile(src, dst)
        build(ir, native, copied, options.clang)
        member = work / "build-note.txt"
        member.write_text("test revision")
        subprocess.run(["ar", "r", copied[0], member], check=True)
        changed_archive = build(ir, native, copied, options.clang)
        assert not changed_archive["objects"] and changed_archive["linked"]
        run_program()
        verify("restore library inputs", [], linked=True)
        exe = digest(native / "program")
        saved_native = digest(native / "native-state.json")
        try:
            build(ir, native, archives, options.clang, flags=["-fscpp-invalid-option"], jobs=1)
        except subprocess.CalledProcessError:
            pass
        else:
            raise AssertionError("invalid compile succeeded")
        assert digest(native / "native-state.json") == saved_native and digest(native / "program") == exe

        try:
            build(ir, native, archives, options.clang, link_flags=["-Wl,--scpp-test-invalid-option"])
        except subprocess.CalledProcessError:
            pass
        else:
            raise AssertionError("invalid link succeeded")
        assert digest(native / "program") == exe
        verify("recover failed link", [])
        checkpoint.write_text("{truncated")
        verify("recover damaged JSON", [])
        (native / "native-state.json").write_text("null")
        verify("recover native JSON", None, linked=True)
        # One-shot builds share the resident's publication lock and checkpoint format.
        command = [*cli, "project", app, target, ir]
        with ThreadPoolExecutor(max_workers=2) as pool:
            responses = [json.loads(data) for data in pool.map(subprocess.check_output, [command, command])]
        assert all(r["prepared"] == 0 and not r["rendered"] for r in responses), responses
        assert responses[0]["state_id"] == responses[1]["state_id"]
        # A foreign successful edit must invalidate any in-memory baseline of the older resident.
        rewrite(supplier, "= 8100;", "= 8101;")
        price = 8101
        foreign = json.loads(subprocess.check_output(command))
        assert foreign["prepared"] == 1
        verify("adopt foreign checkpoint", ["provider_c"], prepared=0)
        stop()
        verify("resume after recovery", [], prepared=0)
    finally:
        stop()


if options.mode == "all":
    subprocess.run([sys.executable, root / "compiler/tests/llvm_quote_edits.py", sample,
                    "--build", build_dir, "--clang", options.clang, "--php", options.php], check=True)
for mode in (["resident", "restart"] if options.mode == "all" else [options.mode]):
    with tempfile.TemporaryDirectory(prefix="hotel-incremental-") as directory:
        suite(Path(directory), mode)
