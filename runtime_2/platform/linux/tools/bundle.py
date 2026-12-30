"""Produce a private Ubuntu host-tools trial alongside a fresh staged Runtime 2 SDK."""

import argparse
import functools
import hashlib
import json
from pathlib import Path
import platform
import re
import shutil
import subprocess
import tempfile

from inventory import record_inventory, verify_links
from notices import inventory
from target_package import detach


def run(*args):
    return subprocess.check_output(args, text=True).strip()


@functools.cache
def digest(path):
    with path.open("rb") as source:
        return hashlib.file_digest(source, "sha256").hexdigest()


@functools.cache
def package(path):
    owner = run("dpkg-query", "-S", str(path)).split(": ")[0]
    name, version, source, source_version, architecture = run(
        "dpkg-query", "-W", "-f=${Package} ${Version} ${source:Package} ${source:Version} ${Architecture}", owner
    ).split()
    return dict(name=name, version=version, source=source, source_version=source_version, architecture=architecture)


def libraries(path):
    listing = run("ldd", path)
    if "not found" in listing:
        raise SystemExit(listing)
    for line in listing.splitlines():
        match = re.fullmatch(r"\s*(?:(\S+) => )?(/.+) \(0x[0-9a-f]+\)", line)
        if match:
            source = Path(match[2]).resolve(strict=True)
            yield match[1] or source.name, source


def link_inputs(files, multiarch):
    # Clang discovers this directory beside its own executable on both Ubuntu hosts.
    relative = Path("lib/gcc") / multiarch / "13"
    for name in ("crtbegin.o", "crtbeginS.o", "crtendS.o", "libgcc.a", "libgcc_s.so"):
        files[str(relative / name)] = Path("/usr") / relative / name
    for name in ("Scrt1.o", "crti.o", "crtn.o", "libc_nonshared.a", "libpthread.a", "libc.so"):
        files[str(relative / name)] = Path("/usr/lib") / multiarch / name


def target_identity(target, identifier):
    return {name: digest(target / name) for name in (
        "compiler/metadata/installed-target.json", f"compiler/metadata/{identifier}.json",
        "compiler/generated/fundamentals.json", "compiler/host/developer.php", "compiler/metadata/sdk_target.php")}


def cross_target(sdk, files, data):
    target = sdk / "targets/linux-arm64"
    if not target.is_dir():
        return
    receipt = target / "compiler/metadata/installed-target.json"
    target_data = json.loads(receipt.read_text())
    if (platform.machine() != "x86_64" or target_data["id"] != "linux-arm64"
            or target_data["triple"] != "aarch64-unknown-linux-gnu"):
        raise SystemExit("Expected the ARM64 target for a Linux x86-64 host")
    # Keep Ubuntu's directory layout. LLD resolves absolute paths in its libc script
    # beneath --sysroot when the script is itself inside that sysroot.
    inputs = {
        "/usr/aarch64-linux-gnu/lib": ("Scrt1.o", "crti.o", "crtn.o", "libc_nonshared.a", "libpthread.a",
                                       "libc.so", "libc.so.6", "libm.so.6", "ld-linux-aarch64.so.1", "libgcc_s.so.1"),
        "/usr/lib/gcc-cross/aarch64-linux-gnu/13": ("crtbegin.o", "crtbeginS.o", "crtendS.o", "libgcc.a", "libgcc_s.so"),
    }
    for directory, names in inputs.items():
        for name in names:
            files[f"sysroot{directory}/{name}"] = Path(directory) / name
    data["optional"] = {"linux-arm64": {
        "triple": target_data["triple"],
        "identity": target_identity(target, "linux-arm64"),
    }}


def application_libraries(sdk, multiarch, wide):
    # Use the same versioned ELF names as the compiler, without development symlinks.
    names = {}
    for file in sorted((sdk / "compiler/metadata").glob("*.json")):
        if not wide and file.name != "numeric_power_math.json":
            continue
        service = json.loads(file.read_text())
        if not isinstance(service, dict) or "soname" not in service:
            continue
        name = service["soname"]
        path = Path("/usr/lib") / multiarch / name
        names[name] = {"package": package(path), "sha256": digest(path), "observed": str(path.resolve(strict=True))}
    return names


