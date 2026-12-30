"""Detach a published ARM64 Core SDK from the native host package."""

import hashlib
import json
from pathlib import Path
import shutil


def compiler_identity(sdk, digest):
    compiler = sdk / "compiler"
    sources = {path.relative_to(compiler).as_posix(): digest(path) for path in sorted(compiler.rglob("*.php"))
               if path.relative_to(compiler).parts[0] != "generated"}
    return hashlib.sha256(json.dumps(sources, sort_keys=True).encode()).hexdigest()


def detach(sdk, root, data, digest):
    if data["machine"] != "x86_64" or data["profile"] not in ("core", "wide"):
        return
    data["compiler_sha256"] = compiler_identity(sdk, digest)
    (sdk / "targets").mkdir(exist_ok=True)
    for name in ("manage-target", "manage-target.php", "targets.php", "target_install.php", "android.php"):
        shutil.copy(Path(__file__).with_name(name), root / name)
    if "optional" not in data:
        return
    target = sdk / "targets/linux-arm64"
    (root / "sysroot").rename(target / "sysroot")
    receipt = data.pop("optional")["linux-arm64"]
    receipt.update(format="scpp-linux-arm64-core-v1", host=data["native"], compiler_sha256=data["compiler_sha256"], packages={}, bundled={})
    for path in list(data["bundled"]):
        if path.startswith("sysroot/"):
            receipt["bundled"][path] = data["bundled"].pop(path)
    notices = target / "notices"
    notices.mkdir()
    for package in sorted({row["package"] for row in receipt["bundled"].values()}):
        details = data["packages"].pop(package)
        receipt["packages"][package] = details
        name = f"{package}.copyright"
        (root / "notices" / name).rename(notices / name)
        del data["notice_checksums"][name]
    for path in (root / "notices").iterdir():
        if path.suffix != ".copyright":
            shutil.copyfile(path, notices / path.name)
    for document in (data, receipt):
        document["review"] = dict(data["review"], unindexed_packages=sorted(
            name for name, row in document["packages"].items() if row["apt_index"] is None))
    files = {}
    for path in sorted(target.rglob("*")):
        relative = path.relative_to(target)
        if relative.parts[0].endswith("-build"):
            continue
        if path.is_symlink():
            raise SystemExit(f"Unexpected symlink in target: {relative}")
        if path.is_file():
            files[str(relative)] = digest(path)
    receipt["files"] = files
    (target / "target.json").write_text(json.dumps(receipt, sort_keys=True, indent=2) + "\n")
