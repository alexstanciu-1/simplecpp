"""Qualify the installed Runtime 2 filesystem snapshot result."""

import argparse
import errno
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile


HERE = Path(__file__).resolve().parent
PHP = os.getenv("PHP", "php8.5")
GRANT = {"runtime": {"modules": ["filesystem"]}}
mtime = 1000000000
open_mark = f"O:{os.O_CLOEXEC | os.O_NOFOLLOW | os.O_NONBLOCK:x}"
initial = ["L1"]
opened = [*initial, open_mark, "F1"]
valid = [*opened, "R1:5", "R2:1", "F2", "L2", "C"]
name = "snapshot"

def file(path, data, time_ns=mtime * 10**9):
    path.write_bytes(data)
    os.utime(path, ns=(time_ns, time_ns))

def run_snapshot(program, *, path=name, expected_time=mtime, size=4, setup=None,
                 args=(), scenario="", fail_cleanup=False, phase=0, ordinal=1, initial_bytes=b"a\0bc"):
    with tempfile.TemporaryDirectory() as work_dir:
        work = Path(work_dir)
        file(work / name, initial_bytes)
        if setup:
            setup(work)
        run = subprocess.run([program, path, str(expected_time), str(size), *args],
                             cwd=work, capture_output=True, timeout=5,
                             env=dict(os.environ, SNAPSHOT_PATH=path, SNAPSHOT_SCENARIO=scenario,
                                      SNAPSHOT_FAIL_CLEANUP="1" if fail_cleanup else "0",
                                      SNAPSHOT_ALLOC_PHASE=str(phase), SNAPSHOT_ALLOC_COUNT=str(ordinal)))
    return run.returncode, run.stdout, run.stderr.decode().splitlines()


