"""Publish the private embedded Android ABI as two independently installable offline sets."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import platform
import re
import shutil
import subprocess
import sys
import tempfile

from target_package import compiler_identity

ROOT = Path(__file__).resolve().parents[4]
MOBILE = ROOT / "runtime_2/qualification/mobile"
NDK = "27.2.12479018"
TARGETS = ("android-arm64-api33", "android-x86_64-api33", "android-x86_64-api35")


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def assemble(inputs, out, compiler, targets):
    """Only copy published Android inputs. The NDK remains external."""
    out.mkdir()
    records = {}
    catalog = json.loads((ROOT / "runtime_2/platform/embedded.json").read_bytes())["targets"]
    for target in targets:
        source = inputs / target
        archive = "libscpp_embedded_smoke_v1.a"
        manifest = json.loads((source / "manifest.json").read_bytes())
        if (manifest["target"] != target or manifest["triple"] != catalog[target]["triple"]
                or manifest["archive"] != archive or manifest["object_format"] != "elf"
                or not re.fullmatch("runtime_2-[0-9a-f]{64}", manifest["abi"])
                or manifest["sha256"] != digest(source / archive)):
            raise ValueError(f"Incompatible Android publication for {target}")
        records[target] = manifest["abi"]
        (out / target).mkdir()
        for file in ("manifest.json", "embedded_smoke.h", archive):
            shutil.copyfile(source / file, out / target / file)
    shutil.copyfile(MOBILE / "android/app/host.c", out / "host.c")
    files = {path.relative_to(out).as_posix(): digest(path) for path in sorted(out.rglob("*")) if path.is_file()}
    receipt = dict(format="scpp-android-embedded-v1", compiler_sha256=compiler, ndk=NDK, targets=records, files=files)
    (out / "target.json").write_text(json.dumps(receipt, sort_keys=True, indent=2) + "\n")


def publish(ndk, sdk, out):
    if out.exists() or out.is_symlink():
        raise SystemExit("Expected a new package directory")
    if not re.search(r"^Pkg\.Revision\s*=\s*" + re.escape(NDK) + r"\s*$",
                     (ndk / "source.properties").read_text(), re.M):
        raise SystemExit(f"Expected external Android NDK {NDK}")
    compiler = compiler_identity(sdk, digest)
    target = json.loads((sdk / "compiler/metadata/installed-target.json").read_bytes())["id"]
    for path in (sdk / "compiler").rglob("*.php"):
        name = path.relative_to(sdk)
        source = ROOT / name
        # The Windows stage selects a regular-file generator publication service.
        if target == "windows-x86_64" and name.as_posix() == "compiler/host/generator_publication.php":
            source = ROOT / "runtime_2/platform/windows/tools/generator_publication.php"
        if name.parts[1] != "generated" and digest(path) != digest(source):
            raise SystemExit(f"Compiler source differs from the packaged host: {name}")
    tag = {"Linux": "linux", "Darwin": "darwin", "Windows": "windows"}[platform.system()]
    suffix = ".exe" if tag == "windows" else ""
    tools = ndk / "toolchains/llvm/prebuilt" / (tag + "-x86_64") / "bin"
    env = dict(os.environ, SCPP_MOBILE_CLANG=str(tools / ("clang" + suffix)),
               SCPP_MOBILE_AR=str(tools / ("llvm-ar" + suffix)))
    with tempfile.TemporaryDirectory(dir=out.parent) as temp:
        stage = Path(temp)
        for target in TARGETS:
            subprocess.run([sys.executable, "-B", MOBILE / "publish.py", target, stage / target], env=env, check=True)
        result = stage / "packages"
        result.mkdir()
        assemble(stage, result / "baseline", compiler, TARGETS[:2])
        assemble(stage, result / "expanded", compiler, TARGETS)
        result.rename(out)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("ndk", type=Path)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("out", type=Path)
    args = parser.parse_args()
    publish(args.ndk.resolve(strict=True), args.sdk.resolve(strict=True), args.out.absolute())
