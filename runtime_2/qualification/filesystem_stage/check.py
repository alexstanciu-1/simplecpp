"""Qualify installed Runtime 2 filesystem reservations and their ownership cutoff."""

import argparse
from concurrent.futures import ThreadPoolExecutor
import errno
import hashlib
import json
from pathlib import Path
import os
import re
import stat
import subprocess


HERE = Path(__file__).resolve().parent
PHP = os.getenv("PHP", "php8.5")
GRANT = {"runtime": {"modules": ["filesystem"]}}


def check_reservations(work, trace, engines):
    directory = "wide-directory-" + "x" * 48
    folder = work/directory
    folder.mkdir()
    existing = folder/".scpp-stage-ZZZZZZ"
    existing.write_bytes(b"prior content")
    (work/"file").touch()
    (work/"link").symlink_to(directory, target_is_directory=True)
    (work/"dangling").symlink_to("absent")
    (work/"denied").mkdir(mode=0o555)
    long_directory = ("x" * 140 + "/") * 2 + "long"
    (work/long_directory).mkdir(parents=True)
    raw = b"\xff-directory"
    os.mkdir(os.path.join(os.fsencode(work), raw))

    def invoke(engine, args, mask=0o022, **fault):
        return subprocess.run([engine, *args], cwd=work, capture_output=True, timeout=5, umask=mask,
                              env=dict(os.environ, LD_PRELOAD=str(trace), **fault))

    def check_success(outcome, supplied_directory, mask):
        assert outcome.returncode == 0, outcome
        first, name, tail, times = outcome.stdout.split(b"|")
        assert (first, tail, times) == (b"ok", b"finally:changed", b"1"), outcome
        source = os.fsencode(supplied_directory)
        prefix = source + (b"" if source.endswith(b"/") else b"/") + b".scpp-stage-"
        assert re.fullmatch(re.escape(prefix) + rb"[A-Za-z0-9]{6}", name), (prefix, outcome)
        actual = os.path.join(os.fsencode(work), name)
        info = os.stat(actual, follow_symlinks=False)
        expected = 0o600 & ~mask
        assert stat.S_ISREG(info.st_mode) and info.st_size == 0 and info.st_uid == os.geteuid(), info
        assert stat.S_IMODE(info.st_mode) == expected, info
        assert outcome.stderr == f"reserved:cloexec=1:mode={expected:03o}:size=0\nclosed\n".encode(), outcome
        return actual

    for engine, terminal, extraction_faults in engines:
        for arg in (directory, folder, "./" + directory, directory + "//", "link", raw,
                    str(work) + "//" + directory):
            for mode in (0o022, 0o077, 0o200, 0o700):
                os.unlink(check_success(invoke(engine, [arg], mode), arg, mode))
        os.unlink(check_success(invoke(engine, [long_directory]), long_directory, 0o022))

        invalid = b"fs_stage: invalid directory[]:0|finally:prior|1"
        absent = b"fs_stage: cannot reserve file[]:0|finally:prior|1"
        cases = [
            ([""], invalid, b""),
            ([directory, "nul"], invalid, b""),
            *(([arg], absent, b"reservation failed\n") for arg in ("absent", "file", "file/", "dangling")),
        ]
        if not os.access(work/"denied", os.W_OK):
            cases.append((["denied"], absent, b"reservation failed\n"))
        for arguments, output, events in cases:
            event = invoke(engine, arguments)
            assert (event.returncode, event.stdout, event.stderr) == (0, output, events), event
        for error in (errno.ENOMEM, errno.ENOSPC, errno.EACCES, errno.EEXIST):
            event = invoke(engine, [directory], STAGE_RESERVE_ERRNO=str(error))
            assert (event.returncode, event.stdout, event.stderr) == (0, absent, b"reservation failed\n"), event

        before = set(folder.iterdir())
        for deny_unlink in (False, True):
            faults = {"STAGE_CLOSE_FAULT": "1"}
            events = [b"reserved:cloexec=1:mode=600:size=0", b"closed", b"close fault", b"rollback unlink"]
            if deny_unlink:
                faults["STAGE_UNLINK_FAULT"] = "1"
                events.append(b"unlink fault")
            event = invoke(engine, [directory], **faults)
            assert (event.returncode, event.stdout, event.stderr.splitlines()) == (
                0, b"fs_stage: cannot seal reservation[]:0|finally:prior|1", events), event
            remaining = set(folder.iterdir()) - before
            assert len(remaining) == int(deny_unlink), remaining
            for file in remaining:
                file.unlink()

        for fault_number in range(1, extraction_faults + 1):
            event = invoke(engine, [directory], STAGE_ALLOC_AFTER_CLOSE=str(fault_number))
            expected = [b"reserved:cloexec=1:mode=600:size=0", b"closed", b"malloc fault"]
            if fault_number < extraction_faults:
                expected += [b"rollback unlink"]
            expected += [terminal]
            assert (event.returncode, event.stdout, event.stderr.splitlines()) == (
                1, b"|finally:prior|1", expected), event
            remaining = set(folder.iterdir()) - before
            assert len(remaining) == int(fault_number == extraction_faults), remaining
            for file in remaining:
                file.unlink()
            print(engine, "allocation", fault_number, b" ".join(expected).decode())

        with ThreadPoolExecutor(max_workers=6) as pool:
            outcomes = list(pool.map(lambda _: invoke(engine, [directory]), range(12)))
        paths = [check_success(outcome, directory, 0o022) for outcome in outcomes]
        assert len(set(paths)) == 12
        assert existing.read_bytes() == b"prior content"
        for path in paths:
            os.unlink(path)
        print(engine, "29 path and mode cases,", len(cases), "invalid cases, 4 host failures,",
              "close and rollback, and 12 distinct simultaneous reservations")


