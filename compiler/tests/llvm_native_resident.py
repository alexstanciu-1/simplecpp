"""Recover a persisted function partition and keep the last executable on native errors."""
from hashlib import sha256
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "tools/llvm"))
from native_build import build
from resident import NativeSession

unit = "sample/price.phs"
body = "func:price"
symbol = "sample_fn_" + body.encode().hex()
worker = Path(sys.argv[1]).resolve()

with tempfile.TemporaryDirectory(prefix="native resident ") as directory:
    ir = Path(directory)
    out = ir / "objects"
    (ir / ".llvm-state.lock").touch()
    source = ir / (sha256(unit.encode()).hexdigest() + ".ll")

    def publish(price, extra=""):
        source.write_text(f"define i64 @{symbol}() {{\n  ret i64 {price}\n}}\n"
                          "define i64 @sibling() {\n  ret i64 3\n}\n" + extra)
        entry = ir / (sha256(b"main").hexdigest() + ".ll")
        entry.write_text(f"declare i64 @{symbol}()\ndefine i32 @main() {{\n"
                         f"  %v = call i64 @{symbol}()\n  %r = trunc i64 %v to i32\n  ret i32 %r\n}}\n")
        state = dict(version=2, context="target", id=str(price), files={
            unit: dict(environment="", symbols={body:"int"}, bodies={body:str(price)}),
            "main":dict(environment="", symbols={}, bodies={})},
            ir={unit:sha256(source.read_bytes()).hexdigest(), "main":sha256(entry.read_bytes()).hexdigest()})
        encoded = json.dumps(state, separators=(",", ":")).replace("/", "\\/").encode()
        (ir / "llvm-state.json").write_text(json.dumps(dict(state=state, sha256=sha256(encoded).hexdigest())))

    def run(**options):
        return build(ir, out, [], "clang++-18", session=session, **options)

    session = NativeSession(2, worker)
    try:
        for price, count in [(5, 2), (6, 1), (7, 2), (8, 1)]:
            publish(price)
            result = run()
            assert result["resident_llvm"] and result["compiled_objects"] == count, result
            assert subprocess.run([out/"program"]).returncode == price
        session.close()
        session = NativeSession(2, worker)
        assert run()["compiled_objects"] == 0
        checkpoint = out / "native-state.json"
        saved = checkpoint.read_bytes()
        record = json.loads(saved)["state"]["objects"][unit + "\0" + "0"]
        obj = out / record["name"]
        data = obj.read_bytes()
        recorded = obj.stat()
        obj.write_bytes(bytes(len(data)))
        os.utime(obj, ns=(recorded.st_atime_ns, recorded.st_mtime_ns))
        assert run()["compiled_objects"] == 1 and obj.read_bytes() == data
        obj.unlink()
        assert run()["compiled_objects"] == 1
        for failure in ("IR digest", "compile", "link", "generation"):
            try:
                if failure == "IR digest":
                    source.write_bytes(source.read_bytes() + b"\n")
                    run()
                elif failure == "compile":
                    publish(9, "broken IR\n")
                    run()
                elif failure == "link":
                    publish(9)
                    run(link_flags=["-Wl,--scpp-invalid-option"])
                else:
                    run(expected_generation="obsolete")
            except (ValueError, RuntimeError, subprocess.CalledProcessError):
                pass
            else:
                raise AssertionError(failure)
            assert checkpoint.read_bytes() == saved
            assert subprocess.run([out/"program"]).returncode == 8
        publish(9)
        assert run()["compiled_objects"] == 1
        assert subprocess.run([out/"program"]).returncode == 9
        assert not run(flags=["-g"])["resident_llvm"]
    finally:
        session.close()
