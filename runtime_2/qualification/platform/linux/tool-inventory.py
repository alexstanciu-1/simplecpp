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
from source_review import cross_inputs, detached_files, digest, host_requirements, indexed, payload, review, source_files


def reject(reason, call):
    try:
        call()
    except ValueError as error:
        if reason not in str(error):
            raise
        print("Rejected:", error)
        return
    raise AssertionError(f"Expected rejection for {reason}")


def source_fixture(stage):
    member = stage / "trial_1.tar.xz"
    member.write_bytes(b"input")
    descriptor = stage / "trial_1.dsc"
    descriptor.write_text(f"Source: trial\nVersion: 2:1\nChecksums-Sha256:\n {digest(member)} 5 {member.name}\n")
    checked = source_files(stage, "trial", "2:1")
    if checked != {member.name: digest(member), descriptor.name: digest(descriptor)}:
        raise ValueError("Incomplete source coverage")
    member.write_bytes(b"other")
    reject("Source input differs", lambda: source_files(stage, "trial", "2:1"))
    member.unlink()
    reject("Missing regular package input", lambda: source_files(stage, "trial", "2:1"))


def check(sdk):
    report = review(sdk)
    print("Source inventory:", json.dumps(report, sort_keys=True))
    if (sdk / "target.json").exists():
        data = json.loads((sdk / "target.json").read_bytes())
        if data["format"] != "scpp-linux-arm64-core-v1":
            raise ValueError("Expected the detached Core target")
        inventory(sdk, sdk, data, False, install=False)
        if not data["packages"] or {item["package"] for item in data["bundled"].values()} != set(data["packages"]):
            raise ValueError("Detached payload does not match package inventory")
        if any(data["files"].get("notices/" + name) != checksum for name, checksum in data["notice_checksums"].items()):
            raise ValueError("Untracked ARM64 notice")
        incomplete = deepcopy(data)
        del incomplete["files"]["notices/" + next(iter(data["notice_checksums"]))]
        reject("Unexpected detached members", lambda: detached_files(sdk, incomplete, False))
        incomplete = deepcopy(data)
        del incomplete["bundled"]["sysroot/usr/aarch64-linux-gnu/lib/crtn.o"]
        reject("Incomplete ARM64 cross sysroot", lambda: payload(sdk, incomplete, True))
        upstream = cross_inputs(data["packages"])
        if {name for name, _ in upstream.values()} != {"glibc", "gcc-13", "gcc-14"}:
            raise ValueError("Incomplete cross-build source coverage")
        for package, (source, version) in upstream.items():
            roles = report["sources"][f"{source}={version}"]["packages"]
            if not any(key.startswith(package + ":") and "cross-build-source" in value for key, value in roles.items()):
                raise ValueError(f"Missing cross-build source role: {package}")
        incomplete = deepcopy(data["packages"])
        incomplete["libc6-arm64-cross"]["version"] += ".wrong"
        reject("Unexpected cross binary version", lambda: cross_inputs(incomplete))
        broken = deepcopy(data["packages"]["libc6-arm64-cross"])
        broken["apt_index"] = {"filename": "pool/package.deb", "sha256": "bad"}
        reject("Invalid APT identity", lambda: indexed(broken))
        print("Detached ARM64 Core packages:", *sorted(data["packages"]))
        print("Detached ARM64 notices:", *sorted(data["notice_checksums"]))
        return
    root = sdk / "host-tools"
    data = json.loads((root / "manifest.json").read_bytes())
    wide = data["profile"] == "wide"
    inventory(sdk, root, data, wide, install=False)
    verify_links(root, data, libraries)
    incomplete = deepcopy(data)
    del incomplete["aliases"]["ld.lld-18" if data["machine"] == "x86_64" else "ld"]
    reject("Missing or incorrect required tool aliases", lambda: host_requirements(root, incomplete))
    incomplete = deepcopy(data)
    incomplete["prerequisites"].remove("tzdata")
    reject("Incorrect external prerequisites", lambda: host_requirements(root, incomplete))
    incomplete = deepcopy(data)
    del incomplete["application_libraries"]["libm.so.6"]
    reject("Incorrect application companions", lambda: host_requirements(root, incomplete))
    if wide and not data["regex"]["package"]["apt_index"]["sha256"]:
        raise ValueError("Missing PCRE2 package evidence")
    required = {"datetime/timelib/LICENSE.rst", "regex/LICENSE.unicode.txt"}
    if not required.issubset(data["runtime_notices"]) or len(data["runtime_notices"]) != (6 if wide else 2):
        raise ValueError("Missing engine or source notice")
    incomplete = deepcopy(data)
    del incomplete["external"]["libc.so.6"]
    reject("Unclassified host library", lambda: verify_links(root, incomplete, libraries))
    incomplete = deepcopy(data)
    incomplete["prerequisites"].remove("libc6")
    reject("Missing external library package", lambda: verify_links(root, incomplete, libraries))
    with tempfile.TemporaryDirectory() as temp:
        stage = Path(temp)
        source_fixture(stage)
        incomplete = deepcopy(data)
        del incomplete["bundled"]["bin/clang"]
        reject("Bundled package list differs", lambda: payload(root, incomplete, False))
        changed = deepcopy(data)
        changed["bundled"]["bin/clang"]["input_sha256"] = "0" * 64
        reject("Incorrect package input digest", lambda: payload(root, changed, False))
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
