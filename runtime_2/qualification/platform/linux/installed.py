"""Run an installed Wide package in a fresh directory, including the standalone product."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile

from check import check_host

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("environment", choices=("linux", "wsl2"))
parser.add_argument("archive", type=Path)
parser.add_argument("sha256")
args = parser.parse_args()
check_host(args.environment, "x86_64")
with args.archive.open("rb") as source, tempfile.TemporaryDirectory() as work:
    if hashlib.file_digest(source, "sha256").hexdigest() != args.sha256:
        raise SystemExit("Incorrect Wide archive digest")
    source.seek(0)
    root = Path(work)
    with tarfile.open(fileobj=source, mode="r:gz") as payload:
        payload.extractall(root / "installed tools", filter="data")
    launcher = root / "installed tools/simplecpp/scpp"
    fixture = Path(__file__).resolve().parents[2] / "filesystem_stamp_cast"
    project = root / "stamp project"
    project.mkdir()
    for name in ("main.phs", "paths.phs"):
        shutil.copyfile(fixture / name, project / name)
    (project / "module.json").write_text(json.dumps({
        "name": "linux_stamp", "general_api": True, "sources": ["main.phs", "paths.phs"],
        "dependencies": {"runtime": {"modules": ["filesystem"]}},
    }))
    (root / "before").write_bytes(b"old")
    path = root / os.fsdecode(b"raw \\-\xff")
    path.write_bytes(b"a\x00\r\n\xff")
    os.utime(path, ns=(1700000000987654321,) * 2)
    (root / "alias").symlink_to(path.name)
    subprocess.run([launcher, "check", project], cwd=root, check=True)
    subprocess.run([launcher, "build", project], cwd=root, check=True)
    products = [p for p in (project / "build/debug").iterdir() if p.is_file() and os.access(p, os.X_OK)]
    if len(products) != 1:
        raise SystemExit(f"Unexpected products: {products}")
    launcher.parents[1].rename(root / "offline")
    for selected in ("alias", path.name):
        output = subprocess.check_output([products[0], "before", selected], cwd=root, env={"PATH": ""})
        if output != b"1:1700000000:5":
            raise SystemExit(f"Unexpected stamp output: {output!r}")
    print(f"{args.environment} installed Wide {args.sha256} stamp passed")
