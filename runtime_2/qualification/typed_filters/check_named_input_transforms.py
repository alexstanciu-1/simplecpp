"""Qualify three named transform inputs using existing LLVM 2 delivery."""

import argparse
import json
import os
from pathlib import Path
import shutil

from check_nullable_int import PROFILES, REPORT, build, observe, reject, run
from check_nullable_map import snapshot


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'named_input_transforms'
OWNER = b'owner:2|owner:0|owner:7|'
RECORD = b'record:2|record:0|record:7|'
NULLABLE = b'map:null|map:word:0|map:word:7|'
EXPECTED = (
    b'owner source|' + OWNER + b'owner dense|' + OWNER + b'owner:2|owner:4|owner:-3|D8|D-3|D4|owner prior|D0|D7|D2|owner retired|',
    b'record source|' + RECORD + b'record dense|' + RECORD + b'record:4|record:-3|record prior|',
    b'nullable source|' + NULLABLE + b'nullable dense|' + NULLABLE + b'map:null|map:word:0|map:word:-3|nullable prior|',
)
OWNER_DROP = b''.join(f'D{n}|'.encode() for n in range(11, 0, -1))
ALLOCATIONS = (
    ('owner', b''.join(f'owner:{n}|'.encode() for n in range(1, 12)),
     b'D99|commit|state:11:1:false|' + OWNER_DROP, b'state:1:99:true|' + OWNER_DROP + b'D99|'),
    ('record', b''.join(f'record:{n}|'.encode() for n in range(1, 12)),
     b'commit|state:11:1:true|', b'state:1:99:false|'),
    ('nullable', b'map:null|' + b''.join(f'map:word:{n}|'.encode() for n in range(10)),
     b'commit|state:11:42|', b'state:1:99|'),
)


def allocation_rollback(program, probe):
    counts = []
    for index, (name, visits, published, prior) in enumerate(ALLOCATIONS, 3):
        arguments = ['allocate'] * index

        def inject(ordinal):
            result = run(program, *arguments, env=dict(
                os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal),
            ))
            reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
            return result, result.stderr[:-REPORT.size], reached, denied, live

        success, stderr, count, denied, live = inject(0)
        assert (success.returncode, success.stdout, stderr, denied, live) == (0, b'arm|' + visits + published, b'', 0, 0), success
        preserved = set()
        for ordinal in range(1, count + 1):
            failure, stderr, reached, denied, live = inject(ordinal)
            assert (failure.returncode, stderr, reached, live) == (1, b'allocation_failed\n', ordinal, 0), failure
            assert denied > 0, failure
            if b'arm|' not in failure.stdout:
                if name == 'owner':
                    retired_setup = {b''.join(f'D{n}|'.encode() for n in range(size, 0, -1)) + b'D99|' for size in range(12)}
                    assert failure.stdout in (retired_setup | {b''}), failure
                else:
                    assert not failure.stdout, failure
                continue
            assert failure.stdout.endswith(prior), failure
            prefix = failure.stdout.removeprefix(b'arm|').removesuffix(prior)
            assert visits.startswith(prefix), failure
            preserved.add(prefix.count(b'|'))
        assert 1 in preserved and any(visits > 2 for visits in preserved), preserved
        counts.append(count)
    return counts


def observe_rows(program, expected=EXPECTED):
    for index, output in enumerate(expected):
        observe(program, output, *(['row'] * index))


def verify_ir(app, mode, receipt, units):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads(receipt)
    entry = Path(manifest['entry'])
    for peer, signature in (
        ('owner.phs', b'@fn_keep_owner(ptr '),
        ('record.phs', b'@fn_keep_record(%r_FilterRow '),
        ('nullable.phs', b'@fn_map_nullable(%ir_nullable_int64 '),
    ):
        unit = units[entry.with_name(peer).as_posix()]
        assert b'define { i64, i64 } ' + signature in unit and b'call { i64, i64 } ' + signature in unit
    for filename in manifest['sources'].values():
        checked = run('opt-18', '-passes=verify', '-disable-output', generated / filename)
        assert (checked.returncode, checked.stderr) == (0, b''), checked