def check_cases(program, reference, typed):
    def check(label, *, path=name, expected_time=mtime, size=4, setup=None, args=(),
              data=None, message=None, native=None, events=valid, scenario=""):
        inputs = dict(path=path, expected_time=expected_time, size=size, setup=setup, args=args, scenario=scenario)
        actual = run_snapshot(program, **inputs)
        expected = b"PMS|success:" + str(len(data)).encode() + b":" + data if data is not None else (
            b"PMS|fs_read_snapshot: " + message.encode() + b"[]:0|prior")
        assert actual == (0, expected, events), (label, actual[:1], actual[1][:75], actual[2])
        if reference:
            assert run_snapshot(reference, **inputs) == actual, label
        if message is not None:
            status = {errno.ENOENT: "missing", errno.EACCES: "denied", errno.EIO: "io"}.get(native, "other")
            detail = "ordinary" if native is None else f"{native}|{status}"
            expected_failure = (0, f"fs_read_snapshot: {message}|{detail}".encode(), events)
            for client in typed:
                observed = run_snapshot(client, **inputs)
                assert observed == expected_failure, (client, label, observed, expected_failure)
                if "C" in events and scenario != "close-error":
                    observed = run_snapshot(client, fail_cleanup=True, **inputs)
                    assert observed == expected_failure, (client, label, observed, expected_failure)
        print(label, repr(actual[1][:75]), " ".join(actual[2]))

    check("raw bytes", data=b"a\0bc")
    check("empty file", size=0, setup=lambda w: file(w / name, b""), data=b"",
          events=[*opened, "R1:1", "F2", "L2", "C"])
    check("negative whole seconds", expected_time=-7, setup=lambda w: file(w / name, b"a\0bc", -6500000000),
          data=b"a\0bc")
    check("multi-chunk", size=9000, setup=lambda w: file(w / name, b"x" * 9000), data=b"x" * 9000,
          events=[*opened, "R1:8192", "R2:809", "R3:1", "F2", "L2", "C"])
    check("same identity, size, seconds and different bytes", setup=lambda w: file(w / name, b"edit"), data=b"edit")
    check("stale mtime", expected_time=mtime-1, message="initial metadata mismatch", events=initial)
    check("stale size", size=3, message="initial metadata mismatch", events=initial)
    check("missing path", path="absent", native=errno.ENOENT, message="initial metadata mismatch", events=initial)
    check("terminal symlink", path="link", setup=lambda w: (w/"link").symlink_to(name), message="initial metadata mismatch", events=initial)
    check("directory", path="folder", setup=lambda w: (w/"folder").mkdir(), message="initial metadata mismatch", events=initial)
    check("FIFO", path="fifo", setup=lambda w: os.mkfifo(w/"fifo"), message="initial metadata mismatch", events=initial)
    def directory_link(work):
        (work/"real").mkdir()
        file(work/"real/entry", b"a\0bc")
        (work/"link").symlink_to("real", target_is_directory=True)
    check("intermediate symlink", path="link/entry", setup=directory_link, data=b"a\0bc")
    check("trailing slash on file", path=name+"/", native=errno.ENOTDIR, message="initial metadata mismatch", events=initial)
    check("empty path", path="", message="invalid path or size", events=[])
    check("NUL path", args=["nul"], message="invalid path or size", events=[])
    check("negative size", size=-1, message="invalid path or size", events=[])
    check("upper signed size", size=(1<<63)-1, message="initial metadata mismatch", events=initial)

    check("initial-lstat-error", scenario="initial-lstat-error", native=errno.EIO, message="initial metadata mismatch", events=initial)
    check("open-error", scenario="open-error", native=errno.EACCES, message="opened file changed", events=[*initial, open_mark])
    check("opened-fstat-error", scenario="opened-fstat-error", native=errno.EIO, message="opened file changed", events=[*opened, "C"])
    check("replacement before open", scenario="replace-before-open", setup=lambda w: file(w/"replacement", b"diff"),
          message="opened file changed", events=[*opened, "C"])
    def raced_link(work):
        file(work/"other", b"a\0bc")
        (work/"replacement").symlink_to("other")
    check("symlink replacement before open", scenario="symlink-before-open", native=errno.ELOOP, setup=raced_link,
          message="opened file changed", events=[*initial, open_mark])
    check("interrupted read", scenario="eintr", data=b"a\0bc",
          events=[*opened, "R1:5", "R2:5", "R3:1", "F2", "L2", "C"])
    check("read-error", scenario="read-error", native=errno.EIO, message="read failed", events=[*opened, "R1:5", "C"])
    check("stale after interrupted read", scenario="eintr-shrink", message="file changed during read",
          events=[*opened, "R1:5", "R2:5", "R3:3", "C"])
    check("growth", scenario="grow-during-read", message="file changed during read", events=[*opened, "R1:5", "C"])
    check("shrink", scenario="shrink-during-read", message="file changed during read", events=[*opened, "R1:5", "R2:3", "C"])
    check("replacement during read", scenario="replace-during-read", setup=lambda w: file(w/"replacement", b"diff"),
          message="file changed during read")
    check("final-fstat-error", scenario="final-fstat-error", native=errno.EIO, message="file changed during read", events=[*valid[:-2], "C"])
    check("final-lstat-error", scenario="final-lstat-error", native=errno.EIO, message="file changed during read")
    check("close-error after actual release", scenario="close-error", native=errno.EIO, message="close failed")
    check("close-error after heap acquisition", scenario="close-error", native=errno.EIO, size=9000,
          setup=lambda w: file(w / name, b"x" * 9000), message="close failed",
          events=[*opened, "R1:8192", "R2:809", "R3:1", "F2", "L2", "C"])


def run(command, *, cwd):
    return subprocess.run(command, cwd=cwd, capture_output=True, timeout=45)


def project(work, name, source, *, dependencies=GRANT, general_api=True):
    app = work / name
    app.mkdir()
    (app / "main.phs").write_text(source)
    (app / "module.json").write_text(json.dumps(dict(
        name=name, sources=["main.phs"], general_api=general_api, dependencies=dependencies)))
    return app


def deny(stage, app, diagnostic):
    result = run([PHP, stage/"scpp", "build", app], cwd=stage)
    assert result.returncode == 1 and diagnostic.encode() in result.stderr, result
    assert b"Fatal error" not in result.stderr, result


def instrument(stage, work, name, archive, mode="debug"):
    app = project(work, name + "_" + mode, (HERE/(name + ".phs")).read_text())
    flags = ["--release"] if mode == "release" else []
    built = run([PHP, stage/"scpp", "build", app, *flags], cwd=stage)
    assert built.returncode == 0, built
    generated = app/".scpp"/mode/"compiler/generated"
    manifest = json.loads((generated/"llvm-manifest.json").read_text())
    assert manifest["link_inputs"] == [str(archive)], manifest["link_inputs"]
    for field in ("native_sources", "helper_calls", "bindings", "support_sources"):
        assert not manifest[field], (field, manifest[field])
    assert not any(manifest["adapters"].values()), manifest["adapters"]
    assert "@runtime_2/text" in manifest["sources"]
    executable = app/"instrumented"
    wrappers = ["lstat", "open", "fstat", "read", "close", "malloc", "free"]
    wrapped = run([os.getenv("CLANG", "clang"), "-O2" if mode == "release" else "-O1", "-Wno-override-module", "-fuse-ld=lld",
                   *(generated/path for path in manifest["sources"].values()), archive, HERE/"trace.c",
                   *("-Wl,--wrap=" + symbol for symbol in wrappers), "-o", executable], cwd=work)
    assert wrapped.returncode == 0, wrapped
    return executable


