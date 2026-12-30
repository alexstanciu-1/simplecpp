"""Reconcile an extracted Linux package offline. This does not authenticate its origin."""

import argparse
from email.parser import Parser
import hashlib
import json
from pathlib import Path
import re

from inventory import ARM64_SERVICES, ARM64_SYSROOT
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
        expected = {f"sysroot{directory}/{name}" for directory, names in ARM64_SYSROOT.items() for name in names}
        if set(files) != expected:
            raise ValueError("Incomplete ARM64 cross sysroot")
        services = data.get("service_packages", {})
        owners = set()
        for soname, row in data.get("application_libraries", {}).items():
            owner = row["package"]["name"]
            if owner not in services or any(services[owner].get(k) != v for k, v in row["package"].items()):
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


def detached_files(root, data, wide):
    """Check the unpacked target, including notices excluded from the host-tools checksums."""
    if (data["format"] not in ("scpp-linux-arm64-core-v1", "scpp-linux-arm64-wide-v1")
            or data["triple"] != "aarch64-unknown-linux-gnu"):
        raise ValueError("Unexpected detached target identity")
    members = data["files"]
    actual = set()
    for path in root.rglob("*"):
        if path.is_symlink():
            raise ValueError(f"Symlink in detached target: {path}")
        if path.is_file() and path != root / "target.json":
            actual.add(path.relative_to(root).as_posix())
    if actual != set(members):
        raise ValueError(f"Unexpected detached members: {sorted(actual ^ set(members))}")
    # payload() already hashes every member of the private sysroot.
    for name in sorted(actual):
        if not name.startswith("sysroot/") and digest(root / name) != members[name]:
            raise ValueError(f"Changed detached member: {name}")
    identity = {"compiler/metadata/installed-target.json", "compiler/metadata/linux-arm64.json",
                "compiler/generated/fundamentals.json", "compiler/host/developer.php", "compiler/metadata/sdk_target.php"}
    if data["identity"] != {name: members[name] for name in identity}:
        raise ValueError("Changed detached compiler identity")
    if len(data["runtime_notices"]) != (4 if wide else 2):
        raise ValueError("Incomplete detached runtime notices")
    for name, checksum in data["notice_checksums"].items():
        if members.get("notices/" + name) != checksum:
            raise ValueError(f"Detached notice absent from payload: {name}")
    if any(members.get(name) != checksum for name, checksum in data["runtime_notices"].items()):
        raise ValueError("Detached runtime notice absent from payload")
    if wide:
        libraries = data["application_libraries"]
        if set(libraries) != ARM64_SERVICES or any(row["package"]["architecture"] != "arm64" for row in libraries.values()):
            raise ValueError("Expected ten detached ARM64 companions")
    elif any(key in data for key in ("application_libraries", "service_packages", "regex")):
        raise ValueError("Unexpected Wide dependency in detached Core")


def compare_core(data, core):
    """Reconcile the Wide expansion with the exact independently unpacked Core target."""
    if data["format"] != "scpp-linux-arm64-wide-v1" or core["format"] != "scpp-linux-arm64-core-v1":
        raise ValueError("Expected an ARM64 Wide and Core pair")
    for key in ("bundled", "packages", "compiler_sha256", "host", "triple"):
        if data[key] != core[key]:
            raise ValueError(f"Changed Core input in Wide: {key}")
    for key in ("common_license_sources", "notice_checksums"):
        if any(data[key].get(name) != row for name, row in core[key].items()):
            raise ValueError(f"Missing Core notice in Wide: {key}")
    original = {Path(name).name: checksum for name, checksum in core["runtime_notices"].items()}
    for name, checksum in data["runtime_notices"].items():
        source = {"LICENSE.timelib.rst": "LICENSE.rst", "LICENSE.unicode.txt": "LICENSE.unicode.txt"}.get(Path(name).name)
        if source and original.get(source) != checksum:
            raise ValueError(f"Different Core source and Wide runtime notices: {name}")


def host_requirements(root, data):
    """Check declared consumer inputs without resolving anything from the review host."""
    aliases = {"ar": "llvm-ar", "ld": "ld.lld", "ldd": "/usr/bin/ldd", "mv": "/usr/bin/mv", "rm": "/usr/bin/rm"}
    if data["machine"] == "x86_64":
        arm = Path(__file__).resolve().parents[1] / "arm64.sdk.json"
        aliases[json.loads(arm.read_bytes())["cross"]["linker"]] = "ld.lld"
    elif data["machine"] != "aarch64":
        raise ValueError("Unexpected Linux host machine")
    if data["aliases"] != aliases:
        raise ValueError("Missing or incorrect required tool aliases")
    for target in ("php", "clang", "ld.lld", "llvm-ar", "ninja"):
        path = root / "bin" / target
        if not path.is_file() or path.is_symlink() or not path.stat().st_mode & 0o111:
            raise ValueError(f"Missing packaged executable: {target}")
    companions = {"libm.so.6"}
    if data["profile"] == "wide":
        companions |= ARM64_SERVICES
    elif data["profile"] != "core":
        raise ValueError("Unexpected Linux SDK profile")
    if set(data["application_libraries"]) != companions:
        raise ValueError("Incorrect application companions")
    required = {"libc-bin", "coreutils", "diffutils", "tzdata", "bash", "dash"}
    for libraries in (data["external"], data["application_libraries"]):
        required.update(row["package"]["name"] for row in libraries.values())
    if data["prerequisites"] != sorted(required):
        raise ValueError("Incorrect external prerequisites")
    packages = root / "packages.txt"
    if packages.is_symlink() or packages.read_text().splitlines() != data["prerequisites"]:
        raise ValueError("Changed external prerequisites")


