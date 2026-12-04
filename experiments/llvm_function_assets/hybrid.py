"""Measure first-edit promotion and subsequent edits in the retained Stage 3 benchmark."""
import argparse
from concurrent.futures import ThreadPoolExecutor
from contextlib import ExitStack
from hashlib import sha256
import json
from pathlib import Path
import shutil
import subprocess as sp
from tempfile import mkdtemp
from time import perf_counter

from fixture import worker_limit

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("repo", type=Path)
parser.add_argument("bench", type=Path, help="contains worker, split and the completed observed benchmark")
args = parser.parse_args()
repo, bench = args.repo.resolve(), args.bench.resolve()
base = bench / "observed/build-0-unit"
work = Path(mkdtemp(prefix="hybrid-", dir=bench))
print(work, flush=True)
label = "nightly-inventory/contracts/airport_retreat.phs"
jobs = worker_limit()
unit_ir, = map(Path, json.loads((base / "assets.json").read_bytes())["units"][label].values())
unit_obj = base / (unit_ir.stem + ".o")
inputs = (base / "objects.rsp").read_text().splitlines()
assert inputs.count(str(unit_obj)) == 1
archive = repo / "build/clang/libscpp_runtime.a"
rows = []
outputs = {}
cli_args = [[], ["quote", "airport_retreat"], ["quote", "unknown"], ["batch"]]
baseline = [sp.check_output([base / "program", *argv]) for argv in cli_args]

def ms(start):
    return 1000 * (perf_counter() - start)

def request(proc, command):
    proc.stdin.write(str(command) + "\n")
    proc.stdin.flush()
    reply = proc.stdout.readline()
    if not reply:
        raise RuntimeError(f"worker exited after {command}")
    return reply.strip()

def spawn(stack, command, ready=True):
    proc = sp.Popen(command, text=True, stdin=sp.PIPE, stdout=sp.PIPE)
    def stop():
        proc.stdin.close()
        proc.wait()
    stack.callback(stop)
    if ready:
        assert proc.stdout.readline().strip() == "ready"
    return proc

def trial(rep, mode, linker):
    directory = work / f"{rep}-{mode}-{linker}"
    directory.mkdir()
    app = directory / "app"
    shutil.copytree(bench / "observed/app-0-unit", app)
    source = app / "contracts/airport_retreat.phs"
    original = source.read_text()
    assert original.count("8796;") == 1
    split_dir = directory / "assets"
    split_dir.mkdir()
    with ExitStack() as stack:
        driver = spawn(stack, ["php8.5", "-d", "memory_limit=-1", repo / "compiler/main.php", "llvm",
                               "resident", app, repo / "build/clang/native-layout/facts.json", directory / "ir"], False)
        splitter = spawn(stack, [bench / "split"])
        workers = [spawn(stack, [bench / "worker", "compile"]) for _ in range(2)]
        pool = stack.enter_context(ThreadPoolExecutor(2))
        def publish():
            report = json.loads(request(driver, "build"))
            assert "error" not in report, report
            return Path(report["modules"][label])
        def partition(ir):
            assert request(splitter, f"{ir} {split_dir}") == "ok"
            ids = [line.split()[0] for line in (split_dir / "index").read_text().splitlines()]
            return {key: sha256((split_dir / (key + ".ll")).read_bytes()).digest() for key in ids}
        def compile_object(worker, ir, obj):
            assert request(worker, f"{ir} {obj}") == "ok"
        ir = publish()
        # Establish the content inventory before observing which function changes.
        t = perf_counter()
        inventory = partition(ir) if mode == "hybrid" else {}
        setup = ms(t)
        rest = directory / "rest.o"
        current = directory / "changed.o"
        hot = None
        for seq, rate in enumerate([8896, 8796, 8896, 8796, 8896, 8796]):
            source.write_text(original.replace("8796;", f"{rate};"))
            start = perf_counter()
            ir = publish()
            pub = ms(start)
            t = perf_counter()
            if mode == "hybrid":
                updated = partition(ir)
                changed, = [key for key in updated if updated[key] != inventory[key]]
                assert updated.keys() == inventory.keys()
                inventory = updated
                if hot is None:
                    hot = changed
                    siblings = [split_dir / (key + ".ll") for key in sorted(updated) if key != hot]
                    assert siblings
                    sp.run(["llvm-link-18", *siblings, "-o", directory / "rest.bc"], check=True)
                assert changed == hot
            plan = ms(t)
            t = perf_counter()
            if mode == "unit":
                compile_object(workers[0], ir, current)
                replacement = [current]
            else:
                pending = pool.submit(compile_object, workers[0], split_dir / (hot + ".ll"), current)
                if seq == 0:
                    compile_object(workers[1], directory / "rest.bc", rest)
                    rest_digest = sha256(rest.read_bytes()).digest()
                pending.result()
                replacement = [rest, current]
            native = ms(t)
            t = perf_counter()
            objects = [str(x) for path in inputs for x in (replacement if path == str(unit_obj) else [path])]
            rsp = directory / "link.rsp"
            rsp.write_text("\n".join(objects) + "\n")
            exe = directory / "program"
            binary = shutil.which("ld.lld-18" if linker == "lld" else "mold")
            flags = [f"-Wl,--threads={jobs}"]
            if linker == "mold":
                flags.append("-Wl,--no-fork")
            sp.run(["clang++", "--ld-path="+binary, *flags, "-stdlib=libc++", "@"+str(rsp), archive, "-o", exe], check=True)
            link = ms(t)
            wall = ms(start)
            result = [sp.check_output([exe, *argv]) for argv in cli_args]
            assert result[0] == baseline[0] and result[2:] == baseline[2:]
            assert int(result[1].split()[-1]) == int(baseline[1].split()[-1]) + 6*(rate-8796)
            assert result == outputs.setdefault(rate, result)
            if mode == "hybrid":
                assert sha256(rest.read_bytes()).digest() == rest_digest
            rows.append(dict(rep=rep, seq=seq, mode=mode, linker=linker, inputs=len(objects), assets=len(inventory),
                             jobs=jobs, inventory_setup=setup, publish=pub, plan=plan, compile=native, link=link, wall=wall))
    (work / "results.json").write_text(json.dumps(rows, indent=2))
    print(rep, mode, linker, "verified", flush=True)

if __name__ == "__main__":
    configs = [("unit","lld"), ("hybrid","mold"), ("unit","mold"), ("hybrid","lld")]
    for rep in range(4):
        for mode, linker in configs[rep:] + configs[:rep]:
            trial(rep, mode, linker)