def check_typed(work, trace, engine):
    # Exercise heap-backed path storage on both sides of the descriptor ownership boundary.
    directory = (("d" * 128 + "/") * 2) + "destination"
    (work/directory).mkdir(parents=True, exist_ok=True)

    def verify(args, message, events=b"", **fault):
        seen = subprocess.run([engine, *args], cwd=work, capture_output=True, timeout=5, umask=0o022,
                              env=dict(os.environ, LD_PRELOAD=str(trace), **fault))
        assert (seen.returncode, seen.stdout, seen.stderr) == (0, message.encode(), events), seen

    for args in ([""], [directory, "nul"]):
        verify(args, "fs_stage: invalid directory|ordinary")
    reserve = "fs_stage: cannot reserve file|"
    verify([directory + "/absent"], reserve + f"{errno.ENOENT}|missing", b"reservation failed\n")
    for code, status in ((errno.ENOMEM, "other"), (errno.ENOSPC, "space"), (errno.EACCES, "denied"),
                         (errno.EEXIST, "exists")):
        verify([directory], reserve + f"{code}|{status}", b"reservation failed\n", STAGE_RESERVE_ERRNO=str(code))
    assert not list((work/directory).iterdir())

    for denied in (False, True):
        faults = {"STAGE_CLOSE_FAULT": "1"}
        events = b"reserved:cloexec=1:mode=600:size=0\nclosed\nclose fault\nrollback unlink\n"
        if denied:
            faults["STAGE_UNLINK_FAULT"] = "1"
            events += b"unlink fault\n"
        verify([directory], f"fs_stage: cannot seal reservation|{errno.EIO}|io", events, **faults)
        remaining = list((work/directory).iterdir())
        assert len(remaining) == int(denied), remaining
        for path in remaining:
            path.unlink()
    print(engine, "ordinary invalid input, typed reserve errors and first seal error after rollback passed")


def run(command, *, cwd):
    return subprocess.run(command, cwd=cwd, capture_output=True, timeout=45)


def project(work, name, source, *, dependencies=GRANT, general_api=True):
    app = work/name
    app.mkdir()
    (app/"main.phs").write_text(source)
    (app/"module.json").write_text(json.dumps(dict(
        name=name, sources=["main.phs"], general_api=general_api, dependencies=dependencies)))
    return app


