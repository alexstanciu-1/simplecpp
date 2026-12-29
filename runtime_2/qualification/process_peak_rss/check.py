"""Qualify both opt-in process RSS roles from a fresh staged compiler."""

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
catalog = staged / "runtime_2/module.json"
environment = dict(os.environ, XDEBUG_MODE="off")
php = os.getenv("PHP", "php8.5")
launcher = (php, staged / "scpp")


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
current_client = app("current-rss", '''
function flag_once(bool $flag): bool { echo "F"; return $flag; }

echo memory_get_usage(), "|";
echo memory_get_usage(flag_once(false)), "|";
echo memory_get_usage(flag_once(true)), "|";
memory_get_usage(flag_once(false));
''', ("process",))
original_catalog = catalog.read_bytes()
run(*launcher, "check", current_client, expected=1, diagnostic=b"Unknown submodule: runtime::process")
publisher = staged / "publish_process_peak_rss.php"
standalone = work / "ordinary"
standalone_generation = run(php, publisher, standalone).strip().decode()
assert catalog.read_bytes() == original_catalog
ordinary = app("ordinary-only", "echo memory_get_peak_usage();",
               dependencies={"runtime-process": {"path": "../ordinary"}})
run(*launcher, "check", ordinary, expected=1, diagnostic=b"Unknown function: memory_get_peak_usage")
(ordinary / "main.phs").write_text("echo memory_get_usage();")
run(*launcher, "check", ordinary, expected=1, diagnostic=b"Unknown function: memory_get_usage")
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
    ("no-current-grant", "echo memory_get_usage();", (), b"Unknown function: memory_get_usage", "phs"),
    ("current-wrong-type", "echo memory_get_usage(1);", ("process",), b"requires bool_t", "phs"),
    ("private-current-host", "echo process_current_rss_pages();", ("process",), b"Unknown function: process_current_rss_pages", "phs"),
    ("private-current-export", r"echo process\current_rss();", ("process",), rb"Unknown function: process\current_rss", "phs"),
    ("current-cpp", "return memory_get_usage();", ("process",), b"Unknown function: memory_get_usage", "cpp"),
    ("child", 'process_start("unused", [], "", 0);', ("process",), b"Unknown function: process_start", "phs"),
    ("cpp", "return memory_get_peak_usage();", ("process",), b"Unknown function: memory_get_peak_usage", "cpp"),
):
    run(*launcher, "check", app(name, text, modules, extension=extension), expected=1, diagnostic=diagnostic)

package = staged / "runtime_2/process"
interface = package / generation / "interface.json"
interface_bytes = interface.read_bytes()
assert sha256(interface_bytes).hexdigest() == generation
metadata = json.loads(interface_bytes)
operations = {r"process\peak_rss", r"process\peak_rss_flag", r"process\current_rss", r"process\current_rss_flag"}
if "process-shell-pipe-v1" in metadata["services"]:
    operations.add(r"process\shell_output")
if "process-child-posix-v1" in metadata["services"]:
    operations.update("managed_child_" + name for name in ("start", "start_at", "poll", "wait", "stop", "result", "close"))
if "process-channel-posix-v1" in metadata["services"]:
    operations.update("channel_" + name for name in ("open", "step", "renew", "close"))
if "process-fragment-posix-v1" in metadata["services"]:
    operations.update("fragment_" + name for name in ("open", "register", "parse", "close"))
assert set(metadata["functions"]) == operations
for family in ("peak", "current"):
    assert metadata["functions"][f"process\\{family}_rss"]["parameters"] == []
    assert metadata["functions"][f"process\\{family}_rss_flag"]["parameters"] == [
        {"name": "real_usage", "mode": "value", "type": "bool"},
    ]
archive, = interface.parent.glob("*.a")
assert sha256(archive.read_bytes()).hexdigest() == archive.stem
run("clang", "-std=c17", "-Wall", "-Wextra", "-Werror", "-fPIC", "-shared", source / "trace.c", "-o", work / "trace.so")
run("clang", "-std=c17", "-Wall", "-Wextra", "-Werror", "-fPIC", "-shared",
    source / "current_trace.c", "-ldl", "-o", work / "current_trace.so")


