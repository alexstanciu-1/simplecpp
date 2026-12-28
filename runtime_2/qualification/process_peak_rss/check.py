"""Qualify the opt-in peak RSS publisher from a fresh staged compiler."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

source = Path(__file__).resolve().parent
site, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
work.mkdir()
staged = work / "staged"
shutil.copytree(site, staged)
launcher = staged / "scpp"
catalog = staged / "runtime_2/module.json"
environment = dict(os.environ, XDEBUG_MODE="off")
php = os.getenv("PHP", "php8.5")


def run(*args, expected=0, diagnostic=b"", preload=False):
    env = environment | ({"LD_PRELOAD": str(work / "trace.so"), "PEAK_RSS_MODE": preload} if preload else {})
    got = subprocess.run(args, capture_output=True, timeout=15, env=env)
    assert got.returncode == expected, (args, got.returncode, got.stdout, got.stderr)
    assert diagnostic in got.stderr if diagnostic else not got.stderr, (args, got.stderr)
    return got.stdout


def app(name, body, modules=(), dependencies=None, extension="phs"):
    root = work / name
    root.mkdir()
    filename = f"main.{extension}"
    config = {"entry": filename, "sources": [filename]}
    if modules:
        config["dependencies"] = {"runtime": {"modules": modules}}
    if dependencies:
        config["dependencies"] = dependencies
    (root / "module.json").write_text(json.dumps(config))
    (root / filename).write_text(body)
    return root


client = app("peak-rss", '''
function flag_once(bool $flag): bool { echo "F"; return $flag; }

echo memory_get_peak_usage(), "|";
echo memory_get_peak_usage(flag_once(false)), "|";
memory_get_peak_usage(flag_once(true));
echo "|";
echo memory_get_peak_usage(), "|";
echo memory_get_peak_usage(flag_once(true)), "|";
$a = memory_get_peak_usage();
$b = memory_get_peak_usage();
echo $a, ":", $b;
''', ("process",))
original_catalog = catalog.read_bytes()
run(launcher, "check", client, expected=1, diagnostic=b"Unknown submodule: runtime::process")
publisher = staged / "publish_process_peak_rss.php"
standalone = work / "ordinary"
standalone_generation = run(php, publisher, standalone).strip().decode()
assert catalog.read_bytes() == original_catalog
ordinary = app("ordinary-only", "echo memory_get_peak_usage();",
               dependencies={"runtime-process": {"path": "../ordinary"}})
run(launcher, "check", ordinary, expected=1, diagnostic=b"Unknown function: memory_get_peak_usage")
generation = run(php, publisher, "--activate").strip().decode()
assert generation == standalone_generation
activated = json.loads(catalog.read_bytes())
expected_catalog = json.loads(original_catalog)
expected_catalog["modules"]["process"] = "process"
assert activated == expected_catalog
shutil.move(staged / "process", work / "detached-provider-source")

for name, text, modules, diagnostic, extension in (
    ("no-grant", "echo memory_get_peak_usage();", (), b"Unknown function: memory_get_peak_usage", "phs"),
    ("extra-argument", "echo memory_get_peak_usage(false, true);", ("process",), b"Argument count mismatch", "phs"),
    ("wrong-type", "echo memory_get_peak_usage(1);", ("process",), b"requires bool_t", "phs"),
    ("private-host", "echo process_peak_rss_kib();", ("process",), b"Unknown function: process_peak_rss_kib", "phs"),
    ("private-export", r"echo process\peak_rss();", ("process",), rb"Unknown function: process\peak_rss", "phs"),
    ("current-rss", "echo memory_get_usage();", ("process",), b"Unknown function: memory_get_usage", "phs"),
    ("child", 'process_start("unused", [], "", 0);', ("process",), b"Unknown function: process_start", "phs"),
    ("cpp", "return memory_get_peak_usage();", ("process",), b"Unknown function: memory_get_peak_usage", "cpp"),
):
    run(launcher, "check", app(name, text, modules, extension=extension), expected=1, diagnostic=diagnostic)

package = staged / "runtime_2/process"
interface = package / generation / "interface.json"
interface_bytes = interface.read_bytes()
assert sha256(interface_bytes).hexdigest() == generation
metadata = json.loads(interface_bytes)
assert set(metadata["functions"]) == {r"process\peak_rss", r"process\peak_rss_flag"}
assert metadata["functions"][r"process\peak_rss"]["parameters"] == []
assert metadata["functions"][r"process\peak_rss_flag"]["parameters"] == [
    {"name": "real_usage", "mode": "value", "type": "bool"},
]
archive, = interface.parent.glob("*.a")
assert sha256(archive.read_bytes()).hexdigest() == archive.stem
run("clang", "-std=c17", "-Wall", "-Wextra", "-Werror", "-fPIC", "-shared", source / "trace.c", "-o", work / "trace.so")

expected_effects = {
    "mixed": b"H19456|FH0|FH|H-3072|FH9223372036854774784|HH-9223372036854775808:7168",
    "fail": b"H0|FH0|FH|H0|FH0|HH0:0",
    "recover": b"H19456|FH0|FH|H0|FH9223372036854774784|HH-9223372036854775808:7168",
}
for release in (False, True):
    profile = "release" if release else "debug"
    arguments = ["--release"] if release else []
    executable = Path(os.fsdecode(run(launcher, "build", client, *arguments).strip()))
    manifest = json.loads((client / f".scpp/{profile}/compiler/generated/llvm-manifest.json").read_text())
    assert manifest["link_inputs"] == [str(archive)], manifest
    assert not any(manifest[key] for key in ("native_sources", "support_sources", "helper_calls", "bindings"))
    needed = [row.split(b"[", 1)[1].split(b"]", 1)[0] for row in
              run("readelf", "-d", executable).splitlines() if b"(NEEDED)" in row]
    assert needed == [b"libc.so.6"], needed
    assert b"getrusage@GLIBC_2.2.5" in run("nm", "-u", executable)
    for mode, expected in expected_effects.items():
        assert run(executable, preload=mode) == expected
    initial = executable.stat()
    run(launcher, "build", client, *arguments)
    warm = executable.stat()
    assert (initial.st_ino, initial.st_mtime_ns) == (warm.st_ino, warm.st_mtime_ns)
    print(profile, "actual PHP role, host call order, exact archive inputs and libc-only linkage passed")

failing_flag = app("failing-flag", '''
function failing_flag(): bool { echo "F"; throw new Exception("flag failure"); }

try { memory_get_peak_usage(failing_flag()); }
catch (Exception $expected) { echo "|", $expected->get_message(); }
''', ("process",))
flag_program = Path(os.fsdecode(run(launcher, "build", failing_flag).strip()))
assert run(flag_program, preload="mixed") == b"F|flag failure"

single = Path(os.fsdecode(run(launcher, "build", app("single", "echo 7;")).strip()))
assert run(single, preload="mixed") == b"7" and b"getrusage" not in run("nm", "-u", single)
pack_manifest = package / "module.json"
pack_bytes = pack_manifest.read_bytes()
saved_archive = archive.with_suffix(".missing")
try:
    archive.rename(saved_archive)
    run(launcher, "check", client, expected=1, diagnostic=b"Missing or stale archive for runtime-process")
finally:
    saved_archive.rename(archive)
archive_bytes = archive.read_bytes()
try:
    archive.write_bytes(b"malformed archive")
    run(launcher, "check", client, expected=1, diagnostic=b"Missing or stale archive for runtime-process")
finally:
    archive.write_bytes(archive_bytes)
try:
    interface.write_bytes(b"{broken")
    run(launcher, "check", client, expected=1, diagnostic=b"Stale library interface: runtime-process")
finally:
    interface.write_bytes(interface_bytes)

for label, change, reason in (
    ("wrong ABI", lambda meta: meta["value_abis"].update(scalar="runtime_2-" + "0"*64),
     b"Incompatible canonical value ABI: runtime-process"),
    ("wrong flag label", lambda meta: meta["functions"][r"process\peak_rss_flag"]["parameters"][0].update(name="other"),
     b"Incompatible Runtime 2 process peak RSS exports"),
):
    alternate = json.loads(interface_bytes)
    change(alternate)
    data = json.dumps(alternate).encode()
    digest = sha256(data).hexdigest()
    shutil.copytree(interface.parent, package / digest)
    (package / digest / "interface.json").write_bytes(data)
    updated = json.loads(pack_bytes)
    updated["publication"] = digest
    try:
        pack_manifest.write_text(json.dumps(updated))
        run(launcher, "check", client, expected=1, diagnostic=reason)
    finally:
        pack_manifest.write_bytes(pack_bytes)
    print(label, "rejected")

final = Path(os.fsdecode(run(launcher, "build", client).strip()))
assert run(final, preload="recover") == expected_effects["recover"]
print("role isolation and exact archive recovery passed")
