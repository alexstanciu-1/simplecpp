"""Check how publishing a function body affects its caller under rustc incremental."""
import re
import hashlib


def compare(work, here, cc, verifier, run, oracle):
    original = (here / "provider.rs").read_text()
    # Only the scalar leaf changes. Invoice behavior must stay identical.
    changed = original.replace("|| c.replacement < 1", "|| c.replacement < 9", 1)
    assert changed != original
    new_output = oracle.replace(b"scalar 7\n", b"scalar -1\n").replace(b"dynamic 8 -1\n", b"dynamic -1 -1\n")
    observations = {}
    for mode in ("external", "imported"):
        directory = work / ("edit-" + mode)
        directory.mkdir()
        provider = directory / "provider.rs"
        library = directory / "libprovider.rlib"
        options = ["--cfg", "export_body"] if mode == "imported" else []
        records = {}
        for stage in ("initial", "edit", "repeat", "fresh"):
            if stage in ("initial", "edit"):
                provider.write_text(original if stage == "initial" else changed)
            cache = directory / ("fresh" if stage == "fresh" else "cache")
            common = [*cc, f"-Cincremental={cache}"]
            run([*common, provider, "--crate-type=rlib", *options, "-o", library])
            run([*common, "caller.rs", "--extern", f"provider={library}", "--out-dir", directory,
                 "--emit=link,llvm-ir,obj", f"-Clink-arg={work/'opaque.o'}"])
            ir = directory / "caller.ll"
            run([verifier, "-passes=verify", "-disable-output", ir])
            result = run([directory / "caller"])
            expected = oracle if stage == "initial" else new_output
            assert (result.stdout, result.stderr) == (expected, b""), (mode, stage, result)
            body = re.search(r"^define [^\n]*@dynamic_path\(.*?^}", ir.read_text(), re.M | re.S)[0]
            records[stage] = {"ir": body, "object": hashlib.sha256((directory / "caller.o").read_bytes()).hexdigest()}
        assert records["repeat"] == records["edit"], mode
        assert records["fresh"]["ir"] == records["edit"]["ir"], mode
        assert (records["initial"]["ir"] != records["edit"]["ir"]) == (mode == "imported")
        observations[mode] = records
    return observations