def bundle(sdk, root, engine_package=None):
    php = Path("/usr/bin/php8.5")
    extensions = Path(run(php, "-n", "-r", 'echo ini_get("extension_dir");'))
    llvm = Path("/usr/lib/llvm-18/bin")
    files = {"bin/php": php, "extensions/ctype.so": extensions / "ctype.so",
             "bin/clang": llvm / "clang", "bin/llvm-ar": llvm / "llvm-ar",
             "bin/ld.lld": llvm / "ld.lld", "bin/ninja": Path("/usr/bin/ninja")}
    data = {"format": "scpp-linux-host-tools-v1",
            "platform": platform.freedesktop_os_release()["PRETTY_NAME"], "machine": platform.machine(),
            "bundled": {}, "external": {}, "links": {}, "packages": {}}
    for target, path in list(files.items()):
        dependencies = {}
        for soname, source in libraries(path):
            dependencies[soname] = str(source)
            if soname.startswith(("libLLVM.so.", "libclang-cpp.so.")):
                files[f"lib/{soname}"] = source
            else:
                # A hosted runner may replace a resolved DSO without updating dpkg.
                # Select the clean image's prerequisite by its registered SONAME.
                alias = source.with_name(soname)
                registered = alias if alias.exists() else source
                data["external"][soname] = {"observed": str(source), "sha256": digest(source),
                                            "package": package(registered)}
        data["links"][target] = dependencies
    multiarch = platform.machine() + "-linux-gnu"
    link_inputs(files, multiarch)
    host = {"x86_64": "linux-x86_64", "aarch64": "linux-arm64"}[platform.machine()]
    if json.loads((sdk / "compiler/metadata/installed-target.json").read_text())["id"] != host:
        raise SystemExit("Package host and native target disagree")
    data["native"] = target_identity(sdk, host)
    cross_target(sdk, files, data)
    wide = "webview" in json.loads((sdk / "runtime_2/module.json").read_text())["modules"]
    data["profile"] = "wide" if wide else "core"
    loader = {"x86_64": "ld-linux-x86-64.so.2", "aarch64": "ld-linux-aarch64.so.1"}[data["machine"]]
    data["application_base"] = [loader, "libc.so.6"]
    data["application_libraries"] = application_libraries(sdk, multiarch, wide)
    for target, path in files.items():
        source = path.resolve(strict=True)
        owner = package(source)
        name = owner["name"]
        data["packages"][name] = owner
        destination = root / target
        destination.parent.mkdir(parents=True, exist_ok=True)
        if source.name == "libc.so" and not target.startswith("sysroot/"):
            # Use LLD's exact-file search for the adjacent static archive, retaining
            # the distribution script's native loader and libc.so.6 paths.
            original = source.read_text()
            binding = f"/usr/lib/{multiarch}/libc_nonshared.a"
            if original.count(binding) != 1:
                raise SystemExit("Unrecognized Ubuntu libc linker script")
            destination.write_text(original.replace(binding, "-l:libc_nonshared.a"))
            data["libc_linker_script"] = {"original_sha256": digest(source), "binding": "-l:libc_nonshared.a"}
        else:
            shutil.copy(source, destination)
        data["bundled"][target] = {"origin": str(source), "package": name, "sha256": digest(destination)}
    notices = root / "notices"
    notices.mkdir()
    for name in sorted(data["packages"]):
        shutil.copyfile(Path("/usr/share/doc") / name / "copyright", notices / f"{name}.copyright")
    data["aliases"] = {"ld": "ld.lld", "ar": "llvm-ar", "ldd": "/usr/bin/ldd",
                       "mv": "/usr/bin/mv", "rm": "/usr/bin/rm"}
    if data["machine"] == "x86_64" and not wide:
        data["aliases"]["ld.lld-18"] = "ld.lld"
    for alias, target in data["aliases"].items():
        (root / "bin" / alias).symlink_to(target)
    data["php"] = json.loads(run(root / "bin/php", "-n", "-d", "extension=" + str(root / "extensions/ctype.so"),
                                 "-r", "echo json_encode([PHP_VERSION,get_loaded_extensions()]);"))
    if not data["php"][0].startswith("8.5.") or "ctype" not in data["php"][1]:
        raise SystemExit("Expected PHP 8.5 CLI and ctype")
    data["prerequisites"] = sorted({"libc-bin", "coreutils", "diffutils", "tzdata", "bash", "dash"} |
                                   {row["package"]["name"] for row in data["external"].values()} |
                                   {row["package"]["name"] for row in data["application_libraries"].values()})
    for entry in ("launcher.php", "host.php"):
        shutil.copyfile(Path(__file__).with_name(entry), root / entry)
    wrapper = Path(__file__).with_name("scpp")
    data["entry_points"] = {"scpp": digest(wrapper), "scpp-selector": digest(wrapper),
                            "scpp-selector.php": digest(sdk / "scpp-selector")}
    record_inventory(sdk, root, data, digest, package, engine_package)
    detach(sdk, root, data, digest)
    inventory(sdk, root, data, wide, install=True)
    verify_links(root, data, libraries)
    (root / "manifest.json").write_text(json.dumps(data, sort_keys=True, indent=2) + "\n")
    (root / "packages.txt").write_text("\n".join(data["prerequisites"]) + "\n")
    (root / "SHA256SUMS").write_text("".join(
        f"{digest(path)}  {path.relative_to(root)}\n" for path in sorted(root.rglob("*"))
        if path.is_file() and not path.is_symlink()) + "".join(
            f"{value}  ../{name}\n" for name, value in data["entry_points"].items()))
    root.chmod(0o755)
    root.rename(sdk / "host-tools")
    (sdk / "scpp-selector").rename(sdk / "scpp-selector.php")
    for launcher in ("scpp", "scpp-selector"):
        shutil.copyfile(wrapper, sdk / launcher)
        (sdk / launcher).chmod(0o755)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("--pcre2-package", type=Path)
    args = parser.parse_args()
    target = args.sdk.resolve(strict=True)
    if (any(not (target / name).is_file() or (target / name).is_symlink() for name in ("scpp", "scpp-selector"))
            or (target / "host-tools").exists() or (target / "scpp-selector.php").exists()):
        raise SystemExit("Expected a fresh staged SDK")
    with tempfile.TemporaryDirectory(dir=target) as work:
        bundle(target, Path(work), args.pcre2_package)