def check_allocation(program, reference):
    inputs = dict(initial_bytes=b"x" * 9000)
    normal = [*opened, "R1:8192", "R2:809", "R3:1", "F2", "L2", "C"]
    cases = [
        (0, 1, (0, b"success:9000|finally:new", normal)),
        (1, 1, (1, b"finally:prior", [*opened, "R1:8192", "A", "C", "allocation_failed"])),
        (1, 2, (1, b"finally:prior", [*opened, "R1:8192", "R2:809", "A", "C", "D", "allocation_failed"])),
        (2, 1, (1, b"finally:prior", [*normal, "A", "D", "allocation_failed"])),
    ]
    for phase, ordinal, expected in cases:
        actual = run_snapshot(program, phase=phase, ordinal=ordinal, **inputs)
        assert actual == expected, (phase, ordinal, actual, expected)
        if phase == 1:
            failed_close = run_snapshot(program, phase=phase, ordinal=ordinal, fail_cleanup=True, **inputs)
            assert failed_close == expected, (phase, ordinal, failed_close, expected)
        print(f"allocation {phase}/{ordinal}", repr(actual[1]), " ".join(actual[2]))
    if reference:
        for phase, expected in [
            (0, cases[0][2]),
            (1, (1, b"finally:prior", [*opened, "R1:8192", "A", "C", "std::bad_alloc"])),
            (2, (1, b"finally:prior", [*normal, "A", "std::bad_alloc"])),
        ]:
            actual = run_snapshot(reference, phase=phase, **inputs)
            assert actual == expected, (phase, actual, expected)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("stage", type=Path)
    parser.add_argument("work", type=Path)
    parser.add_argument("--native-reference", type=Path)
    args = parser.parse_args()
    stage, work = args.stage.resolve(), args.work.resolve()
    reference = args.native_reference.resolve() if args.native_reference else None
    work.mkdir()
    catalog = stage/"runtime_2/module.json"
    original = catalog.read_bytes()
    assert "filesystem" not in json.loads(original)["modules"]
    simple = 'fs_read_snapshot("path", 1, 0);'
    deny(stage, project(work, "unpublished", simple), "Unknown submodule: runtime::filesystem")
    try:
        published = run([PHP, stage/"publish_filesystem.php"], cwd=stage)
        assert published.returncode == 0 and not published.stderr, published
        generation = published.stdout.decode().strip()
        package = stage/"runtime_2/filesystem"/generation
        interface = json.loads((package/"interface.json").read_text())
        role = interface["functions"]["filesystem\\read_snapshot"]
        assert role["abi"] == "ordinary-v2" and role["result"] == "result<string>", role
        assert role["parameters"] == [
            dict(name="path", mode="readonly_reference", type="string"),
            dict(name="expected_mtime", mode="value", type="int64"),
            dict(name="expected_size", mode="value", type="int64"),
        ], role
        digest, = interface["archives"]
        archive = package/(digest + ".a")
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
        print("installed archive", archive)
        deny(stage, project(work, "no_grant", simple, dependencies={}), "Unknown function")
        deny(stage, project(work, "no_general", simple, general_api=False), "Unknown function")
        deny(stage, project(work, "no_stamp", 'fs_file_stamp("path");', general_api=False), "Unknown function")
        private = '$code = 0; $native = 0; $op = 0; filesystem_read_snapshot("path", 1, 0, $code, $native, $op);'
        deny(stage, project(work, "no_intrinsic", private), "Unknown function")
        sources = stage/"filesystem"
        detached = work/"detached-filesystem"
        sources.rename(detached)
        try:
            program = instrument(stage, work, "snapshot", archive)
            typed = [instrument(stage, work, "typed", archive, mode) for mode in ("debug", "release")]
            check_cases(program, reference/"native-out/run" if reference else None, typed)
            print("Debug and Release confirmed native codes, ordinary mismatches and first failure before cleanup")
            allocation = instrument(stage, work, "allocation", archive)
            check_allocation(allocation, reference/"native-fail-out/run" if reference else None)
        finally:
            detached.rename(sources)
    finally:
        catalog.write_bytes(original)


if __name__ == "__main__":
    main()
