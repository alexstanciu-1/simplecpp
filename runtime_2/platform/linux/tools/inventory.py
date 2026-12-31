"""Record installed package evidence for local review. This does not grant redistribution rights."""

import functools
import hashlib
import json
from pathlib import Path
import re
import subprocess
import tempfile


ARM64_SYSROOT = {
    "/usr/aarch64-linux-gnu/lib": ("Scrt1.o", "crti.o", "crtn.o", "libc_nonshared.a", "libpthread.a",
                                   "libc.so", "libc.so.6", "libm.so.6", "ld-linux-aarch64.so.1", "libgcc_s.so.1"),
    "/usr/lib/gcc-cross/aarch64-linux-gnu/13": ("crtbegin.o", "crtbeginS.o", "crtendS.o", "libgcc.a", "libgcc_s.so"),
}
ARM64_SERVICES = {"libcurl.so.4", "libfcgi.so.0", "libmariadb.so.3", "libgtk-3.so.0",
                  "libglib-2.0.so.0", "libgobject-2.0.so.0", "libgio-2.0.so.0", "libjson-glib-1.0.so.0",
                  "libjavascriptcoregtk-4.1.so.0", "libwebkit2gtk-4.1.so.0"}


@functools.cache
def package(path):
    def query(*args):
        return subprocess.check_output(args, text=True).strip()

    owner = query("dpkg-query", "-S", str(path)).split(": ")[0]
    name, version, source, source_version, architecture = query(
        "dpkg-query", "-W", "-f=${Package} ${Version} ${source:Package} ${source:Version} ${Architecture}", owner
    ).split()
    return dict(name=name, version=version, source=source, source_version=source_version, architecture=architecture)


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


def engine_inventory(deb, receipt, package, digest):
    """Tie the installed static engine and notice to one indexed Ubuntu binary package."""
    details = package(Path("/usr/include/pcre2.h")).copy()
    name = details["name"]
    identity = f"{name}:{details['architecture']} {details['version']}"
    if name != "libpcre2-dev" or receipt["origin"] != identity:
        raise ValueError("Unexpected PCRE2 producer package identity")
    indexed = archive_index({name: details}).get(name)
    if not indexed or digest(deb) != indexed["sha256"]:
        raise ValueError("PCRE2 package differs from the Ubuntu archive index")
    with tempfile.TemporaryDirectory() as work:
        subprocess.run(["dpkg-deb", "--extract", deb, work], check=True)
        archive, = Path(work).glob("usr/lib/*/libpcre2-8.a")
        notice = Path(work) / "usr/share/doc/libpcre2-dev/copyright"
        if digest(archive) != receipt["archive_sha256"] or digest(notice) != receipt["notice_sha256"]:
            raise ValueError("Installed PCRE2 archive or notice differs from the producer package")
    print(f"Static PCRE2 from {identity}, verified package {indexed['sha256']}")
    return dict(details, apt_index=indexed, roles=["static-engine"])


def record_inventory(sdk, root, data, digest, package, engine_package=None):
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
                             "owner": owner["name"], "version": owner["version"], "package": owner.copy()}
        details["apt_index"] = indexed.get(name)
        details["roles"] = sorted({"cross-link" if path.startswith("sysroot/") else
                                   "native-link" if path.startswith("lib/gcc/") else "host" for path in members})
        print(f"{name} {details['version']} from {details['source']} {details['source_version']} "
              f"notice={details['notice']['sha256']} indexed={name in indexed}")
    data["review"] = {"redistribution": "pending", "source_archives_included": False,
                      "unindexed_packages": sorted(packages.keys() - indexed.keys())}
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
        if engine_package:
            data["regex"]["package"] = engine_inventory(engine_package, receipt, package, digest)


def verify_links(root, data, libraries):
    """Match the relocated tools' actual dependency closure to the receipt."""
    private = {Path(path).name: root / path for path in data["bundled"] if Path(path).parent == Path("lib")}
    external = data["external"]
    if set(private) & set(external):
        raise ValueError("A host library cannot be both bundled and external")
    resolved = set()
    for file, recorded in data["links"].items():
        actual = dict(libraries(root / file))
        if set(actual) != set(recorded):
            raise ValueError(f"Changed host dependencies: {file}")
        for name, path in actual.items():
            if name in private:
                if path != private[name]:
                    raise ValueError(f"Expected bundled host library: {name}")
            elif name not in external or path.is_relative_to(root):
                raise ValueError(f"Unclassified host library: {name}")
            resolved.add(name)
    if resolved != set(private) | set(external):
        raise ValueError("Host library inventory differs from the resolved closure")
    owners = {item["package"]["name"] for item in [*external.values(), *data["application_libraries"].values()]}
    if not owners.issubset(data["prerequisites"]):
        raise ValueError("Missing external library package in the prerequisite list")
    loader = {"x86_64": "ld-linux-x86-64.so.2", "aarch64": "ld-linux-aarch64.so.1"}[data["machine"]]
    if (set(data["application_base"]) != {loader, "libc.so.6"} or set(data["application_base"]) - set(external)
            or "libm.so.6" not in data["application_libraries"]):
        raise ValueError("Missing Linux application loader, libc or numeric power dependency")
    print("Bundled host libraries:", *sorted(private))
    print("External host libraries:", *sorted(external))
    print("External application base:", *data["application_base"])
    print("External application companions:", *sorted(data["application_libraries"]))