expected_effects = {
    "mixed": b"H19456|FH0|FH|H-3072|FH9223372036854774784|HH-9223372036854775808:7168",
    "fail": b"H0|FH0|FH|H0|FH0|HH0:0",
    "recover": b"H19456|FH0|FH|H0|FH9223372036854774784|HH-9223372036854775808:7168",
}
def build_rss(application, profile, wanted, unwanted):
    arguments = ["--release"] if profile == "release" else []
    executable = Path(os.fsdecode(run(*launcher, "build", application, *arguments).strip()))
    manifest = json.loads((application / f".scpp/{profile}/compiler/generated/llvm-manifest.json").read_text())
    assert manifest["link_inputs"] == [str(archive)], manifest
    assert not any(manifest[key] for key in ("native_sources", "support_sources", "helper_calls", "bindings"))
    needed = [row.split(b"[", 1)[1].split(b"]", 1)[0] for row in
              run("readelf", "-d", executable).splitlines() if b"(NEEDED)" in row]
    assert needed == [b"libc.so.6"], needed
    undefined = run("nm", "-u", executable)
    assert all(symbol in undefined for symbol in wanted), undefined
    assert all(symbol not in undefined for symbol in unwanted), undefined
    initial = executable.stat()
    run(*launcher, "build", application, *arguments)
    warm = executable.stat()
    assert (initial.st_ino, initial.st_mtime_ns) == (warm.st_ino, warm.st_mtime_ns)
    return executable


def observe_current(executable):
    controls = [
        ("regular", "320 12 77\n", 49152, {}, "read:10 scan:1:12:ferror=0 release close:0"),
        ("page-size", "320 12", 786432, {"CURRENT_PAGESIZE": "65536"},
         "read:6 read:EOF scan:1:12:ferror=0 release close:0"),
        ("zero", "320 0 77", 0, {}, "read:8 scan:1:0:ferror=0 release close:0"),
        ("signed", "ignored\t-12suffix", -49152, {}, "read:17 scan:1:-12:ferror=0 release close:0"),
        ("wide positive", "320 9223372036854775807", (1<<63)-1, {"CURRENT_PAGESIZE":"1"},
         "read:23 read:EOF scan:1:9223372036854775807:ferror=0 release close:0"),
        ("wide negative", "320 -9223372036854775808", -(1<<63), {"CURRENT_PAGESIZE":"1"},
         "read:24 read:EOF scan:1:-9223372036854775808:ferror=0 release close:0"),
        ("open ENOENT", "", 0, {"CURRENT_OPEN_ERROR": "2"}, ""),
        ("open ENOMEM", "", 0, {"CURRENT_OPEN_ERROR": "12"}, ""),
        ("page query failure", "320 12", 0, {"CURRENT_PAGESIZE": "-1"}, "release close:0"),
        ("zero page size", "320 12", 0, {"CURRENT_PAGESIZE": "0"}, "release close:0"),
        ("empty", "", 0, {}, "read:EOF scan:-1:0:ferror=0 release close:0"),
        ("invalid", "320 nope 77", 0, {}, "read:11 scan:0:0:ferror=0 release close:0"),
        ("read failure", "", 0, {"CURRENT_READ_ERROR": "1"}, "read:EIO scan:-1:0:ferror=1 release close:0"),
        ("read failure after first token", "320 ", 0, {"CURRENT_READ_ERROR": "1"},
         "read:4 read:EIO scan:-1:0:ferror=1 release close:0"),
        ("read failure after assignment", "320 12", 49152, {"CURRENT_READ_ERROR": "1"},
         "read:6 read:EIO scan:1:12:ferror=1 release close:0"),
        ("read failure past delimiter", "320 12 77", 49152, {"CURRENT_READ_ERROR": "1"},
         "read:9 scan:1:12:ferror=0 release close:0"),
        ("close failure", "320 12 77", 49152, {"CURRENT_CLOSE_ERROR": "1"},
         "read:9 scan:1:12:ferror=0 release close:-1"),
        ("close failure without assignment", "320 nope 77", 0, {"CURRENT_CLOSE_ERROR": "1"},
         "read:11 scan:0:0:ferror=0 release close:-1"),
        ("suppressed token exceeds input buffer", "3"*9000 + " 12 rest", 49152, {},
         "read:8192 read:816 scan:1:12:ferror=0 release close:0"),
    ]
    tracer = str(work / "current_trace.so")
    for label, sample, amount, settings, tail in controls:
        env = dict(environment, LD_PRELOAD=tracer, CURRENT_SAMPLE=sample, **settings)
        result = subprocess.run([executable], capture_output=True, timeout=5, env=env)
        expected = f"H{amount}|FH{amount}|FH{amount}|FH".encode()
        trace = (["open:r", "page:30"] + tail.split()) * 4
        assert (result.returncode, result.stdout, result.stderr.decode().splitlines()) == (0, expected, trace), (label, result)


