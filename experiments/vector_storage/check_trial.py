"""Generate and execute the isolated compiler trial; --bench times emitted PHP-flavor loops."""
import argparse
from pathlib import Path
import random
import shutil
import statistics
import subprocess
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[1]
variants = ("baseline", "copy-only", "trivial", "trial", "writer")


def emit(out):
    compiler = out / "compiler"
    compiler.mkdir()
    for path in (repo / "compiler").iterdir():
        if path.name == "05_backend":
            shutil.copytree(path, compiler / path.name)
        elif path.name == "boot.php":
            shutil.copy(path, compiler)
        else:
            (compiler / path.name).symlink_to(path)
    for name in ("tools", "runtime"):
        (out / name).symlink_to(repo / name)
    subprocess.run(["patch", "--batch", "-p1", "-i", here / "emitter.patch"], cwd=compiler, check=True)
    source = (here / "append_trial.phs").read_text()
    for case, text in {
        "borrow": (here / "append_borrow_loop.phs").read_text(),
        "paths": source,
        "bounds": source.replace("return 0;", "return 99;"),
        "loop": (here / "append_loop.phs").read_text(),
    }.items():
        fixture = out / (case + ".phs")
        fixture.write_text(text)
        for variant in variants:
            cmd = ["php", here / "trial.php", compiler, fixture]
            if variant != "trial":
                cmd.append("--" + variant)
            cpp = subprocess.check_output(cmd, text=True)
            if variant == "trial" and case == "paths":
                assert cpp.count(".fresh_slot(") == 2 and cpp.count(".append_copy(") == 4
                assert cpp.count(".finish_append()") == 2
            if variant == "writer" and case == "borrow":
                assert cpp.count("trivial_append_cursor<") == 1 and cpp.count("writer.append_from_index(") == 1
            (out / f"{case}-{variant}.cpp").write_text(cpp)


def native(out, runtime_root, bench, sequence):
    flags = ["clang++", "-std=c++23", "-stdlib=libc++", "-O2",
             "-I", runtime_root / "runtime/generated/public", "-I", here, "-I", sequence]
    lib = runtime_root / "build/clang/libscpp_runtime.a"
    def storage(key):
        return sequence / "shared_vector_storage.cpp" if key == "writer" else here / "vector_storage.cpp"
    for case in ("paths", "bounds", "borrow"):
        results = []
        for variant in variants:
            exe = out / f"{case}-{variant}"
            subprocess.run([*flags, exe.with_suffix(".cpp"), storage(variant), lib, "-o", exe], check=True)
            run = subprocess.run([exe], capture_output=True)
            results.append((run.returncode, run.stdout, run.stderr))
        assert results.count(results[0]) == len(results), results
        if case == "paths":
            assert results[0][:2] == (23, b"KAK"), results
        elif case == "borrow":
            assert results[0] == (5, b"", b""), results
        else:
            assert results[0][0] != 23 and b"sequence_index_out_of_range" in b"".join(results[0][1:]), results
        print(case, results[0], flush=True)
    if not bench:
        return
    times = {key: [] for key in variants}
    for key in variants:
        obj = out / f"{key}.o"
        subprocess.run([*flags, "-Dmain=source_main", "-c", out / f"loop-{key}.cpp", "-o", obj], check=True)
        subprocess.run([*flags, here / "time_trial.cpp", obj, storage(key), lib, "-o", out / key], check=True)
    rng = random.Random(30)
    for rep in range(12):
        order = list(variants)
        rng.shuffle(order)
        for key in order:
            value = float(subprocess.check_output([out / key], text=True))
            if rep:
                times[key].append(value)
    for key, samples in times.items():
        print(key, 'median ns/append', round(statistics.median(samples), 3))


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument("--emit-dir", type=Path)
    mode.add_argument("--native-dir", type=Path)
    parser.add_argument("--runtime-root", type=Path, default=repo)
    parser.add_argument("--sequence", type=Path, default=repo/"runtime/src/sequence")
    parser.add_argument("--bench", action="store_true")
    args = parser.parse_args()
    if args.emit_dir:
        args.emit_dir.mkdir(parents=True, exist_ok=True)
        emit(args.emit_dir.resolve())
    elif args.native_dir:
        native(args.native_dir.resolve(), args.runtime_root, args.bench, args.sequence.resolve())
    else:
        with tempfile.TemporaryDirectory() as temp:
            emit(Path(temp))
            native(Path(temp), args.runtime_root, args.bench, args.sequence.resolve())
