"""Verify a managed projected return field wider than the fixed shared slot."""

import argparse
import json
import os
from pathlib import Path
import re
import struct
import subprocess

from check import application_ir, project, rollback, run


COMMITTED = (b'armed|drop2|finally|1|35|' + b'new' * 10 + b'\0tail|'
             + b'replacement' * 3 + b'|drop1|')
RETAINED = (b'armed|finally|2|35|' + b'old' * 10 + b'\0keep|'
            + b'retained' * 4 + b'|drop2|drop1|')


def inspect(app, mode):
    entry = application_ir(app, mode)
    assert re.search(r'^@physical\.r_TextPair = private constant %physical \{i64 48, i64 8, '
                     r'ptr @compound\.acquire, ptr @compound\.retire,', entry, re.M)
    assert re.search(r'call i64 @fn_g\.probe\(ptr @physical\.shared, ptr @physical\.r_TextPair,', entry)
    probe = re.search(r'^define i64 @fn_g\.probe\([^\n]*\{\n(.*?)^\}', entry, re.M | re.S)
    assert probe is not None, 'Expected one shared probe definition'
    body = probe[1]
    snapshot = re.search(r'^  (%s\d+)\.width = load i64, ptr %d1, align 8\n'
                         r'  \1 = alloca i8, i64 \1\.width, align 8$', body, re.M)
    assert snapshot is not None
    delivery = re.search(r'^  (%op\.\d+\.ok) = call i1 %op\.\d+\.fn\(ptr %d1, ptr %p3, ptr '
                         + re.escape(snapshot[1]) + r', i64 1\)$', body, re.M)
    assert delivery is not None
    assert re.search(r'call i1 %op\.\d+\.fn\(ptr %d0, ptr %p2,', body[:delivery.start()])
    return probe[0], delivery[0], delivery[1]


def guarded_failure(app, mode, work):
    body, call, outcome = inspect(app, mode)
    generated = app / '.scpp' / mode / 'compiler/generated'
    trial = work / (mode + '-refused')
    inputs = trial / 'gen'
    inputs.mkdir(parents=True)
    denied = body.replace(call, '  ' + outcome + ' = icmp eq i1 true, false')
    changed = 0
    for unit in generated.glob('llvm-*.ll'):
        contents = unit.read_text()
        changed += contents.count(body)
        (inputs / unit.name).write_text(contents.replace(body, denied))
    assert changed == 1
    exe = rollback.compile_probe(trial, trial, True)
    environment = dict(os.environ)
    environment.setdefault('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')
    result = subprocess.run([exe], capture_output=True, timeout=10, env=environment)
    assert (result.returncode, result.stdout, result.stderr[:-16]) == (1, RETAINED, b'allocation_failed\n'), result
    calls, live = struct.unpack('<qq', result.stderr[-16:])
    assert calls > 0 and live == 0, (calls, live)
    return calls


def verify(sdk, work):
    work.mkdir(parents=True)
    app = project(work, 'managed_result')
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        executable = Path(run([sdk / 'scpp', 'build', app, *flags]).decode().strip())
        assert run([executable]) == COMMITTED
        plan = Path(__file__).resolve().parents[1] / 'composition_plan.php'
        prepared = json.loads(run(['php', plan, sdk, app, work / (mode + '-plan'), mode]))['plans']['probe']
        assert prepared['scratch_places'] == 5 and prepared['scratch_limits'] == {'0': 408, '1': 408}, prepared
        calls = guarded_failure(app, mode, work)
        print(f'{mode} 48-byte managed field, retained destination on denied delivery, {calls} allocations, zero live')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