current_symbols = (b"fopen@", b"fclose@", b"sysconf@", b"__isoc99_fscanf@GLIBC_2.7")
peak_symbols = (b"getrusage@GLIBC_2.2.5",)
for profile in ("debug", "release"):
    peak = build_rss(client, profile, peak_symbols, current_symbols)
    current = build_rss(current_client, profile, current_symbols, peak_symbols)
    for mode, expected in expected_effects.items():
        assert run(peak, preload=mode) == expected
    observe_current(current)
    print(profile, "actual PHP RSS roles, host call order, exact archive input and libc-only linkage passed")

failing_flag = app("failing-flag", '''
function failing_flag(): bool { echo "F"; throw new Exception("flag failure"); }

try { memory_get_peak_usage(failing_flag()); }
catch (Exception $expected) { echo "|", $expected->get_message(); }
''', ("process",))
flag_program = Path(os.fsdecode(run(*launcher, "build", failing_flag).strip()))
assert run(flag_program, preload="mixed") == b"F|flag failure"
current_flag = (failing_flag / "main.phs").read_text().replace("memory_get_peak_usage", "memory_get_usage")
(failing_flag / "main.phs").write_text(current_flag)
flag_program = Path(os.fsdecode(run(*launcher, "build", failing_flag).strip()))
flag_result = subprocess.run([flag_program], capture_output=True, timeout=5,
                             env=dict(environment, LD_PRELOAD=str(work / "current_trace.so")))
assert (flag_result.returncode, flag_result.stdout, flag_result.stderr) == (0, b"F|flag failure", b""), flag_result

both = app("both", 'echo memory_get_usage(), "|", memory_get_peak_usage();', ("process",))
both_program = build_rss(both, "debug", (*current_symbols, *peak_symbols), ())
samples = run(both_program).split(b"|")
assert len(samples) == 2 and all(sample.isdigit() for sample in samples), samples

single = Path(os.fsdecode(run(*launcher, "build", app("single", "echo 7;")).strip()))
assert run(single, preload="mixed") == b"7"
single_symbols = run("nm", "-u", single)
assert all(symbol not in single_symbols for symbol in (*peak_symbols, *current_symbols))
pack_manifest = package / "module.json"
pack_bytes = pack_manifest.read_bytes()
saved_archive = archive.with_suffix(".missing")
try:
    archive.rename(saved_archive)
    for application in (client, current_client):
        run(*launcher, "check", application, expected=1, diagnostic=b"Missing or stale archive for runtime-process")
finally:
    saved_archive.rename(archive)
archive_bytes = archive.read_bytes()
try:
    archive.write_bytes(b"malformed archive")
    for application in (client, current_client):
        run(*launcher, "check", application, expected=1, diagnostic=b"Missing or stale archive for runtime-process")
finally:
    archive.write_bytes(archive_bytes)
try:
    interface.write_bytes(b"{broken")
    for application in (client, current_client):
        run(*launcher, "check", application, expected=1, diagnostic=b"Stale library interface: runtime-process")
finally:
    interface.write_bytes(interface_bytes)

for label, change, reason in (
    ("wrong ABI", lambda meta: meta["value_abis"].update(scalar="runtime_2-" + "0"*64),
     b"Incompatible canonical value ABI: runtime-process"),
    ("wrong peak flag label", lambda meta: meta["functions"][r"process\peak_rss_flag"]["parameters"][0].update(name="other"),
     b"Incompatible Runtime 2 process RSS exports"),
    ("wrong current flag label", lambda meta: meta["functions"][r"process\current_rss_flag"]["parameters"][0].update(name="other"),
     b"Incompatible Runtime 2 process RSS exports"),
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
        for application in (client, current_client):
            run(*launcher, "check", application, expected=1, diagnostic=reason)
    finally:
        pack_manifest.write_bytes(pack_bytes)
    print(label, "rejected")

final = Path(os.fsdecode(run(*launcher, "build", client).strip()))
assert run(final, preload="recover") == expected_effects["recover"]
observe_current(Path(os.fsdecode(run(*launcher, "build", current_client).strip())))
facts_path = staged / "compiler/metadata/linux-x86_64.json"
facts_bytes = facts_path.read_bytes()
facts = json.loads(facts_bytes)
facts["external"]["process_current_scan"][0] = "__isoc23_fscanf"
bad_target = work / "wrong-scanner-target"
try:
    facts_path.write_text(json.dumps(facts))
    run(php, publisher, bad_target, expected=1, diagnostic=b"Incompatible Runtime 2 current RSS facts")
    assert not bad_target.exists()
finally:
    facts_path.write_bytes(facts_bytes)
print("scanner target mismatch rejected before publication")
print("role isolation and exact archive recovery passed")
