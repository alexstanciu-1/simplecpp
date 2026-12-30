"""Qualify producer-local source IDs from borrowed readonly registration facts."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess

from check import HERE, manifest, run
from projection_check import MODES, audit_build


TRACE = b'K:1:City:-1:0\nK:2:Towns:0:0\nK:3:Towns:1:29\nK:4:Towns:2:absent\n'
REJECTED = b'identity rejected\n'
NAME = b'equal counted town\0 shared name'
REPORT = struct.Struct('@NNN')
SOURCES = ['identity_consumer.phs', 'identity_producer.phs', 'traversal_sink.phs', 'traversal_dump.phs']


def expected(two_roots):
    roots = [(17, 0), (29, 6)] if two_roots else [(17, 0)]
    rows = cells = sequences = b''
    for root, offset in roots:
        rows += (f'R:{root}:-1:-1::Customer:absent\n'
                 f'R:{root}:{offset}:-1:Address:Address:absent\n'
                 f'R:{root}:{offset + 1}:-1:City:Town:0\n'
                 f'R:{root}:{offset}:0:Towns:Town:0\n'
                 f'R:{root}:{offset}:1:Towns:Town:29\n'
                 f'R:{root}:{offset}:2:Towns:Town:absent\n').encode()
        cell = b':-1:Name:S:' + str(len(NAME)).encode() + b':' + NAME + b'\n'
        cells += f'C:{offset}:-1:Id:I:8\nC:{offset + 2}'.encode() + cell
        cells += (f'C:{offset}:-1:Active:B:true\n'
                  f'C:{offset}:0:Codes:I:4\n'
                  f'C:{offset}:1:Codes:I:0\n').encode()
        for row in range(offset + 3, offset + 6):
            cells += f'C:{row}'.encode() + cell
        sequences += f'L:{offset}:Codes:2\nL:{offset}:Towns:3\n'.encode()
    return b'retired:3\n' + rows + cells + sequences


def project(root):
    manifest(root, name='selector_identity_reader', entry=SOURCES[0], general_api=True, sources=SOURCES)
    for name in SOURCES:
        shutil.copyfile(HERE / name, root / name)


def verify_borrow(manifest_path):
    data = json.loads(manifest_path.read_bytes())
    unit = manifest_path.parent / data['sources']['selector_identity_reader/identity_producer.phs']
    ir = unit.read_text()
    walk = ir.split('define i64 @fn_walk_registered_town(', 1)[1].split('\n}', 1)[0]
    occurrence = re.search(r'(%v\d+) = getelementptr %r_RegisteredTown, ptr %v\d+, i32 0, i32 1', walk)
    assert occurrence, walk
    view = occurrence[1]
    assert f'@fn_Q_18_TownIdentityReader_member_4_read(ptr {view},' in walk
    callback = ir.split('define { %ir_nullable_int64, i64 } @fn_Q_18_TownIdentityReader_member_4_read(', 1)[1].split('\n}', 1)[0]
    assert 'getelementptr %r_TownRegistration, ptr %p0, i32 0, i32 0' in callback
    run('opt-18', '-passes=verify', '-disable-output', unit)


def count_allocations(binary, interpose):
    prior = expected(False)
    expected_modes = {'alloc': b'ARM|GOT|FIN|' + expected(True), 'alloc_fail': b'ARM|GOT|' + REJECTED + b'FIN|' + prior}
    counts = []
    for mode, output in expected_modes.items():
        def measure(ordinal):
            env = os.environ | {'LD_PRELOAD': str(interpose), 'SCPP_PROJECTION_ALLOC_AT': str(ordinal)}
            result = subprocess.run([binary, mode], env=env, capture_output=True, timeout=5)
            count, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            assert live == 0 and denied == bool(ordinal), result
            return count, result.returncode, result.stdout, result.stderr[:-REPORT.size]

        count, status, stdout, stderr = measure(0)
        assert count and (status, stdout, stderr) == (0, output, b'')
        for ordinal in range(1, count + 1):
            _, status, stdout, stderr = measure(ordinal)
            assert (status, stdout, stderr) == (1, b'ARM|FIN|' + prior, b'allocation_failed\n'), (mode, ordinal, status, stdout, stderr)
        counts.append(count)
    return counts


def qualify(sdk, work):
    work.mkdir()
    app = work / 'typed reader'
    project(app)
    launcher = sdk / 'scpp'
    interpose = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        HERE / 'projection_alloc.c', '-o', interpose)
    for mode, flags in MODES:
        executable, record = audit_build(launcher, app, mode, flags, [])
        verify_borrow(record)
        assert run(executable, 'prior') == expected(False)
        assert run(executable, 'rows') == TRACE + expected(True)
        assert run(executable, 'fail') == TRACE + REJECTED + expected(False)
        assert run(executable, 'retry') == TRACE + REJECTED + TRACE + expected(True)
        success, late = count_allocations(executable, interpose)
        print(f'{mode} verified direct readonly field borrow and exact source IDs, retry, '
              f'and prior batches on {success} success-path and {late} late-throw allocation denials.', flush=True)

    negative = work / 'readonly denial'
    project(negative)
    source = negative / 'identity_producer.phs'
    source.write_text(source.read_text().replace(
        '$id = $registration->SourceId;',
        '$registration->SourceId = 777;\n        $id = $registration->SourceId;', 1))
    denied = subprocess.run([launcher, 'check', negative], capture_output=True, timeout=15)
    assert denied.returncode == 1 and not denied.stdout and b'Cannot modify readonly property SourceId' in denied.stderr, denied


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    qualify(args.sdk.resolve(), args.work.resolve())
