"""Reconcile an extracted Linux package offline. This does not authenticate its origin."""

import argparse
from email.parser import Parser
import hashlib
import json
from pathlib import Path
import re

from notices import inventory


def digest(path):
    if path.is_symlink() or not path.is_file():
        raise ValueError(f"Missing regular package input: {path}")
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def source_files(directory, name, version):
    """Check all files against a locally supplied Debian source descriptor, without unpacking."""
    filename = f"{name}_{version.split(':')[-1]}.dsc"
    descriptor = directory / filename
    result = {filename: digest(descriptor)}
    text = descriptor.read_text()
    if text.startswith("-----BEGIN PGP SIGNED MESSAGE-----"):
        text = text.partition("\n\n")[2].partition("\n-----BEGIN PGP SIGNATURE-----")[0]
    fields = Parser().parsestr(text)
    if (fields.get_all("Source") != [name] or fields.get_all("Version") != [version]
            or len(fields.get_all("Checksums-Sha256", [])) != 1):
        raise ValueError(f"Wrong source descriptor: {filename}")
    for row in fields["Checksums-Sha256"].strip().splitlines():
        checksum, size, member = row.split()
        if member in result or not re.fullmatch(r"[a-zA-Z0-9][a-zA-Z0-9.+_~-]*", member):
            raise ValueError(f"Invalid source member: {member}")
        path = directory / member
        if digest(path) != checksum or path.stat().st_size != int(size):
            raise ValueError(f"Source input differs from {filename}: {member}")
        result[member] = checksum
    if len(result) == 1:
        raise ValueError(f"No source members: {filename}")
    return result


def payload(root, data, detached):
    """Match every copied binary and link input to its declared package, including Wide DSOs."""
    files = data["bundled"].copy()
    if {row["package"] for row in files.values()} != set(data["packages"]):
        raise ValueError("Bundled package list differs from payload")
    if detached:
        services = data.get("service_packages", {})
        owners = set()
        for soname, row in data.get("application_libraries", {}).items():
            owner = row["package"]["name"]
            if any(services[owner][k] != v for k, v in row["package"].items()):
                raise ValueError(f"Incorrect companion source identity: {soname}")
            owners.add(owner)
            path = "sysroot/usr/aarch64-linux-gnu/lib/" + soname
            files[path] = dict(row, input_sha256=row["sha256"])
        if owners != set(services):
            raise ValueError("Companion package list differs from payload")
    found = set()
    aliases = {}
    for prefix in (["sysroot"] if detached else ["bin", "lib", "extensions"]):
        for path in (root / prefix).rglob("*"):
            name = path.relative_to(root).as_posix()
            if path.is_symlink():
                if path.parent != root / "bin":
                    raise ValueError(f"Untracked tool link: {name}")
                aliases[path.name] = str(path.readlink())
            elif path.is_file():
                found.add(name)
    if aliases != data.get("aliases", {}):
        raise ValueError("Missing or altered tool aliases")
    if found != set(files):
        raise ValueError(f"Untracked or missing package inputs: {sorted(found ^ set(files))}")
    for name in sorted(found):
        path = root / name
        shipped = digest(path)
        if shipped != files[name]["sha256"] or (detached and data["files"].get(name) != shipped):
            raise ValueError(f"Incorrect installed digest: {name}")
        original = shipped
        if not detached and path.name == "libc.so":
            change = data["libc_linker_script"]
            binding = b"-l:libc_nonshared.a"
            source = f"/usr/lib/{data['machine']}-linux-gnu/libc_nonshared.a".encode()
            script = path.read_bytes()
            original = hashlib.sha256(script.replace(binding, source)).hexdigest()
            if script.count(binding) != 1 or change != {"binding": binding.decode(), "original_sha256": original}:
                raise ValueError("Unexpected libc linker script transformation")
        if original != files[name]["input_sha256"]:
            raise ValueError(f"Incorrect package input digest: {name}")
    return len(files)


def review(sdk, sources=None):
    detached = (sdk / "target.json").is_file()
    root = sdk if detached else sdk / "host-tools"
    data = json.loads((root / ("target.json" if detached else "manifest.json")).read_bytes())
    wide = data["format"] == "scpp-linux-arm64-wide-v1" if detached else data["profile"] == "wide"
    inventory(sdk, root, data, wide, install=False)
    count = payload(root, data, detached)
    groups = {}

    def record(row, role):
        name, version = row["source"], row["source_version"]
        if not re.fullmatch(r"[a-z0-9][a-z0-9+.-]*", name) or not re.fullmatch(r"[0-9a-zA-Z.+:~-]+", version):
            raise ValueError(f"Invalid source identity: {name} {version}")
        key = f"{name}={version}"
        if key not in groups:
            groups[key] = {"packages": {}, "source_files": source_files(sources, name, version) if sources else None}
        binary = f"{row['name']}:{row['architecture']}={row['version']}"
        groups[key]["packages"].setdefault(binary, []).append(role)

    packages = data["packages"] | data.get("service_packages", {})
    missing = sorted(name for name, row in packages.items() if not row["apt_index"])
    if sorted(data["review"]["unindexed_packages"]) != missing:
        raise ValueError("Incomplete package index report")
    for name, row in sorted(packages.items()):
        if row["name"] != name:
            raise ValueError(f"Wrong package identity: {name}")
        record(row, "payload")
        notice = row["notice"]
        owner = notice["package"]
        if (owner["name"], owner["version"]) != (notice["owner"], notice["version"]):
            raise ValueError(f"Wrong notice owner: {name}")
        record(owner, notice["path"])
    for name, source in sorted(data["common_license_sources"].items()):
        record(source["package"], "notices/" + name)
    if wide:
        regex = data["regex"]
        generation = json.loads((sdk / "runtime_2/regex/module.json").read_bytes())["publication"]
        if regex["directory"] != "runtime_2/regex/" + generation:
            raise ValueError("Changed PCRE2 publication")
        receipt = json.loads((sdk / regex["directory"] / "pcre2-notice.json").read_bytes())
        engine = regex["package"]
        identity = f"{engine['name']}:{engine['architecture']} {engine['version']}"
        if receipt != regex["engine"] or receipt["origin"] != identity or not engine["apt_index"]:
            raise ValueError("Mismatched PCRE2 package")
        record(engine, "static-engine")
    return {"format": "scpp-linux-source-review-v1", "inputs": count, "sources": groups,
            "receipt_sha256": digest(root / ("target.json" if detached else "manifest.json")),
            "unindexed_packages": data["review"]["unindexed_packages"], "runtime_notices": data["runtime_notices"]}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("--sources", type=Path, help="Local directory of source descriptors and their archives")
    args = parser.parse_args()
    print(json.dumps(review(args.sdk.resolve(strict=True), args.sources), indent=2, sort_keys=True))
