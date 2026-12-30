"""Qualify shared hash values, identity keys, and remaining dense map inputs."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil

from check_nullable_int import PROFILES, REPORT, build, observe, reject, run
from check_nullable_map import snapshot


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'historical_keyed_transforms'
FILTER = b'filter:4|filter:0|filter:9|'
MAP = b'map:4|map:0|map:9|'
RECORD = b'record:1|record:8|record:4|'
IDENTITY = b'identity:1|identity:3|identity:2|'
TEXT_ROW = b'text:1|text:0|text:2|'
INITIAL_TEXT = b'heap-backed counted\x00record text'
ROW_ARGUMENTS = (0, 1, 2, 8, 9)
EXPECTED = (
    FILTER * 2 + MAP * 2 + b'keys|' + MAP * 2 + b'dense|filter:4|filter:-3|D8|D-3|filter prior|'
    b'map:4|map:-3|D8|D-3|keyed prior|map:4|map:-3|D8|D-3|dense prior|D0|D9|D4|retired|',
    RECORD * 2 + b'record:1|record:-3|record prior|',
    IDENTITY * 2 + b'identity:1|identity:-3|identity prior|identity retired|',
    TEXT_ROW * 4 + b'text:1|text:-3|text filter prior|text:1|text:-3|text map prior|' + INITIAL_TEXT + b'|2|',
    b'make:1|make:2|make:1|make:2|D2|D1|make:4|make:-3|D4|result prior|D2|D1|result retired|',
)
DROP_19 = b''.join(f'D{n}|'.encode() for n in range(19, 0, -1))
DROP_11 = b''.join(f'D{n}|'.encode() for n in range(11, 0, -1))
ALLOCATIONS = (
    ('filter', 19, b'D99|commit|state:19:1|' + DROP_19, b'state:1:99|' + DROP_19 + b'D99|'),
    ('map', 19, b'commit|state:19:11|' + DROP_19, b'state:1:99|' + DROP_19),
    ('identity', 19, b'commit|state:19:false|', b'state:1:true|'),
    ('map', 11, b'commit|state:11:11|' + DROP_11, b'state:1:99|' + DROP_11),
    ('record', 11, b'commit|state:11:11|', b'state:1:99|'),
    ('text', 11, b'commit|state:11|', b'state:1|prior:99:' + INITIAL_TEXT + b'|'),
    ('text', 11, b'commit|state:11:1|', b'state:1:99|'),
    ('make', 19, b'D99|commit|state:19:1|' + DROP_19, b'state:1:99|D99|'),
)


def observe_rows(program, expected=EXPECTED):
    for index, output in zip(ROW_ARGUMENTS, expected):
        observe(program, output, *(['row'] * index))


def verify_rollback(program, probe):
    counts = []
    for index, (callback, size, published, prior) in zip((3, 4, 5, 6, 7, 10, 11, 12), ALLOCATIONS):
        arguments = ['allocate'] * index
        visits = b''.join(f'{callback}:{n}|'.encode() for n in range(1, size + 1))

        def inject(ordinal):
            env = dict(os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal))
            result = run(program, *arguments, env=env)
            reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            return result, result.stderr[:-REPORT.size], reached, denied, live

        success, stderr, count, denied, live = inject(0)
        assert (success.returncode, success.stdout, stderr, denied, live) == (0, b'arm|' + visits + published, b'', 0, 0), success
        preserved = set()
        for ordinal in range(1, count + 1):
            failure, stderr, reached, denied, live = inject(ordinal)
            assert (failure.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failure
            assert reached >= ordinal and denied > 0, failure
            if b'arm|' not in failure.stdout:
                assert re.fullmatch(rb'(?:D\d+\|)*', failure.stdout), failure
                continue
            assert failure.stdout.endswith(prior), failure
            prefix = failure.stdout.removeprefix(b'arm|').removesuffix(prior)
            if callback == 'make':
                prefix, _, drops = prefix.partition(b'D')
                completed = prefix.count(b'|')
                retired = [int(value) for value in re.findall(rb'D(\d+)\|', b'D' + drops)]
                assert len(retired) in (completed - 1, completed), failure
                assert retired == list(range(len(retired), 0, -1)), failure
            assert visits.startswith(prefix), failure
            preserved.add(prefix.count(b'|'))
        assert 1 in preserved and any(visited > 2 for visited in preserved), preserved
        counts.append(count)
    return counts


def verify_ir(app, mode, receipt, units):
    manifest = json.loads(receipt)
    generated = app / '.scpp' / mode / 'compiler/generated'
    entry = Path(manifest['entry'])
    for peer, signatures in (
        ('shared.phs', (b'@fn_keep_shared_value(ptr ', b'@fn_map_shared_value(ptr ')),
        ('record.phs', (b'@fn_map_record(%r_MappedRecord ',)),
        ('identity.phs', (b'@fn_map_identity_word(i64 ',)),
    ):
        unit = units[entry.with_name(peer).as_posix()]
        for signature in signatures:
            assert b'define { i64, i64 } ' + signature in unit and b'call { i64, i64 } ' + signature in unit
    shared = units[entry.with_name('shared.phs').as_posix()]
    record = units[entry.with_name('record.phs').as_posix()]
    assert b'define i64 @fn_make_shared_value(ptr %out, i64 %p0)' in shared
    assert b'call i64 @fn_make_shared_value(ptr ' in shared
    assert b'define { i64, i64 } @fn_observe_text_record(ptr ' in record
    assert b'call { i64, i64 } @fn_observe_text_record(ptr ' in record
    for filename in manifest['sources'].values():
        checked = run('opt-18', '-passes=verify', '-disable-output', generated / filename)
        assert (checked.returncode, checked.stderr) == (0, b''), checked


def recover(sdk, work, mode, flags, app, program, entry, original_units):
    edits = (('shared.phs', 'map:'), ('record.phs', 'record:'), ('identity.phs', 'identity:'))
    originals = {}
    for filename, effect in edits:
        path = app / filename
        originals[path] = path.read_text()
        path.write_text(originals[path].replace(f"'{effect}", f"'edit {effect}"))
    changed_rows = tuple(output.replace(effect.encode(), f'edit {effect}'.encode())
                         for output, (_, effect) in zip(EXPECTED, edits))
    changed_output = changed_rows + EXPECTED[len(changed_rows):]
    assert build(sdk, app, flags) == program
    observe_rows(program, changed_output)
    receipt, units = snapshot(app, mode)
    assert units[entry.as_posix()] == original_units[entry.as_posix()]
    for filename, _ in edits:
        key = entry.with_name(filename).as_posix()
        assert units[key] != original_units[key]
    product = program.read_bytes()
    target = app / 'identity.phs'
    target.write_text(target.read_text().replace('function map_identity_word(', 'function renamed_identity_word('))
    denied = run(sdk / 'scpp', 'build', app, *flags)
    assert denied.returncode == 1 and b'map_identity_word' in denied.stderr, denied
    assert program.read_bytes() == product and snapshot(app, mode) == (receipt, units)
    observe_rows(program, changed_output)

    for path, original in originals.items():
        path.write_text(original)
    observe_rows(build(sdk, app, flags))
    fresh = work / f'{mode}-fresh'
    shutil.copytree(FIXTURE, fresh)
    observe_rows(build(sdk, fresh, flags))
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def verify(sdk, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled
    owner = 'class Item { public int $n = 1; } '
    text = 'function label(Item $v):string { return "x"; } '
    reject(sdk, work / 'shared-map-text', owner + text + '$v hash<Item,string> = ["a"=>new Item()]; keyed_map($v,label(...));',
           b'keyed_map requires an int result for this typed input')
    reject(sdk, work / 'shared-dense-text', owner + text + '$v vector<Item> = [new Item()]; sequence_map($v,label(...));',
           b'sequence_map requires an int result for this typed input')
    reject(sdk, work / 'identity-map-text', owner + 'function label(int $v):string { return "x"; } '
           '$v hash<int,Item>; $v[new Item()] = 3; collection_map($v,label(...));',
           b'collection_map requires an int result for this typed input')
    reject(sdk, work / 'mixed-keyed-owner', owner + 'function label(Item $v):int { return 1; } '
           '$v hash<Item,Item>; $v[new Item()] = new Item(); keyed_map($v,label(...));',
           b'keyed_map requires a canonical scalar vector or hash')
    reject(sdk, work / 'shared-php-alias', owner + 'function keep(Item $v):bool { return true; } '
           '$v hash<Item,string> = ["a"=>new Item()]; array_filter($v,keep(...));',
           b'array_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'shared-callback-closure', owner + '$v hash<Item,string> = ["a"=>new Item()]; '
           'keyed_map($v,fn(Item $value):int => 1);', b'keyed_map requires a canonical scalar vector or hash')

    for mode, flags in PROFILES:
        app = work / f'{mode}-warm'
        shutil.copytree(FIXTURE, app)
        program = build(sdk, app, flags)
        observe_rows(program)
        receipt, units = snapshot(app, mode)
        verify_ir(app, mode, receipt, units)
        counts = verify_rollback(program, probe)
        recover(sdk, work, mode, flags, app, program, Path(json.loads(receipt)['entry']), units)
        print(f'{mode}: shared hash values, identity keys, and dense maps passed. Allocation denials {counts}, zero live blocks. '
              'Warm/fresh LLVM matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
