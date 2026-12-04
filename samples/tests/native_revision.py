"""Build changed native objects and identify emitted artifacts in the scale samples."""
import hashlib
import json
from pathlib import Path
import subprocess as sp
import sys


def lowered(out, backend):
    if backend == "llvm":
        state = json.loads((out / "llvm-state.json").read_bytes())["state"]
        files = {unit: hashlib.sha256(unit.encode()).hexdigest() + ".ll" for unit in state["ir"]}
    else:
        manifest = json.loads((out / "manifest.json").read_bytes())
        files = {name: name for name in [*manifest["headers"], *manifest["translation_units"]]}
    return {unit: hashlib.sha256((out / path).read_bytes()).digest() for unit, path in files.items()}


def compile_native(gen, backend, repo, archive, jobs, native_flags):
    if backend == "llvm":
        flags = ["--compile-flag=" + flag for flag in native_flags]
        if jobs:
            flags.extend(["--jobs", str(jobs)])
        driver = repo / "compiler/tools/llvm/native_build.py"
        report = json.loads(sp.check_output([sys.executable, driver, gen, gen / "native", archive, *flags]))
        return Path(report["executable"]), report["objects"], report["linked"], report["compile_ms"], report["link_ms"]

    manifest = json.loads((gen / "manifest.json").read_bytes())
    # Clang depfiles expose header dependencies to Ninja when a layout changes.
    compiler = f"clang++ {' '.join(native_flags)} -std=c++23 -stdlib=libc++ -I{repo}/runtime/generated/public"
    graph = ["rule cc", f"  command = {compiler} -MMD -MF $out.d -c $in -o $out",
             "  depfile = $out.d", "  deps = gcc", "rule link", "  command = clang++ -stdlib=libc++ $in -o $out"]
    units = manifest["translation_units"]
    graph.extend(f"build {unit}.o: cc {unit}" for unit in units)
    inputs = [unit + ".o" for unit in units] + manifest["link_inputs"]
    graph.append("build program: link " + " ".join(inputs))
    path = gen / "build.ninja"
    text = "\n".join(graph) + "\n"
    if not path.exists() or path.read_text() != text:
        path.write_text(text)

    output = sp.check_output(["ninja", "-v", "-C", gen, f"-j{jobs or 32}", "program"], text=True)
    built = [line.split(" -o ")[-1] for line in output.splitlines() if " -o " in line]
    objects = [name for name in built if name.endswith(".o")]
    log = {}
    for line in (gen / ".ninja_log").read_text().splitlines()[1:]:
        start, end, _, name, _ = line.split("\t")
        log[name] = (int(start), int(end))
    compile_ms = max(log[name][1] for name in objects) - min(log[name][0] for name in objects) if objects else 0
    links = built.count("program")
    assert links <= 1
    link_ms = log["program"][1] - log["program"][0] if links else 0
    sources = {unit + ".o": key for key, unit in manifest["sources"].items()}
    return gen / "program", [sources.get(name, "entry") for name in objects], bool(links), compile_ms, link_ms
