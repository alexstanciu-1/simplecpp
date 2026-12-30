"""Detach a published ARM64 Core SDK from the native host package."""

import json
from pathlib import Path
import shutil
import sys

from notices import inventory


TARGET_TOOLS = Path(__file__).resolve().parents[2] / "tools"
sys.path.insert(0, str(TARGET_TOOLS))
from sdk_identity import compiler_identity


def desktop_identity(sdk, core, data, identity, digest):
    """Allow only the WebView observation difference between same-source host profiles."""
    if (data["machine"] != "x86_64" or data["profile"] != "wide"
            or compiler_identity(core, digest) != data["compiler_sha256"]):
        raise ValueError("Expected the same compiler for the Core and Wide desktop hosts")
    native = data["native"]
    expected = identity(core, "linux-x86_64")
    descriptor = "compiler/metadata/installed-target.json"
    catalog = "compiler/generated/fundamentals.json"
    if {key for key, value in native.items() if expected[key] != value} != {descriptor, catalog}:
        raise ValueError("Incompatible Core and Wide desktop host identities")
    profiles = []
    for root, pins in ((sdk, native), (core, expected)):
        target = json.loads((root / descriptor).read_bytes())
        facts = json.loads((root / catalog).read_bytes())
        archive = target["source_services"]["runtime-platform"]["files"].pop("observation.a")
        if (archive != digest(root / "runtime_2/platform/observation.a")
                or facts.pop("sdk_target") != pins[descriptor]):
            raise ValueError("Unpinned desktop host observation or catalog")
        profiles.append((target, facts))
    if profiles[0] != profiles[1]:
        raise ValueError("Unexpected Core and Wide desktop profile differences")
    return expected


def detach(sdk, root, data, digest):
    if data["machine"] != "x86_64" or data["profile"] not in ("core", "wide"):
        return
    data["compiler_sha256"] = compiler_identity(sdk, digest)
    (sdk / "targets").mkdir(exist_ok=True)
    for name in ("manage-target", "manage-target.php", "targets.php"):
        shutil.copy(Path(__file__).with_name(name), root / name)
    for name in ("target_install.php", "android.php"):
        shutil.copyfile(TARGET_TOOLS / name, root / name)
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
    inventory(target, target, receipt, False, install=True)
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
