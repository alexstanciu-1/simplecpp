"""Qualify named filters on signed-int hashes with required shared identity keys."""

import argparse
import json
import os
from pathlib import Path
import shutil

from check_nullable_int import PROFILES, REPORT, app_ir, build, observe, reject, run


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'identity_filter'
MODULE_NAME = json.loads((FIXTURE / 'module.json').read_text())['name']
CALLER_UNIT = f'{MODULE_NAME}/main.phs'
PREDICATES_UNIT = f'{MODULE_NAME}/predicates.phs'
VISITS = b'visit:9|visit:0|visit:9|'
EXPECTED = VISITS + b'keyed|' + VISITS + b'collection|visit:9|visit:0|preserved|retained|expired|'
COMMITTED = b'arm|' + b'keep|' * 9 + b'commit|state:9:false:-1|'
PRIOR = b'state:1:true:7|'


def allocation_rollbacks(program, probe):
    def allocation(ordinal):
        result = run(program, 'allocate', env=dict(
            os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal),
        ))
        reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        return result, result.stderr[:-REPORT.size], reached, denied, live

    success, stderr, count, denied, live = allocation(0)
    assert (success.returncode, success.stdout, stderr, denied, live) == (0, COMMITTED, b'', 0, 0), success
    preserved = set()
    for ordinal in range(1, count + 1):
        failed, stderr, reached, denied, live = allocation(ordinal)
        assert (failed.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failed
        assert reached == ordinal and denied > 0, failed
        if failed.stdout:
            assert failed.stdout.endswith(PRIOR), failed
            prefix = failed.stdout[:-len(PRIOR)]
            assert prefix.startswith(b'arm|') and COMMITTED.startswith(prefix), failed
            preserved.add(prefix.count(b'keep|'))
    assert preserved == {1, 9}, preserved
    observe(program, COMMITTED, 'allocate')
    return count, sorted(preserved)


def snapshot(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = (generated / 'llvm-manifest.json').read_bytes()
    sources = json.loads(receipt)['sources']
    return receipt, {source: (generated / filename).read_bytes() for source, filename in sources.items()}


def verify_recovery(stage, work, mode, flags, app, program, original_units):
    source = app / 'predicates.phs'
    original = source.read_text()
    edited = original.replace('"visit:"', '"edited:"')
    changed_output = EXPECTED.replace(b'visit:', b'edited:')
    source.write_text(edited)
    observe(build(stage, app, flags), changed_output)
    edited_receipt, edited_units = snapshot(app, mode)
    assert edited_units[CALLER_UNIT] == original_units[CALLER_UNIT]
    assert edited_units[PREDICATES_UNIT] != original_units[PREDICATES_UNIT]
    product = program.read_bytes()

    source.write_text(edited.replace('function keep_positive(', 'function renamed_predicate('))
    rejected = run(stage / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'Callback requires a source free function' in rejected.stderr, rejected
    assert program.read_bytes() == product and snapshot(app, mode) == (edited_receipt, edited_units)
    observe(program, changed_output)

    source.write_text(original)
    observe(build(stage, app, flags), EXPECTED)
    fresh = work / f'{mode}-fresh'
    shutil.copytree(FIXTURE, fresh)
    observe(build(stage, fresh, flags), EXPECTED)
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def verify(stage, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled

    for mode, flags in PROFILES:
        app = work / f'{mode}-warm'
        shutil.copytree(FIXTURE, app)
        program = build(stage, app, flags)
        observe(program, EXPECTED)
        caller, predicate = app_ir(app, mode)
        assert b'call { i64, i64 } @fn_keep_positive(i64 ' in caller
        assert b'define { i64, i64 } @fn_keep_positive(i64 ' in predicate
        assert b'call i64 @fn_g.Q_11_RuntimeHash_member_6_key_at(ptr @physical.shared' in caller
        assert b'@physical.key_hash_word' in caller and b'@strong.retire' in caller
        _, units = snapshot(app, mode)
        count, visited = allocation_rollbacks(program, probe)
        verify_recovery(stage, work, mode, flags, app, program, units)
        print(f'{mode}: identity and order, {count} allocation denials with zero live blocks, '
              f'prior destination preserved after visits {visited}, and warm/fresh LLVM matched.', flush=True)

    owned_key = 'class Key {public int $field = 8;} function keep(int $value):bool {return $value > 0;} '
    source = owned_key + '$items hash<int,Key>; '
    reject(stage, work / 'array-filter', source + 'array_filter($items, keep(...));',
           b'array_filter requires a canonical scalar vector or hash')
    reject(stage, work / 'closure', source + 'keyed_filter($items, fn(int $value):bool => $value > 0);',
           b'keyed_filter requires a canonical scalar vector or hash')
    reject(stage, work / 'nullable-key', owned_key + '$items hash<int,?Key>; keyed_filter($items, keep(...));',
           b'keyed_filter requires a canonical scalar vector or hash')
    reject(stage, work / 'mapped-value', source + 'function map_word(int $value):int {return $value;} '
           'keyed_map($items, map_word(...));', b'keyed_map requires a canonical scalar vector or hash')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
