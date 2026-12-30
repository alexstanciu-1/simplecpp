"""Small installed Wide replay using the original preview sources and service oracles."""

import json
import os
from pathlib import Path
import platform
import subprocess
import sys
import traceback

QUALIFICATION = Path(__file__).resolve().parents[2]
ROOT = QUALIFICATION.parents[1]
# The original preview fixture loaders resolve sources from the checkout root.
os.chdir(ROOT)
sys.path.insert(0, str(ROOT / "compiler/tests/compiler_capabilities/standard_collections"))
import independent_modules
import service_clients

CASES = {
    "numeric": "numbers", "datetime": "clock", "filesystem": "files", "json": "json",
    "io": "stream", "regex": "regex", "process": "process",
}
SERVICES = {"curl": "libcurl.so.4", "mysqli": "libmariadb.so.3", "fcgi": "libfcgi.so.0"}


def build(sdk, app, mode, soname=None):
    command = [sdk / "scpp", "build", app] + (["--release"] if mode == "release" else [])
    compiled = subprocess.run(command, env={"PATH": "", "TZ": "UTC"}, stdout=subprocess.PIPE,
                              text=True, timeout=90, check=True)
    product = Path(compiled.stdout.strip())
    if product != app / "build" / mode / app.name:
        raise ValueError(f"Unexpected installed output: {product}")
    elf = subprocess.check_output(["readelf", "-h", "-d", product], text=True)
    machine = {"x86_64": "Advanced Micro Devices X86-64", "aarch64": "AArch64"}[platform.machine()]
    if not any("Machine:" in line and machine in line for line in elf.splitlines()):
        raise ValueError(f"Unexpected ELF architecture: {product}")
    dependencies = [line.split("[")[1].split("]")[0] for line in elf.splitlines() if "(NEEDED)" in line]
    if (soname and soname not in dependencies) or any("++" in name for name in dependencies):
        raise ValueError(f"Unexpected libraries for {product}: {dependencies}")
    print(mode, app.name, "linked", *dependencies, flush=True)
    return product


def preview_case(sdk, work, name, source, expected):
    app = work / name
    app.mkdir()
    (app / "main.phs").write_text(source)
    (app / "module.json").write_text(json.dumps(dict(name="app", entry="main.phs", general_api=True,
        sources=["main.phs"], dependencies={"runtime": {"modules": [name]}})))
    for mode in ("debug", "release"):
        product = build(sdk, app, mode)
        result = subprocess.run([product], capture_output=True, timeout=15, cwd=product.parent)
        if (result.returncode, result.stdout, result.stderr) != (0, expected.encode(), b""):
            raise ValueError((mode, result))
        print(f"PASS {mode} {name}.{CASES[name]}", flush=True)


def service(sdk, work, name):
    app = work / name
    service_clients.stage(name, app)
    for mode in ("debug", "release"):
        product = build(sdk, app, mode, SERVICES[name])
        service_clients.verify(name, product, work)
        print(f"PASS {mode} hosted {name}", flush=True)


def main(sdk, work):
    if not __debug__:
        raise SystemExit("Preview oracles require Python assertions")
    work.mkdir()
    required = json.loads((QUALIFICATION / "wide_selection/module.json").read_text())["dependencies"]["runtime"]["modules"]
    expected = set(CASES) | set(SERVICES) | {"ui", "webview"}
    available = json.loads((sdk / "runtime_2/module.json").read_bytes())["modules"]
    if set(required) != expected or not expected.issubset(available):
        raise ValueError("Incomplete installed Wide selection")
    sources = {module: (source, output) for module, label, source, output in independent_modules.cases()
               if CASES.get(module) == label}
    if set(sources) != set(CASES):
        raise ValueError("Missing original preview fixture")
    failed = []
    for name in [*SERVICES, *CASES, "webview", "wide_selection"]:
        try:
            if name in SERVICES:
                service(sdk, work, name)
            elif name in CASES:
                preview_case(sdk, work, name, *sources[name])
            else:
                subprocess.run([sys.executable, "-Bu", QUALIFICATION / name / "check.py", sdk, work / name],
                               timeout=210, check=True)
                print("PASS", name, "original desktop oracle", flush=True)
        except (AssertionError, OSError, RuntimeError, ValueError, subprocess.SubprocessError):
            failed.append(name)
            traceback.print_exc()
    if failed:
        raise SystemExit(f"Failed installed Wide witnesses: {failed}")
    print("All twelve Wide modules exercised on", platform.machine(), flush=True)


if __name__ == "__main__":
    main(Path(sys.argv[1]).resolve(strict=True), Path(sys.argv[2]).absolute())
