"""Installed Wide replay using every independent preview source and its original oracle."""

import json
import os
from pathlib import Path
import platform
import shutil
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


def preview_case(sdk, work, name, label, source, expected):
    app = work / f"preview_{name}_{label}"
    app.mkdir()
    helpers = independent_modules.mysqli.HELPERS if (name, label) == ("mysqli", "sentinels") else ()
    if (name, label) == ("process", "fragments"):
        # Resolve the fixture's worker and PHP against the relocated SDK.
        source = source.replace(shutil.which("php"), str(sdk / "host-tools/bin/php"))
        source = source.replace(str(ROOT / "compiler/host/fragment_worker.php"),
                                str(sdk / "compiler/host/fragment_worker.php"))
    files = {"main.phs": source, **dict(helpers)}
    for path, content in files.items():
        (app / path).write_text(content)
    (app / "module.json").write_text(json.dumps(dict(name="app", entry="main.phs", general_api=True,
        sources=list(files), dependencies={"runtime": {"modules": [name]}})))
    for mode in ("debug", "release"):
        product = build(sdk, app, mode)
        if callable(expected):
            expected(product)
        else:
            independent_modules.execute(product, expected)
        print(f"PASS {mode} {name}.{label}", flush=True)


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
    cases = list(independent_modules.cases())
    expected = {name for name, *_ in cases}
    available = json.loads((sdk / "runtime_2/module.json").read_bytes())["modules"]
    if set(required) != expected or not expected.issubset(available):
        raise ValueError("Incomplete installed Wide selection")
    if len(cases) != 28 or len(expected) != 12:
        raise ValueError(f"Expected 28 independent fixtures across 12 modules, found {len(cases)} across {len(expected)}")
    if len(cases) != len({(name, label) for name, label, *_ in cases}):
        raise ValueError("Duplicate original preview fixture")
    failed = []

    def check(label, run, *args):
        try:
            run(*args)
        except (AssertionError, OSError, RuntimeError, ValueError, subprocess.SubprocessError):
            failed.append(label)
            traceback.print_exc()

    def desktop(name):
        subprocess.run([sys.executable, "-Bu", QUALIFICATION / name / "check.py", sdk, work / name],
                       timeout=210, check=True)
        print("PASS", name, "original desktop oracle", flush=True)

    for name in SERVICES:
        check(name, service, sdk, work, name)
    for name, label, source, output in cases:
        check(f"{name}.{label}", preview_case, sdk, work, name, label, source, output)
    for name in ("webview", "wide_selection"):
        check(name, desktop, name)
    if failed:
        raise SystemExit(f"Failed installed Wide witnesses: {failed}")
    print(f"All twelve Wide modules exercised on {platform.machine()}, {len(cases)} preview rows in both modes", flush=True)


if __name__ == "__main__":
    main(Path(sys.argv[1]).resolve(strict=True), Path(sys.argv[2]).absolute())
