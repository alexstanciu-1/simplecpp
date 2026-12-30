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


def bundle(sdk, root):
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
    for target, path in files.items():
        source = path.resolve(strict=True)
        owner = package(source)
        name = owner["name"]
        data["packages"][name] = owner
        destination = root / target
        destination.parent.mkdir(exist_ok=True)
        shutil.copy(source, destination)
        data["bundled"][target] = {"origin": str(source), "package": name, "sha256": digest(destination)}
    notices = root / "notices"
    notices.mkdir()
    for name in sorted(data["packages"]):
        shutil.copyfile(Path("/usr/share/doc") / name / "copyright", notices / f"{name}.copyright")
    for license_name in ("Apache-2.0", "LGPL", "LGPL-2", "LGPL-2.1"):
        shutil.copyfile(Path("/usr/share/common-licenses") / license_name, notices / license_name)
    data["aliases"] = {"ld": "ld.lld", "ar": "llvm-ar", "ldd": "/usr/bin/ldd",
                       "mv": "/usr/bin/mv", "rm": "/usr/bin/rm"}
    for alias, target in data["aliases"].items():
        (root / "bin" / alias).symlink_to(target)
    data["php"] = json.loads(run(root / "bin/php", "-n", "-d", "extension=" + str(root / "extensions/ctype.so"),
                                 "-r", "echo json_encode([PHP_VERSION,get_loaded_extensions()]);"))
    if not data["php"][0].startswith("8.5.") or "ctype" not in data["php"][1]:
        raise SystemExit("Expected PHP 8.5 CLI and ctype")
    data["prerequisites"] = sorted({"libc6-dev", "libgcc-13-dev", "libc-bin", "coreutils", "diffutils", "tzdata", "bash", "dash"} |
                                   {row["package"]["name"] for row in data["external"].values()})
    shutil.copyfile(Path(__file__).with_name("launcher.php"), root / "launcher.php")
    wrapper = Path(__file__).with_name("scpp")
    data["entry_points"] = {"scpp": digest(wrapper), "scpp-selector": digest(wrapper),
                            "scpp-selector.php": digest(sdk / "scpp-selector")}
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
    target = parser.parse_args().sdk.resolve(strict=True)
    if (any(not (target / name).is_file() or (target / name).is_symlink() for name in ("scpp", "scpp-selector"))
            or (target / "host-tools").exists() or (target / "scpp-selector.php").exists()):
        raise SystemExit("Expected a fresh staged SDK")
    with tempfile.TemporaryDirectory(dir=target) as work:
        bundle(target, Path(work))
