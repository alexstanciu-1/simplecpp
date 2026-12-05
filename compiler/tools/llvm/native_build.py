"""Build the current published LLVM generation and resume native work by content."""
import argparse
from concurrent.futures import ThreadPoolExecutor, wait
import fcntl
from contextlib import nullcontext
import hashlib
import json
import sys
import os
from pathlib import Path
import shutil
import subprocess
import tempfile
from time import perf_counter

from resident import NativeSession, partition, stamp, worker_limit


def digest(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def key(parts):
    return hashlib.sha256(json.dumps(parts, sort_keys=True).encode()).hexdigest()


def read_state(path):
    try:
        doc = json.loads(path.read_bytes())
        if key(doc["state"]) == doc["digest"]:
            return doc["state"]
    except (OSError, UnicodeError, ValueError, TypeError, KeyError):
        pass
    return {}


def build(ir_dir, output, archives, clang="clang++", flags=(), link_flags=(), jobs=None, session=None, expected_generation=None):
    """IR and native publishers use separate locks. A failed link preserves the previous executable."""
    checksum = session.digest if session else digest
    if session:
        session.hashed = 0
    output.mkdir(parents=True, exist_ok=True)
    with (ir_dir / ".llvm-state.lock").open("r") as ir_lock, (output / ".native.lock").open("a") as native_lock:
        fcntl.flock(ir_lock, fcntl.LOCK_SH)
        fcntl.flock(native_lock, fcntl.LOCK_EX)
        publication = json.loads((ir_dir / "llvm-state.json").read_bytes())
        state = publication["state"]
        if expected_generation is not None and state["id"] != expected_generation:
            raise ValueError("LLVM publication changed before native build; retry")
        # The PHP publisher hashes its compact JSON encoding, including escaped slashes.
        compact = json.dumps(state, separators=(",", ":"), ensure_ascii=True).replace("/", "\\/").encode()
        if hashlib.sha256(compact).hexdigest() != publication["sha256"] or state["version"] not in (2, 3, 4, 5, 6):
            raise ValueError("Invalid LLVM checkpoint")
        compiler = shutil.which(clang)
        if compiler is None:
            raise FileNotFoundError(clang)
        linker = subprocess.check_output([compiler, "-print-prog-name=ld"], text=True).strip()
        linker = Path(shutil.which(linker) or linker)
        environment = {k: os.environ.get(k) for k in ("PATH", "COMPILER_PATH", "LIBRARY_PATH", "SDKROOT", "MACOSX_DEPLOYMENT_TARGET")}
        toolchain = {"driver": compiler, "sha256": checksum(Path(compiler)), "environment": environment}
        worker_mode = None
        if session and session.worker and tuple(flags) in ((), ("-O0",), ("-O2",)):
            reference = shutil.which("clang++-18")
            if reference and os.path.samefile(compiler, reference):
                worker_mode = session.qualify(compiler)
                if worker_mode:
                    toolchain["worker"] = worker_mode
        compiler_id = key(toolchain)
        checkpoint = output / "native-state.json"
        old = read_state(checkpoint)
        objects, sources, owners, splits, edits = {}, {}, {}, {}, {}
        dirty = []
        previous_objects = old.get("objects", {})
        with tempfile.TemporaryDirectory(dir=output) as temp:
            stage = Path(temp)
            def consider(asset, unit, source, ir_hash):
                stem = hashlib.sha256(asset.encode()).hexdigest()
                action = key([ir_hash, compiler_id, "-w", "-c", flags])
                obj = output / (stem + ".o")
                previous = previous_objects.get(asset, {})
                objects[asset] = {"name": obj.name, "action": action}
                owners[asset] = unit
                if previous.get("action") == action and obj.is_file() and checksum(obj) == previous["bytes"]:
                    objects[asset]["bytes"] = previous["bytes"]
                else:
                    dirty.append(asset)
                    sources[asset] = source

            for unit, ir_hash in sorted(state["ir"].items()):
                stem = hashlib.sha256(unit.encode()).hexdigest()
                source = ir_dir / (stem + ".ll")
                if checksum(source) != ir_hash:
                    raise ValueError(f"LLVM module needs repair: {unit}")
                previous = old.get("splits", {}).get(unit, {})
                hot = previous.get("body") if worker_mode and session.adaptive else None
                if hot and (previous.get("version") != 1 or (not session.last and previous.get("ir") != ir_hash)):
                    hot = None
                if worker_mode and session.adaptive and session.last:
                    changed = session.last["ir"].get(unit) != ir_hash
                    candidate = session.candidate(state, unit) if changed else session.edits.get(unit)
                    if candidate:
                        edits[unit] = candidate
                    if changed and candidate != hot:
                        hot = candidate if candidate and candidate == session.edits.get(unit) else None
                if hot:
                    data = None
                    if previous.get("body") == hot and previous.get("ir") == ir_hash:
                        hashes = previous["parts"]
                    else:
                        data = partition(source.read_bytes(), hot)
                        hashes = [hashlib.sha256(part).hexdigest() for part in data] if data else None
                    if hashes:
                        splits[unit] = {"version": 1, "body": hot, "ir": ir_hash, "parts": hashes}
                        for index, part_hash in enumerate(hashes):
                            asset = unit + "\0" + str(index)
                            path = stage / f"{stem}-{index}.ll"
                            consider(asset, unit, path, part_hash)
                            if asset in sources:
                                if data is None:
                                    data = partition(source.read_bytes(), hot)
                                path.write_bytes(data[index])
                        continue
                consider(unit, unit, source, ir_hash)

            if state.get("source_path_units"):
                root = os.fsencode(os.path.relpath(state["source_root"], output.resolve())) + b"\0"
                escaped = "".join(f"\\{byte:02X}" for byte in root)
                module = f'@scpp_llvm_source_root = constant [{len(root)} x i8] c"{escaped}"\n'.encode()
                asset = "\0source-root"
                path = stage / "source-root.ll"
                consider(asset, "<source-root>", path, hashlib.sha256(module).hexdigest())
                if asset in sources:
                    path.write_bytes(module)

            def compile_unit(asset):
                obj = stage / objects[asset]["name"]
                started = perf_counter()
                if worker_mode:
                    session.compile(sources[asset], obj, flags[0] if flags else "-O0", worker_mode)
                else:
                    subprocess.run([compiler, "-w", *flags, "-c", sources[asset], "-o", obj], check=True)
                finished = perf_counter()
                objects[asset]["bytes"] = digest(obj)
                return started, finished
            with (nullcontext(session.pool) if session else ThreadPoolExecutor(max_workers=jobs)) as pool:
                # Wait for all tasks before removing their temporary directory, including after a failure.
                futures = [pool.submit(compile_unit, asset) for asset in dirty]
                if futures:
                    wait(futures)
                spans = [future.result() for future in futures]
            inputs = [(stage if asset in sources else output) / obj["name"] for asset, obj in objects.items()]
            libraries = [(str(path.resolve()), checksum(path)) for path in archives]
            link = key([compiler_id, str(linker), checksum(linker), "-stdlib=libc++", link_flags,
                        [(unit, obj["bytes"]) for unit, obj in objects.items()],
                        libraries])
            exe = output / "program"
            linked = old.get("link") != link or not exe.is_file() or not os.access(exe, os.X_OK) or checksum(exe) != old.get("executable")
            link_start = perf_counter()
            if linked:
                subprocess.run([compiler, "-stdlib=libc++", *link_flags, *inputs, *archives, "-o", stage / "program"], check=True)
            link_ms = (perf_counter() - link_start) * 1000 if linked else 0
            result = {"version": 1, "ir_generation": state["id"], "objects": objects, "link": link,
                      "toolchain": toolchain, "compile_flags": list(flags), "link_flags": list(link_flags),
                      "archives": [list(item) for item in libraries],
                      "splits": splits, "executable": digest(stage / "program") if linked else old["executable"]}
            for unit in dirty:
                name = objects[unit]["name"]
                os.replace(stage / name, output / name)
                if session:
                    session.files[output/name] = stamp(output/name), objects[unit]["bytes"]
            if linked:
                os.replace(stage / "program", exe)
                if session:
                    session.files[exe] = stamp(exe), result["executable"]
            if result != old:
                new = stage / "state.json"
                new.write_text(json.dumps({"digest": key(result), "state": result}, indent=2) + "\n")
                os.replace(new, checkpoint)
            for unit in old.get("objects", {}).keys() - objects.keys():
                obsolete = output / (hashlib.sha256(unit.encode()).hexdigest() + ".o")
                obsolete.unlink(missing_ok=True)
                if session:
                    session.files.pop(obsolete, None)
        if session:
            if session.last:
                for removed in session.last["ir"].keys() - state["ir"].keys():
                    stem = hashlib.sha256(removed.encode()).hexdigest()
                    session.files.pop(ir_dir / (stem + ".ll"), None)
            session.edits, session.last = edits, state
        events = sorted((t, delta) for start, end in spans for t, delta in [(start, 1), (end, -1)])
        active = peak = 0
        for _, delta in events:
            active += delta
            peak = max(peak, active)
        compile_ms = (events[-1][0] - events[0][0]) * 1000 if events else 0
        return {"objects": list(dict.fromkeys(owners[a] for a in dirty)), "compiled_objects": len(dirty),
                "split_units": list(splits), "hash_reads": session.hashed if session else None, "resident_llvm": bool(worker_mode), "linked": linked, "executable": str(exe),
                "compile_ms": compile_ms, "link_ms": link_ms, "peak_compile_jobs": peak}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("ir", type=Path)
    parser.add_argument("output", type=Path)
    parser.add_argument("archives", type=Path, nargs="*")
    parser.add_argument("--clang", default="clang++")
    parser.add_argument("--compile-flag", action="append", default=[])
    parser.add_argument("--link-flag", action="append", default=[])
    parser.add_argument("--jobs", type=int, help="maximum parallel object compilations")
    parser.add_argument("--resident", action="store_true", help="Build on each build/rescan line; stop or EOF closes the session.")
    parser.add_argument("--project", type=Path, help="Publish IR with the PHP compiler before each native build.")
    parser.add_argument("--facts", type=Path, help="Native layout facts for --project.")
    parser.add_argument("--php", default="php")
    parser.add_argument("--worker", type=Path, help="LLVM worker executable; defaults to the build beside the runtime archive.")
    parser.add_argument("--whole-units", action="store_true", help="Keep one object per source unit in a resident build.")
    parser.add_argument("--clang-only", action="store_true", help="Use the Clang driver for native object compilation.")
    options = parser.parse_args()
    if options.jobs is not None and options.jobs < 1:
        parser.error("--jobs must be positive")
    if bool(options.project) != bool(options.facts):
        parser.error("--project and --facts must be supplied together")
    if options.worker and not options.worker.is_file():
        parser.error("--worker does not exist")
    session = publisher = None
    cli = [options.php, "-d", "memory_limit=-1", Path(__file__).resolve().parents[2] / "main.php", "llvm"]
    jobs = options.jobs
    if options.resident:
        worker = options.worker or next((p.parent/"scpp_llvm_worker" for p in options.archives
                                         if (p.parent/"scpp_llvm_worker").is_file()), None)
        jobs = jobs or worker_limit()
        session = NativeSession(jobs, None if options.clang_only else worker, not options.whole_units)
        if options.project:
            publisher = subprocess.Popen([*cli, "resident", options.project, options.facts, options.ir],
                                         stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True)
    try:
        for line in (sys.stdin if session else ["build"]):
            command = line.strip()
            if command == "stop":
                break
            try:
                if command not in ("build", "rescan"):
                    raise ValueError("Expected build, rescan or stop")
                published = None
                if publisher:
                    publisher.stdin.write(command+"\n")
                    publisher.stdin.flush()
                    published = json.loads(publisher.stdout.readline())
                    if "error" in published:
                        raise ValueError(published["error"])
                elif options.project:
                    published = json.loads(subprocess.check_output([*cli,"project",options.project,options.facts,options.ir]))
                if session and command == "rescan":
                    session.files.clear()
                result = build(options.ir, options.output, options.archives, options.clang,
                               options.compile_flag, options.link_flag, jobs, session,
                               published["state_id"] if published else None)
                if published:
                    result["publication"] = {k:published.get(k) for k in ("frontend_ms","prepare_ms","emit_ms","prepared","rendered","declaration_only_units")}
            except (OSError, ValueError, RuntimeError, subprocess.SubprocessError) as error:
                if not session:
                    raise
                result = {"error": str(error)}
            print(json.dumps(result), flush=True)
    finally:
        if publisher:
            publisher.stdin.close()
            publisher.wait()
        if session:
            session.close()
