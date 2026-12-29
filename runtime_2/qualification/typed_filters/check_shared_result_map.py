"""Qualify signed-word vector maps with required shared class results."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil

from check_nullable_int import PROFILES, REPORT, build, observe, reject, run


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'shared_result_map'
VISITS = b'source|map:7|N7|map:0|N0|map:9|N9|'
EXPECTED = (VISITS + b'dense|' + VISITS + b'D9|D0|D7|fresh|'
            b'map:2|N2|map:3|N3|map:-4|D3|D2|preserved|D9|D0|D7|expired|')
COMMITTED = (b'N90|arm|' + b''.join(f'map:{n}|N{n}|'.encode() for n in range(1, 12))
             + b'D90|commit|state:11:1:false|' + b''.join(f'D{n}|'.encode() for n in range(11, 0, -1)))
PRIOR = b'state:1:90:true|D90|'


def allocation_rollback(program, probe):
    def inject(ordinal):
        result = run(program, 'allocate', env=dict(
            os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal),
        ))
        reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        return result, result.stderr[:-REPORT.size], reached, denied, live

    success, stderr, count, denied, live = inject(0)
    assert (success.returncode, success.stdout, stderr, denied, live) == (0, COMMITTED, b'', 0, 0), success
    completed_prefixes = set()
    for ordinal in range(1, count + 1):
        failure, stderr, reached, denied, live = inject(ordinal)
        assert (failure.returncode, stderr, reached, live) == (1, b'allocation_failed\n', ordinal, 0), failure
        assert denied > 0, failure
        if b'arm|' not in failure.stdout:
            assert failure.stdout in (b'', b'N90|D90|'), failure
            continue
        assert failure.stdout.endswith(PRIOR), failure
        effects = failure.stdout.removeprefix(b'N90|arm|').removesuffix(PRIOR)
        created = re.findall(rb'N(\d+)\|', effects)
        dropped = re.findall(rb'D(\d+)\|', effects)
        assert dropped == created[::-1], failure
        completed_prefixes.add(len(created))
    assert {0, 3, 11} <= completed_prefixes, completed_prefixes
    observe(program, COMMITTED, 'allocate')
    return count


def snapshot(app, mode, verify=False):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = (generated / 'llvm-manifest.json').read_bytes()
    manifest = json.loads(receipt)
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not any(manifest['adapters'].values()), manifest
    units = {}
    for source, filename in manifest['sources'].items():
        path = generated / filename
        units[source] = path.read_bytes()
        if verify:
            checked = run('opt-18', '-passes=verify', '-disable-output', path)
            assert (checked.returncode, checked.stderr) == (0, b''), checked
    return receipt, units


def verify_recovery(sdk, work, mode, flags, app, program, entry, mappers, original_units):
    source = app / 'mappers.phs'
    original = source.read_text()
    edited = original.replace("'map:'", "'edit:'")
    changed_output = EXPECTED.replace(b'map:', b'edit:')
    source.write_text(edited)
    assert build(sdk, app, flags) == program
    observe(program, changed_output)
    receipt, units = snapshot(app, mode)
    assert units[entry] == original_units[entry] and units[mappers] != original_units[mappers]
    product = program.read_bytes()

    source.write_text(edited.replace('function mapped_owner(', 'function renamed_owner('))
    denied = run(sdk / 'scpp', 'build', app, *flags)
    assert denied.returncode == 1 and b'mapped_owner' in denied.stderr, denied
    assert program.read_bytes() == product and snapshot(app, mode) == (receipt, units)
    observe(program, changed_output)

    source.write_text(original)
    observe(build(sdk, app, flags), EXPECTED)
    fresh = work / f'{mode}-fresh'
    shutil.copytree(FIXTURE, fresh)
    observe(build(sdk, fresh, flags), EXPECTED)
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def verify(sdk, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled

    definitions = 'class Item { public int $n; } function make_item(int $v):Item { return new Item(); } '
    reject(sdk, work / 'php-alias', definitions + '$v vector<int> = [0]; array_map(make_item(...), $v);',
           b'array_map requires a scalar collection result')
    reject(sdk, work / 'closure', definitions + '$v vector<int> = [0]; sequence_map($v, fn(int $x):Item => make_item($x));',
           b'sequence_map requires a scalar collection result')
    reject(sdk, work / 'keyed', definitions + '$h hash<int,string> = ["a" => 0]; keyed_map($h, make_item(...));',
           b'keyed_map requires a scalar collection result')
    reject(sdk, work / 'nullable-result', definitions + 'function nullable_item(int $v):?Item { return null; } '
           '$v vector<int> = [0]; sequence_map($v, nullable_item(...));', b'sequence_map requires a scalar collection result')
    reject(sdk, work / 'owner-input', definitions + 'function read_item(Item $v):int { return $v->n; } '
           '$v vector<Item> = [new Item()]; sequence_map($v, read_item(...));', b'sequence_map requires a canonical scalar vector or hash')

    for mode, flags in PROFILES:
        app = work / f'{mode}-warm'
        shutil.copytree(FIXTURE, app)
        program = build(sdk, app, flags)
        observe(program, EXPECTED)
        receipt, units = snapshot(app, mode, verify=True)
        entry = json.loads(receipt)['entry']
        mappers = Path(entry).with_name('mappers.phs').as_posix()
        assert b'call i64 @fn_mapped_owner(ptr ' in units[entry]
        assert b'define i64 @fn_mapped_owner(ptr %out, i64 %p0)' in units[mappers]
        assert b'@fn_g.Q_13_RuntimeVector_member_6_append(ptr @physical.shared' in units[entry]
        count = allocation_rollback(program, probe)
        verify_recovery(sdk, work, mode, flags, app, program, entry, mappers, units)
        print(f'{mode}: shared result and owner lifetime, {count} allocation denials with zero live blocks, '
              'and warm/fresh LLVM matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