def deny(stage, app, diagnostic):
    result = run([PHP, stage/"scpp", "check", app], cwd=stage)
    assert result.returncode == 1 and diagnostic.encode() in result.stderr, result
    assert b"Fatal error" not in result.stderr, result


def build(stage, app, archive, mode="debug"):
    flags = ["--release"] if mode == "release" else []
    result = run([PHP, stage/"scpp", "build", app, *flags], cwd=stage)
    assert result.returncode == 0, result
    manifest = json.loads((app/".scpp"/mode/"compiler/generated/llvm-manifest.json").read_text())
    assert manifest["link_inputs"] == [str(archive)], manifest["link_inputs"]
    for field in ("native_sources", "helper_calls", "bindings", "support_sources"):
        assert not manifest[field], (field, manifest[field])
    assert not any(manifest["adapters"].values())
    assert "@runtime_2/text" in manifest["sources"]
    return app/".scpp"/mode/"compiler/native/program"


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("stage", type=Path)
    parser.add_argument("work", type=Path)
    parser.add_argument("--native-reference", type=Path, help="Native preview fixture executable")
    args = parser.parse_args()
    stage, work = args.stage.resolve(), args.work.resolve()
    work.mkdir()
    catalog = stage/"runtime_2/module.json"
    original = catalog.read_bytes()
    assert "filesystem" not in json.loads(original)["modules"]
    simple = 'fs_stage(".");'
    deny(stage, project(work, "unpublished", simple), "Unknown submodule: runtime::filesystem")
    try:
        publish = run([PHP, stage/"publish_filesystem.php"], cwd=stage)
        assert not publish.returncode and not publish.stderr, publish
        package = stage/"runtime_2/filesystem"/publish.stdout.decode().strip()
        interface = json.loads((package/"interface.json").read_text())
        row = interface["functions"]["filesystem\\stage_path"]
        assert row["abi"] == "ordinary-v2" and row["result"] == "result<string>", row
        assert row["parameters"] == [dict(name="directory", mode="readonly_reference", type="string")], row
        digest, = interface["archives"]
        archive = package/(digest + ".a")
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
        print("installed archive", archive)
        deny(stage, project(work, "no_grant", simple, dependencies={}), "Unknown function")
        deny(stage, project(work, "no_general", simple, general_api=False), "Unknown function")
        deny(stage, project(work, "no_intrinsic", 'filesystem_stage_path(".");'), "Unknown function")
        for name, source in [("missing_argument", "fs_stage();"), ("extra_argument", 'fs_stage(".", ".");')]:
            deny(stage, project(work, name, source), "Argument count mismatch")
        sources = stage/"filesystem"
        detached = work/"detached-filesystem"
        sources.rename(detached)
        try:
            trace = work/"trace.so"
            cc = run([os.getenv("CLANG", "clang"), "-std=c17", "-Wall", "-Wextra", "-Werror",
                      "-shared", "-fPIC", HERE/"trace.c", "-o", trace, "-ldl"], cwd=work)
            assert not cc.returncode, cc
            app = build(stage, project(work, "reserve", (HERE/"stage.phs").read_text()), archive)
            engines = [(app, b"allocation_failed", 2)]
            if args.native_reference:
                engines.append((args.native_reference.resolve(), b"std::bad_alloc", 3))
            cases = work/"cases"
            cases.mkdir()
            check_reservations(cases, trace, engines)
            typed = project(work, "typed", (HERE/"typed.phs").read_text())
            for mode in ("debug", "release"):
                check_typed(cases, trace, build(stage, typed, archive, mode))
            lifetime = build(stage, project(work, "lifetime", (HERE/"lifetime.phs").read_text()), archive)
            result = run([lifetime], cwd=cases)
            assert (result.returncode, result.stdout, result.stderr) == (0, b"owned|removed", b""), result
            print("retained pathname survives source replacement, result scope and caller removal")
        finally:
            detached.rename(sources)
    finally:
        catalog.write_bytes(original)


if __name__ == "__main__":
    main()