def cross_inputs(packages):
    """Include the GCC and glibc revisions named by Ubuntu's cross binary versions."""
    result = {}
    for package, row in packages.items():
        wrapper = row["source"]
        if wrapper == "cross-toolchain-base" and package in {"libc6-arm64-cross", "libc6-dev-arm64-cross"}:
            source = "glibc"
        elif re.fullmatch(r"gcc-[0-9]+-cross", wrapper) and package.startswith("libgcc-"):
            source = wrapper.removesuffix("-cross")
        else:
            raise ValueError(f"Unknown cross source: {package} from {wrapper}")
        match = re.fullmatch(r"([0-9a-zA-Z.+:~-]+)cross[0-9]+", row["version"])
        if not match or (source.startswith("gcc-") and not match[1].startswith(source[4:] + ".")):
            raise ValueError(f"Unexpected cross binary version: {package} {row['version']}")
        result[package] = (source, match[1])
    return result


def indexed(row):
    index = row["apt_index"]
    if index is None:
        return False
    if not (index["filename"].startswith("pool/") and re.fullmatch("[a-f0-9]{64}", index["sha256"])):
        raise ValueError(f"Invalid APT identity: {row['name']}")
    return True


def review(sdk, sources=None, core=None):
    detached = (sdk / "target.json").is_file()
    root = sdk if detached else sdk / "host-tools"
    data = json.loads((root / ("target.json" if detached else "manifest.json")).read_bytes())
    wide = data["format"] == "scpp-linux-arm64-wide-v1" if detached else data["profile"] == "wide"
    inventory(sdk, root, data, wide, install=False)
    count = payload(root, data, detached)
    if detached:
        detached_files(root, data, wide)
    else:
        host_requirements(root, data)
    if core is not None:
        core_report = review(core)
        compare_core(data, json.loads((core / "target.json").read_bytes()))
    groups = {}

    def record(row, role, source=None):
        name, version = source or (row["source"], row["source_version"])
        if not re.fullmatch(r"[a-z0-9][a-z0-9+.-]*", name) or not re.fullmatch(r"[0-9a-zA-Z.+:~-]+", version):
            raise ValueError(f"Invalid source identity: {name} {version}")
        key = f"{name}={version}"
        if key not in groups:
            groups[key] = {"packages": {}, "source_files": source_files(sources, name, version) if sources else None}
        binary = f"{row['name']}:{row['architecture']}={row['version']}"
        groups[key]["packages"].setdefault(binary, []).append(role)

    packages = data["packages"] | data.get("service_packages", {})
    missing = sorted(name for name, row in packages.items() if not indexed(row))
    if sorted(data["review"]["unindexed_packages"]) != missing:
        raise ValueError("Incomplete package index report")
    upstream = cross_inputs(data["packages"]) if detached else {}
    for name, row in sorted(packages.items()):
        if row["name"] != name:
            raise ValueError(f"Wrong package identity: {name}")
        record(row, "payload")
        if name in upstream:
            record(row, "cross-build-source", upstream[name])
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
        if receipt != regex["engine"] or receipt["origin"] != identity or not indexed(engine):
            raise ValueError("Mismatched PCRE2 package")
        if regex["unicode"]["sha256"] != data["runtime_notices"][regex["directory"] + "/LICENSE.unicode.txt"]:
            raise ValueError("Changed Unicode notice identity")
        record(engine, "static-engine")
    if core is not None:
        for key, group in core_report["sources"].items():
            larger = groups.get(key, {}).get("packages", {})
            for package, roles in group["packages"].items():
                if not set(roles).issubset(larger.get(package, [])):
                    raise ValueError(f"Missing Core source in Wide: {key} {package}")
    return {"format": "scpp-linux-source-review-v1", "inputs": count, "sources": groups,
            "receipt_sha256": digest(root / ("target.json" if detached else "manifest.json")),
            "unindexed_packages": data["review"]["unindexed_packages"], "runtime_notices": data["runtime_notices"]}


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("sdk", type=Path)
    parser.add_argument("--sources", type=Path, help="Local directory of source descriptors and their archives")
    parser.add_argument("--core", type=Path, help="Compare detached Wide with its extracted Core target")
    args = parser.parse_args()
    print(json.dumps(review(args.sdk.resolve(strict=True), args.sources, args.core), indent=2, sort_keys=True))
