"""Qualify shared receiver and result scratch reuse through the installed launcher."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import struct
import subprocess

from check import MATRIX, application_ir, probe_ir, project, rollback, run


def original_projects(work):
    wanted = {
        'presence_mixedUse/empty,?Box': 'return_empty',
        'presence_mixedUse/live,?Box': 'return_live',
        'presence_left/live,Box': 'compare_left',
        'presence_self/empty,?Box': 'compare_self',
    }
    projects = {}
    for line in run(['php', MATRIX, '--inventory']).splitlines():
        case = json.loads(line)
        if case['kind'] != 'case' or case['suite'] != 'presence' or case['id'] not in wanted:
            continue
        name = wanted[case['id']]
        app = work / name
        app.mkdir()
        source = case['source'].encode()
        assert hashlib.sha256(source).hexdigest() == case['sha256']
        (app / 'main.phs').write_bytes(source)
        (app / 'module.json').write_text(case['manifest'])
        projects[name] = app
    assert projects.keys() == set(wanted.values()), projects
    return projects


def inspect(sdk, app, mode, work):
    entry = application_ir(app, mode)
    ir = probe_ir(entry)
    script = Path(__file__).resolve().parents[1] / 'composition_plan.php'
    plan = json.loads(run(['php', script, sdk, app, work / (mode + '-plan'), mode]))['plans']['Duo::probe']
    assert plan['scratch_places'] == 4 and plan['scratch_limits'] == {'0': 1000}, plan
    aliases = dict(re.findall(r'^  (%s\d+) = getelementptr i8, ptr (%scratch\.s\d+), i64 0$', ir, re.M))
    eq = re.search(r'call i64 %eq1\(ptr (%s\d+), ptr (%s\d+)\)', ir)
    assert eq is not None, ir
    left, right = eq.groups()
    copies = re.findall(r'call i1 %op\.\d+\.fn\(ptr %d[01], ptr (%p[45]), ptr (%s\d+), i64 1\)', ir)
    assert [out for out, _ in copies] == ['%p4', '%p5'], ir
    first, second = (local for _, local in copies)
    committed = re.search(r'@llvm.memcpy.p0.p0.i64\(ptr %s0, ptr (%s\d+),', ir)
    assert committed is not None, ir
    branch_copy = committed[1]
    assert aliases[left] == aliases[branch_copy] == aliases[first] != aliases[right] == aliases[second], ir
    assert sorted(re.findall(r'alloca i8, i64 ([^,]+), align 8', ir)) == sorted(
        ['24', '%s0.width', aliases[left] + '.1.max']), ir
    assert '%s0.width = load i64, ptr %d0, align 8' in ir
    assert re.search(r'icmp ugt i64 %scratch\.s\d+\.1\.width, 24', ir), ir

    def drops(body):
        return re.findall(r'call void %drop\.[^\n]*\(ptr %\w+, ptr (%[sp]\d+), i64 1\)', body)

    assert drops(ir[eq.end():committed.start()])[:2] == [right, left], ir
    assert branch_copy not in drops(ir), ir  # The replacement commits ownership into %s0.
    failures = {}
    for stage, target, cleanup in [
        ('snapshot', second, [first, '%s0']),
        ('delivery', '%p5', ['%p4', second, first, '%s0']),
    ]:
        call = re.search(r'^  (%op\.\d+\.ok) = call i1 %op\.\d+\.fn\(ptr %d1, ptr '
                         + re.escape(target) + r', [^\n]+\n'
                         r'  br i1 \1, label %[^,]+, label %([\w.]+)\n\2:\n(.*?)^  br label', ir, re.M | re.S)
        assert call is not None and drops(call[3]) == cleanup, (stage, cleanup, ir)
        failures[stage] = call[1]
    return ir, failures


def deny_copy(app, mode, work, ir, failures):
    # Force the exact checked callback to fail before it writes, then run ordinary cleanup.
    # Neither a scalar copy nor a same-thread owner retain calls the allocator here.
    generated = app / '.scpp' / mode / 'compiler/generated'
    environment = dict(os.environ)
    environment.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')
    for stage, callback in failures.items():
        trial = work / (mode + '-denied-' + stage)
        inputs = trial / 'gen'
        inputs.mkdir(parents=True)
        injected = 0
        for unit in generated.glob('llvm-*.ll'):
            contents = unit.read_text()
            if ir in contents:
                refused, count = re.subn(r'^  ' + re.escape(callback) + r' = call i1 [^\n]+$',
                                         '  ' + callback + ' = icmp eq i1 true, false', ir, flags=re.M)
                assert count == 1, (unit, callback)
                contents = contents.replace(ir, refused)
                injected += 1
            (inputs / unit.name).write_text(contents)
        assert injected == 1, stage
        exe = rollback.compile_probe(trial, trial, True)
        result = subprocess.run([exe], capture_output=True, timeout=10, env=environment)
        assert result.returncode == 1, result
        assert result.stdout == b'armed|finally|2|77|drop2|drop1|', result
        assert result.stderr[:-16] == b'allocation_failed\n', result
        calls, live = struct.unpack('<qq', result.stderr[-16:])
        assert calls > 0 and live == 0, (stage, calls, live)


def verify(sdk, work):
    work.mkdir(parents=True)
    originals = original_projects(work)
    receiver = project(work, 'receiver')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        def build(app):
            return Path(run([sdk / 'scpp', 'build', app, *flags]).decode().strip())

        for app in originals.values():
            assert run([build(app)]) == b''
            probe_ir(application_ir(app, mode))
        executable = build(receiver)
        assert run([executable]) == b'armed|drop2|finally|1|23|drop1|'
        ir, failures = inspect(sdk, receiver, mode, work)
        deny_copy(receiver, mode, work, ir, failures)
        print(f'{mode} passed original empty/live, 2024-byte reservation bound, and both guarded failures.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
