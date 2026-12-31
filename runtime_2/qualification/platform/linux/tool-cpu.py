"""Inspect native publisher and application jobs, then replay on an older CPU model."""

import json
from pathlib import Path
import platform
import re
import subprocess
import sys
import tempfile

from check import BASELINES, check_cpu, require

MODELS = {"x86_64": ("Nehalem", 62), "aarch64": ("cortex-a53", 183)}
TOOLS = ("php", "clang", "llvm-ar", "ld.lld", "ninja")


def verify_jobs(trace, cpu, profile):
    """Check actual Clang driver argv. cc1's internal target flags use different names."""
    objects = support = links = 0
    for line in trace.read_text().splitlines():
        match = re.search(r'execve\("([^"]*/clang(?:-\d+)?)", \[(.*)\], ', line)
        if not match:
            continue
        args = re.findall(r'"([^"]*)"', match[2])[1:]
        if "-cc1" in args or "-###" in args:
            continue
        compile_ir = "-c" in args and any(item.endswith(".ll") for item in args)
        compile_support = "-emit-llvm" in args and any(item.endswith((".c", ".cpp")) for item in args)
        link = any(item.startswith("llvm-objects/") and item.endswith(".o") for item in args)
        if not (compile_ir or compile_support or link):
            continue
        flags = [item for item in args if item.startswith("-m") or item in ("-Xclang", "-target-feature")]
        require(flags == ["-march=" + cpu], f"Unsafe or missing CPU selection in {match[1]}: {flags}")
        objects += compile_ir
        support += compile_support
        links += link
    require(objects > 0, "Missing traced LLVM object builds")
    if profile == "wide":
        require(support > 0, "Missing Wide C support builds")
    if profile == "application":
        require(links > 0, "Missing application link")
    print(f"{cpu}: {objects} LLVM objects, {support} support IR compilations, {links} application links")


def check_elf(path, machine):
    with path.open("rb") as stream:
        header = stream.read(20)
    require(header[:6] == b"\x7fELF\x02\x01" and int.from_bytes(header[18:20], "little") == machine,
            f"Wrong ELF target: {path}")
    # GNU properties describe required features only when present. They are not exhaustive.
    notes = subprocess.check_output(["readelf", "-Wn", path], text=True, env={"LC_ALL": "C"})
    for line in notes.splitlines():
        if "ISA needed:" in line:
            require(not re.search(r"x86-64-v[34]", line), f"{path}: {line}")
            print(path.name, line.strip())


def replay(sdk, publisher):
    arch = platform.machine()
    cpu = BASELINES[arch]
    check_cpu(arch, Path("/proc/cpuinfo").read_text())
    model, machine = MODELS[arch]
    metadata = json.loads((sdk / "compiler/metadata/installed-target.json").read_bytes())
    require(metadata["cpu"] == cpu and metadata["object"]["machine"] == machine, "Incorrect installed CPU")
    tools = sdk / "host-tools"
    manifest = json.loads((tools / "manifest.json").read_bytes())
    require(manifest["machine"] == arch, "Incorrect tools architecture")
    verify_jobs(publisher, cpu, manifest["profile"])
    emulate = ["qemu-" + arch + "-static", "-cpu", model]
    # Some QEMU 8.2 hosts crash constructing the guest maps file during PHP startup.
    maps = subprocess.run([*emulate, "/bin/cat", "/proc/self/maps"], stdout=subprocess.DEVNULL,
                          stderr=subprocess.PIPE)
    if maps.returncode:
        require(b"QEMU internal SIGSEGV" in maps.stderr, "Cannot read emulated memory map")
        print("::warning::QEMU /proc/self/maps failed. PHP CPU-model startup remains unverified.")
    for name in TOOLS:
        path = tools / "bin" / name
        check_elf(path, machine)
        if name == "php" and maps.returncode:
            continue
        args = ["-n", "-r", "echo PHP_VERSION, PHP_EOL;"] if name == "php" else ["--version"]
        result = subprocess.check_output([*emulate, path, *args], text=True)
        print(model, name, result.splitlines()[0])
    for pattern in ("extensions/*.so", "lib/*.so*"):
        for library in tools.glob(pattern):
            check_elf(library, machine)

    with tempfile.TemporaryDirectory() as work:
        launcher = ["env", "-i", "PATH=", sdk / "scpp"]
        subprocess.run([*launcher, "new", "baseline"], cwd=work, check=True)
        for profile in ("debug", "release"):
            flags = [] if profile == "debug" else ["--release"]
            trace = Path(work) / "starter.trace"
            product = subprocess.check_output([
                "strace", "-f", "-qq", "-s", "4096", "-e", "trace=execve", "-e", "status=successful",
                "-o", trace, *launcher, "build", "baseline", *flags], cwd=work, text=True).strip()
            verify_jobs(trace, cpu, "application")
            check_elf(Path(product), machine)
            require(subprocess.check_output([*emulate, product]) == b"Hello, world!\n", "Wrong starter output")
            print(model, profile, "starter executed")


if __name__ == "__main__":
    replay(Path(sys.argv[1]).resolve(strict=True), Path(sys.argv[2]))
