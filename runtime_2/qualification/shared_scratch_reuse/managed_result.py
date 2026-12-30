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
MANAGED_WIDTH = 48
FRAME_BUDGET = 2048


def inspect(app, mode):
    entry = application_ir(app, mode)
    assert re.search(r'^@physical\.r_TextPair = private constant %physical \{i64 '
                     + str(MANAGED_WIDTH) + r', i64 8, '
                     r'ptr @compound\.acquire, ptr @compound\.retire,', entry, re.M)
    assert re.search(r'call i64 @fn_g\.probe\(ptr @physical\.shared, ptr @physical\.r_TextPair,', entry)
    probe = re.search(r'^define i64 @fn_g\.probe\([^\n]*\{\n(.*?)^\}', entry, re.M | re.S)
    assert probe is not None, 'Expected one shared probe definition'
    body = probe[1]
    delivery = re.search(r'^  (%op\.\d+\.ok) = call i1 %op\.\d+\.fn\(ptr %d1, ptr %p3, ptr '
                         r'(%[\w.]+), i64 1\)$', body, re.M)
    assert delivery is not None
    before_delivery = body[:delivery.start()]
    staged_b = delivery[2]
    acquisition = re.search(r'call i1 %op\.\d+\.fn\(ptr %d1, ptr ' + re.escape(staged_b)
                            + r', ptr %p1, i64 1\)', before_delivery)
    assert acquisition is not None
    staged_a = re.search(r'call i1 %op\.\d+\.fn\(ptr %d0, ptr %p2, ptr (%[\w.]+), i64 1\)', before_delivery)
    assert staged_a is not None
    aliases = dict(re.findall(r'^  (%[\w.]+) = getelementptr i8, ptr (%[\w.]+), i64 0$', body, re.M))
    a_storage = aliases.get(staged_a[1], staged_a[1])
    b_storage = aliases.get(staged_b, staged_b)
    if a_storage == b_storage:
        # A may be retired before acquiring B into the same backing. Require a
        # retirement in B's acquisition block, after A was delivered.
        labels = list(re.finditer(r'^[\w.]+:$', before_delivery[:acquisition.start()], re.M))
        assert labels and staged_a.end() < acquisition.start()
        start = max(labels[-1].end(), staged_a.end())
        assert re.search(r'call void %drop\.[\w.]+\(ptr %d0, ptr ' + re.escape(staged_a[1])
                         + r', i64 1\)', body[start:acquisition.start()])
    return probe[0], delivery[0], delivery[1]


def guarded_failure(app, mode, work):
    body, call, outcome = inspect(app, mode)
    generated = app / '.scpp' / mode / 'compiler/generated'
    trial = work / (mode + '-refused')
    inputs = trial / 'gen'
    inputs.mkdir(parents=True)
    # Deny only the emitted checked B delivery, before the callback writes.
    # The ordinary launcher result above is separate from this synthetic failure.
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
        assert prepared['record'] and MANAGED_WIDTH <= prepared['scratch_limits'].get('1', 0) <= FRAME_BUDGET, prepared
        calls = guarded_failure(app, mode, work)
        print(f'{mode} 48-byte managed field, retained destination on synthetic checked B delivery failure, '
              f'{calls} allocations, zero live')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
