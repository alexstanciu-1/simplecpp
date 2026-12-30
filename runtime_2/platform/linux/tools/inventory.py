"""Record installed package evidence for local review. This does not grant redistribution rights."""

import hashlib
import json
from pathlib import Path
import re
import subprocess


def archive_index(packages):
    # Read the producer's existing APT index offline. An older installed version
    # can survive after the corresponding .deb disappears from that index.
    requests = [f"{name}={row['version']}" for name, row in sorted(packages.items())]
    listing = subprocess.run(["apt-cache", "show", *requests], capture_output=True, text=True, check=False)
    indexed = {}
    for paragraph in listing.stdout.split("\n\n"):
        fields = dict(re.findall(r"^(Package|Version|Architecture|Filename|SHA256): (.+)$", paragraph, re.M))
        package = packages.get(fields.get("Package"))
        if (package and fields.get("Version") == package["version"]
                and fields.get("Architecture") == package["architecture"]
                and fields.get("Filename", "").startswith("pool/")
                and re.fullmatch("[a-f0-9]{64}", fields.get("SHA256", ""))):
            indexed[package["name"]] = {"filename": fields["Filename"], "sha256": fields["SHA256"]}
    return indexed


def check_installed(name, paths):
    # dpkg provides a legacy checksum for the installed payload. Independently
    # record SHA-256 for the input bytes and each shipped file in the manifest.
    listing = subprocess.check_output(["dpkg-query", "--control-show", name, "md5sums"], text=True)
    recorded = {filename: digest for digest, filename in (line.split("  ", 1) for line in listing.splitlines())}
    for path in paths:
        with path.open("rb") as stream:
            observed = hashlib.file_digest(stream, "md5").hexdigest()
        if observed != recorded.get(str(path.relative_to("/"))):
            raise SystemExit(f"Installed file does not match dpkg record for {name}: {path}")


def record_inventory(sdk, root, data, digest, package):
    packages = data["packages"]
    indexed = archive_index(packages)
    for name, details in sorted(packages.items()):
        members = {member: file for member, file in data["bundled"].items() if file["package"] == name}
        check_installed(name, [Path(file["origin"]) for file in members.values()])
        for file in members.values():
            file["input_sha256"] = digest(Path(file["origin"]))
        notice = Path("/usr/share/doc", name, "copyright").resolve(strict=True)
        owner = package(notice)
        check_installed(owner["name"], [notice])
        details["notice"] = {"path": f"notices/{name}.copyright", "sha256": digest(notice),
                             "owner": owner["name"], "version": owner["version"]}
        details["apt_index"] = indexed.get(name)
        details["roles"] = sorted({"cross-link" if path.startswith("sysroot/") else
                                   "native-link" if path.startswith("lib/gcc/") else "host" for path in members})
        print(f"{name} {details['version']} from {details['source']} {details['source_version']} "
              f"notice={details['notice']['sha256']} indexed={name in indexed}")
    data["review"] = {"redistribution": "pending", "source_archives_included": False,
                      "unindexed_packages": sorted(packages.keys() - indexed.keys())}
    data["notice_checksums"] = {file.name: digest(file) for file in sorted((root / "notices").iterdir())}
    if data["profile"] == "wide":
        regex = sdk / "runtime_2/regex"
        generation = regex / json.loads((regex / "module.json").read_text())["publication"]
        receipt = json.loads((generation / "pcre2-notice.json").read_text())
        notice = generation / "LICENSE.pcre2.txt"
        unicode = generation / "LICENSE.unicode.txt"
        if (receipt.get("format") != "runtime-2-pcre2-notice-v1" or not receipt.get("origin")
                or receipt.get("notice_sha256") != digest(notice)
                or not re.fullmatch("[a-f0-9]{64}", receipt.get("archive_sha256", ""))):
            raise SystemExit("Expected the installed PCRE2 engine receipt and matching notice")
        data["regex"] = {"directory": str(generation.relative_to(sdk)), "engine": receipt,
                         "unicode": {"version": "14.0.0", "sha256": digest(unicode)}}