def verify_recovery(sdk, work, mode, flags, app, program, entry, original_units):
    edits = (('owner.phs', 'owner:'), ('record.phs', 'record:'), ('nullable.phs', 'map:'))
    originals = {}
    for filename, effect in edits:
        path = app / filename
        originals[path] = path.read_text()
        path.write_text(originals[path].replace(f"'{effect}", f"'edit {effect}"))
    changed_output = tuple(output.replace(effect.encode(), f'edit {effect}'.encode())
                           for output, (_, effect) in zip(EXPECTED, edits))
    assert build(sdk, app, flags) == program
    observe_rows(program, changed_output)
    receipt, units = snapshot(app, mode)
    assert units[entry.as_posix()] == original_units[entry.as_posix()]
    for name, _ in edits:
        key = entry.with_name(name).as_posix()
        assert units[key] != original_units[key]
    product = program.read_bytes()
    extracted = app / 'nullable.phs'
    extracted.write_text(extracted.read_text().replace('function map_nullable(', 'function renamed_nullable('))
    denied = run(sdk / 'scpp', 'build', app, *flags)
    assert denied.returncode == 1 and b'map_nullable' in denied.stderr, denied
    assert program.read_bytes() == product and snapshot(app, mode) == (receipt, units)
    observe_rows(program, changed_output)

    for path, original in originals.items():
        path.write_text(original)
    observe_rows(build(sdk, app, flags))
    fresh = work / f'{mode}-fresh'
    shutil.copytree(FIXTURE, fresh)
    observe_rows(build(sdk, fresh, flags))
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def cross_flavor(sdk, work):
    for flavor in ('cpp', 'js', 'py'):
        app = work / flavor
        shutil.copytree(FIXTURE, app)
        (app / 'main.phs').unlink()
        entry = f'main.{flavor}'
        if flavor == 'py':
            # Python can call the authored functions that perform each transform.
            source = 'return owner_filter() + record_filter() + nullable_map()\n'
            status, expected = 0, b''.join(EXPECTED)
        else:
            source = ('return count(sequence_filter(owner_input(),keep_owner(...))) '
                      '+ count(sequence_filter(record_input(),keep_record(...))) '
                      '+ count(sequence_map(nullable_input(),map_nullable(...)));\n')
            status = 7
            expected = (b'owner source|' + OWNER + b'D0|D7|D2|record source|' + RECORD + b'nullable source|' + NULLABLE)
        (app / entry).write_text(source)
        manifest = app / 'module.json'
        config = json.loads(manifest.read_text())
        config.update(entry=entry, sources=[entry, *config['sources'][1:]])
        manifest.write_text(json.dumps(config))
        program = build(sdk, app, ())
        result = run(program)
        assert (result.returncode, result.stdout, result.stderr) == (status, expected, b''), result


def verify(sdk, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled
    plain = 'data struct Row { public int $n; } $v vector<Row> = [["n"=>1]]; '
    managed = 'data struct Row { public string $text; } $v vector<Row> = [["text"=>"owned"]]; '
    reject(sdk, work / 'closed-record', plain + 'sequence_filter($v, fn(Row $row):bool => true);',
           b'sequence_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'managed-record', managed + 'function keep(Row $row):bool { return true; } sequence_filter($v, keep(...));',
           b'sequence_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'integer-keyed-owners', 'class Item { public int $n; } '
           'function keep(Item $v):bool { return true; } $v hash<Item,int> = [1=>new Item()]; keyed_filter($v, keep(...));',
           b'keyed_filter requires a canonical scalar vector or hash')
    reject(sdk, work / 'nullable-map-result', 'function word(?int $v):float { return 1.0; } '
           '$v vector<?int> = [null]; sequence_map($v, word(...));',
           b'sequence_map requires an int result for a nullable int input')
    reject(sdk, work / 'nullable-map-closure', '$v vector<?int> = [null]; sequence_map($v, fn(?int $v):int => 1);',
           b'sequence_map requires a canonical scalar vector or hash')

    for mode, flags in PROFILES:
        app = work / f'{mode}-warm'
        shutil.copytree(FIXTURE, app)
        program = build(sdk, app, flags)
        observe_rows(program)
        receipt, units = snapshot(app, mode)
        verify_ir(app, mode, receipt, units)
        counts = allocation_rollback(program, probe)
        verify_recovery(sdk, work, mode, flags, app, program, Path(json.loads(receipt)['entry']), units)
        print(f'{mode}: shared, scalar record, and nullable input passed. {counts} allocation denials with zero live blocks. '
              'Warm/fresh LLVM matched.', flush=True)
    cross_flavor(sdk, work)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
