"""Check relocated host dependencies, referenced license texts and detached Wide link inputs."""

from copy import deepcopy
import json
from pathlib import Path
import shutil
import sys
import tempfile

sys.path.insert(0, str(Path(__file__).resolve().parents[3] / "platform/linux/tools"))
from bundle import libraries
from inventory import verify_links
from notices import inventory
from wide_target import service_inputs


def reject(reason, call):
    try:
        call()
    except ValueError as error:
        if reason not in str(error):
            raise
        print("Rejected:", error)
        return
    raise AssertionError(f"Expected rejection for {reason}")


def check(sdk):
    if (sdk / "target.json").exists():
        data = json.loads((sdk / "target.json").read_bytes())
        if data["format"] != "scpp-linux-arm64-core-v1":
            raise ValueError("Expected the detached Core target")
        inventory(sdk, sdk, data, False, install=False)
        if not data["packages"] or {item["package"] for item in data["bundled"].values()} != set(data["packages"]):
            raise ValueError("Detached payload does not match package inventory")
        if any(data["files"].get("notices/" + name) != checksum for name, checksum in data["notice_checksums"].items()):
            raise ValueError("Untracked ARM64 notice")
        print("Detached ARM64 Core packages:", *sorted(data["packages"]))
        print("Detached ARM64 notices:", *sorted(data["notice_checksums"]))
        return
    root = sdk / "host-tools"
    data = json.loads((root / "manifest.json").read_bytes())
    wide = data["profile"] == "wide"
    inventory(sdk, root, data, wide, install=False)
    verify_links(root, data, libraries)
    if (root / "packages.txt").read_text().splitlines() != data["prerequisites"]:
        raise ValueError("Changed external prerequisites")
    if len(data["application_libraries"]) != (11 if wide else 1):
        raise ValueError("Missing versioned application companion")
    if wide and not data["regex"]["package"]["apt_index"]["sha256"]:
        raise ValueError("Missing PCRE2 package evidence")
    required = {"datetime/timelib/LICENSE.rst", "regex/LICENSE.unicode.txt"}
    if not required.issubset(data["runtime_notices"]) or len(data["runtime_notices"]) != (5 if wide else 2):
        raise ValueError("Missing engine or source notice")
    incomplete = deepcopy(data)
    del incomplete["external"]["libc.so.6"]
    reject("Unclassified host library", lambda: verify_links(root, incomplete, libraries))
    incomplete = deepcopy(data)
    incomplete["prerequisites"].remove("libc6")
    reject("Missing external library package", lambda: verify_links(root, incomplete, libraries))
    with tempfile.TemporaryDirectory() as temp:
        stage = Path(temp)
        docs = stage / "notices"
        shutil.copytree(root / "notices", docs)
        (docs / "Apache-2.0").unlink()
        reject("Missing package notice", lambda: inventory(sdk, stage, data, wide, install=False))
        if wide and data["machine"] == "aarch64":
            (stage / "sysroot/usr/aarch64-linux-gnu/lib").mkdir(parents=True)
            data["service_packages"] = service_inputs(stage, data)
            inventory(sdk, stage, data, True, install=True)
            inventory(sdk, stage, data, True, install=False)
            print("ARM64 Wide links:", *sorted(data["service_packages"]))
            common = set()
            for item in data["service_packages"].values():
                common.update(data["common_license_references"].get(item["notice"]["path"], []))
            print("ARM64 Wide service notice references:", *sorted(common))
            (docs / "LGPL-3").unlink()
            reject("Missing package notice", lambda: inventory(sdk, stage, data, True, install=False))
    print("Runtime notices:", *sorted(data["runtime_notices"]))
    print("Relocated inventory passed", data["machine"], data["profile"])


if __name__ == "__main__":
    check(Path(sys.argv[1]).resolve(strict=True))
