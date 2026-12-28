"""Count every in-provider allocation denial through both installed result routes."""

from pathlib import Path
import os
import re
import struct
import subprocess
import sys

here = Path(__file__).resolve().parent
sys.path.insert(0, str(here.parent))
import rollback


def instrument(stage, work):
    sources = stage / "filesystem-build/library-llvm"
    instrumented = work / "counted-provider"
    instrumented.mkdir(exist_ok=True)
    provider_units = []
    bridges = 0
    for unit in sorted(sources.glob("*.ll")):
        data = unit.read_text()
        if "define internal i64 @filesystem.scan_framed(" in data:
            bridges += 1
            for call in ('opendir', 'readdir', 'closedir'):
                data = data.replace(f"@{call}(", f"@probe_{call}(")
            sections = re.split(r"(?=^define )", data, flags=re.M)
            entered = 0
            for index, section in enumerate(sections):
                if not section.startswith("define i64 @fn_Q_export_"):
                    continue
                section, count = re.subn(r"^entry:$", r"entry:\n  call void @witness_begin()", section, count=1, flags=re.M)
                assert count == 1, section[:120]
                entered += count
                section, count = re.subn(r"^  ret i64 ", "  call void @witness_end()\n  ret i64 ", section, flags=re.M)
                assert count, section[:120]
                sections[index] = section
            assert entered == 2, entered
            data = "".join(sections) + "\ndeclare void @witness_begin()\ndeclare void @witness_end()\n"
        placed = instrumented / ("provider-" + unit.name)
        placed.write_text(data)
        provider_units.append(placed)

    assert bridges == 1
    rollback.PROBE = rollback.PROBE.replace("define ptr @checked_malloc", (here / "probe-extra.ll").read_text() + "\ndefine ptr @checked_malloc")
    rollback.PROBE = rollback.PROBE.replace("  %after = add i64 %before, 1\n  store i64 %after, ptr @acquired", """  %inside = load i64, ptr @depth
  %active = icmp ne i64 %inside, 0
  %one = zext i1 %active to i64
  %after = add i64 %before, %one
  store i64 %after, ptr @acquired""")
    rollback.PROBE = rollback.PROBE.replace("  %deny = icmp eq i64 %limit, %after\n  br i1 %deny, label %error, label %allocate", """  %selected = icmp eq i64 %limit, %after
  %deny = and i1 %active, %selected
  br i1 %deny, label %injected, label %allocate
injected:
  %current = load i64, ptr @phase
  store i64 %current, ptr @failure.phase
  br label %error""")
    rollback.PROBE = rollback.PROBE.replace("  ret i32 %status\n}", """  %opened = call i64 @write(i32 2, ptr @opens, i64 8)
  %closed = call i64 @write(i32 2, ptr @closes, i64 8)
  %sample = call i64 @write(i32 2, ptr @failure.phase, i64 8)
  ret i32 %status
}""")
    return provider_units


def observe(executable, nth, eio):
    environment = dict(os.environ, ASAN_OPTIONS="halt_on_error=1:detect_leaks=0")
    if eio:
        environment["SCAN_FORCE_EIO"] = "1"
    got = subprocess.run([executable] + ["x"]*nth, capture_output=True, timeout=5, env=environment)
    prefix, binary = got.stderr[:-40], got.stderr[-40:]
    assert prefix == (b"allocation_failed\n" if nth else b""), (nth, got)
    assert got.returncode == int(nth != 0), (nth, got)
    attempts, live, opened, closed, phase = struct.unpack('<qqqqq',binary)
    assert live == 0 and opened == closed == 1 and attempts >= nth, (nth, attempts, live, opened, closed)
    return attempts, phase, got.stdout


def verify(stage, work, project, launcher):
    directory = work/'counted-listing'
    directory.mkdir()
    for name in ('long_name_with_a_retained_string_for_allocation_one',
                 'long_name_with_a_retained_string_for_allocation_two', 'z'):
        (directory/name).touch()
    probe = rollback.PROBE
    try:
        providers = instrument(stage, work)
        for role, error_slot in [('fs_scan', '$error, '), ('scandir', '')]:
            # Keep argument construction outside the measured provider scope.
            path = str(directory).replace('\\', '\\\\').replace('"', '\\"')
            trial = project(work, 'counted-'+role, f"""
$path string = "{path}";
$prior vector<string> = ["prior directory name backed by a managed string"];
try {{
    take($prior, {error_slot}$ok) = {role}($path);
    echo $ok ? "success|" : "ordinary failure|";
}} finally {{
    echo count($prior) === 1 && $prior[0] === "prior directory name backed by a managed string" ? "prior" : "new";
}}
""")
            subprocess.run(launcher(stage, trial), cwd=stage, check=True, capture_output=True, timeout=20)
            (trial/'gen').symlink_to(trial/'.scpp/debug/compiler/generated', target_is_directory=True)
            dest = trial/'probe'
            dest.mkdir()
            executable = rollback.compile_probe(trial, dest, True, providers)
            for eio in (False, True):
                total, _, normal = observe(executable, 0, eio)
                assert normal == (b"ordinary failure|prior" if eio else b"success|new"), (role, normal)
                phases = {1:0, 2:0}
                for nth in range(1, total+1):
                    _, phase, answer = observe(executable, nth, eio)
                    assert phase in phases and answer == b"prior", (role, nth, phase, answer)
                    phases[phase] += 1
                assert phases[1] > 0 and phases[2] > 0, (role, eio, phases)
                print(role, "late EIO" if eio else "success", total, "allocation failures, while open",
                      phases[1], "after close", phases[2], "prior owner preserved, no live blocks")
    finally:
        rollback.PROBE = probe
