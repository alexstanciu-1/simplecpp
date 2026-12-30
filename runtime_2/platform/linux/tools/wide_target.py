"""Combine a qualified native ARM64 Wide publication with an x86-64 host's ARM64 Core sysroot."""

import argparse
import json
from pathlib import Path
import platform
import shutil
import tempfile

from bundle import digest, package, target_identity
from inventory import archive_index, check_installed
from target_package import compiler_identity
from notices import inventory


def service_inputs(destination, manifest):
    # The target runtime resolves the SONAME on its own system. Ship the producer's
    # actual ARM64 ELF for linking, without its transitive desktop environment.
    libraries = manifest["application_libraries"]
    target_lib = destination / "sysroot/usr/aarch64-linux-gnu/lib"
    expected = {"libm.so.6", "libcurl.so.4", "libfcgi.so.0", "libmariadb.so.3", "libgtk-3.so.0",
                "libglib-2.0.so.0", "libgobject-2.0.so.0", "libgio-2.0.so.0", "libjson-glib-1.0.so.0",
                "libjavascriptcoregtk-4.1.so.0", "libwebkit2gtk-4.1.so.0"}
    if set(libraries) != expected:
        raise SystemExit(f"Unexpected Wide companion set: {sorted(libraries)}")
    packages = {}
    for soname, observed in sorted(libraries.items()):
        if soname == "libm.so.6":
            continue  # The Core cross sysroot owns glibc and libm.
        path = Path("/usr/lib/aarch64-linux-gnu") / soname
        owner = package(path)
        source = path.resolve(strict=True)
        if observed["package"] != owner or observed["sha256"] != digest(source):
            raise SystemExit(f"ARM64 Wide library changed after publication: {soname}")
        with source.open("rb") as stream:
            header = stream.read(20)
        if header[:6] != b"\x7fELF\x02\x01" or header[16:20] != b"\x03\x00\xb7\x00":
            raise SystemExit(f"Not an ARM64 shared library: {soname}")
        name = owner["name"]
        check_installed(name, [source])
        shutil.copyfile(source, target_lib / soname)
        notice = (Path("/usr/share/doc") / name / "copyright").resolve(strict=True)
        notice_owner = package(notice)
        check_installed(notice_owner["name"], [notice])
        copied = destination / "notices" / f"{name}.copyright"
        shutil.copyfile(notice, copied)
        packages[name] = dict(owner, roles=["cross-link"], notice={
            "path": str(copied.relative_to(destination)), "sha256": digest(copied),
            "owner": notice_owner["name"], "version": notice_owner["version"], "package": notice_owner.copy()})
        print(f"ARM64 link input {soname} from {name} {owner['version']} {digest(source)}")
    indexed = archive_index(packages)
    for name, row in packages.items():
        row["apt_index"] = indexed.get(name)
    return packages


def assemble(core, wide, out):
    if platform.machine() != "aarch64":
        raise SystemExit("Run on the ARM64 producer that published Wide")
    manifest = json.loads((wide / "host-tools/manifest.json").read_text())
    receipt = json.loads((core / "target.json").read_text())
    if (manifest["machine"] != "aarch64" or manifest["profile"] != "wide"
            or receipt["format"] != "scpp-linux-arm64-core-v1"
            or receipt["compiler_sha256"] != compiler_identity(wide, digest)
            or manifest["native"] != target_identity(wide, "linux-arm64")):
        raise SystemExit("Expected a matching ARM64 Wide SDK and Core target")
    for path, checksum in receipt["files"].items():
        if path.startswith(("sysroot/", "notices/")) and digest(core / path) != checksum:
            raise SystemExit(f"Changed Core input: {path}")
    for directory in ("sysroot", "notices"):
        shutil.copytree(core / directory, out / directory)
    for directory in ("compiler", "runtime_2", "tools"):
        shutil.copytree(wide / directory, out / directory)
    services = service_inputs(out, manifest)
    receipt.update(format="scpp-linux-arm64-wide-v1", identity=manifest["native"],
                   regex=manifest["regex"], service_packages=services,
                   application_libraries={name: row for name, row in manifest["application_libraries"].items()
                                          if name != "libm.so.6"})
    receipt["review"]["unindexed_packages"] += sorted(name for name, item in services.items() if not item["apt_index"])
    inventory(out, out, receipt, True, install=True)
    receipt["files"] = {str(path.relative_to(out)): digest(path) for path in sorted(out.rglob("*")) if path.is_file()}
    (out / "target.json").write_text(json.dumps(receipt, sort_keys=True, indent=2) + "\n")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("core", type=Path)
    parser.add_argument("wide", type=Path)
    parser.add_argument("out", type=Path)
    args = parser.parse_args()
    if args.out.exists() or args.out.is_symlink():
        raise SystemExit("Expected a new target directory")
    with tempfile.TemporaryDirectory(dir=args.out.parent) as temp:
        stage = Path(temp)
        assemble(args.core.resolve(strict=True), args.wide.resolve(strict=True), stage)
        stage.chmod(0o755)
        stage.rename(args.out)
