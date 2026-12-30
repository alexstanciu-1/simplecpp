"""Audit source and archive notices and follow Ubuntu copyright file references."""

import hashlib
import json
from pathlib import Path
import re
import shutil


def sha(path):
    if path.is_symlink() or not path.is_file() or not path.stat().st_size:
        raise ValueError(f"Missing package notice: {path}")
    return hashlib.sha256(path.read_bytes()).hexdigest()


def runtime_notices(sdk, wide):
    result = {}
    for module, source, published in [
        ("regex", "regex/LICENSE.unicode.txt", "LICENSE.unicode.txt"),
        ("datetime-strtotime", "datetime/timelib/LICENSE.rst", "LICENSE.timelib.rst"),
    ]:
        # The detached Wide target contains only the published libraries.
        if (sdk / source).parent.is_dir():
            result[source] = sha(sdk / source)
        if not wide:
            continue
        base = sdk / "runtime_2" / module
        generation = json.loads((base / "module.json").read_bytes())["publication"]
        if not re.fullmatch("[a-f0-9]{64}", generation):
            raise ValueError(f"Unexpected {module} generation")
        path = base / generation / published
        checksum = sha(path)
        if source in result and result[source] != checksum:
            raise ValueError(f"Source and published notices differ for {module}")
        result[path.relative_to(sdk).as_posix()] = checksum
        if module == "regex":
            engine = path.with_name("LICENSE.pcre2.txt")
            result[engine.relative_to(sdk).as_posix()] = sha(engine)
            receipt = json.loads(path.with_name("pcre2-notice.json").read_bytes())
            if receipt["notice_sha256"] != sha(engine):
                raise ValueError("PCRE2 notice differs from the engine receipt")
    return result


def references(paths):
    result = {}
    for name, file in paths.items():
        text = file.read_text(encoding="utf-8", errors="replace")
        names = {item.rstrip(".") for item in re.findall(r"/usr/share/common-licenses/([A-Za-z0-9][A-Za-z0-9.+-]*)", text)}
        if names:
            result[name] = sorted(names)
    return result


def inventory(sdk, root, data, wide, *, install):
    """Use a separate list for each independently movable archive."""
    directory = root / "notices"
    runtime = runtime_notices(sdk, wide)
    packages = data["packages"] | data.get("service_packages", {})
    notices = {}
    for name, package in packages.items():
        item = package["notice"]
        if item["path"] != f"notices/{name}.copyright" or sha(root / item["path"]) != item["sha256"]:
            raise ValueError(f"Incorrect package copyright: {name}")
        notices[item["path"]] = root / item["path"]
    if {file.name for file in directory.glob("*.copyright")} != {file.name for file in notices.values()}:
        raise ValueError("Untracked package copyright file")
    links = references(notices | {name: sdk / name for name in runtime})
    for name in sorted({item for items in links.values() for item in items}):
        destination = directory / name
        if install:
            original = Path("/usr/share/common-licenses") / name
            if not destination.exists():
                shutil.copyfile(original, destination)
            if original.read_bytes() != destination.read_bytes():
                raise ValueError(f"Changed common license text: {name}")
        sha(destination)
    expected = {"runtime_notices": runtime, "common_license_references": links,
                "notice_checksums": {path.name: sha(path) for path in sorted(directory.iterdir())}}
    if install:
        data.update(expected)
    elif any(data.get(key) != value for key, value in expected.items()):
        raise ValueError("Installed notices differ from the package receipt")
