"""Qualify named maps from installed vector<int> to vector<?int>."""

import argparse
import json
import os
from pathlib import Path
import shutil

from check_nullable_int import PROFILES, REPORT, build, observe, reject, run


HERE = Path(__file__).resolve().parent
FIXTURE = HERE / 'nullable_map'
MODULE_NAME = json.loads((FIXTURE / 'module.json').read_text())['name']
CALLER_UNIT = f'{MODULE_NAME}/main.phs'
MAPPER_UNIT = f'{MODULE_NAME}/mappers.phs'
VISITS = b'map:0|map:42|'
EXPECTED = b'source|' + VISITS + b'map:-5|dense|' + VISITS + b'preserved|' + VISITS + b'map:-5|selected|'
COMMITTED = b'arm|' + b'map|' * 11 + b'commit|state:11:0:-99:1|'
PRIOR = b'state:3:11:-99:0|'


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
            preserved.add(prefix.count(b'map|'))
    assert 1 in preserved and any(visits > 2 for visits in preserved), preserved
    observe(program, COMMITTED, 'allocate')
    return count, sorted(preserved)


def snapshot(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    receipt = (generated / 'llvm-manifest.json').read_bytes()
    manifest = json.loads(receipt)
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not any(manifest['adapters'].values()), manifest
    units = {source: (generated / filename).read_bytes() for source, filename in manifest['sources'].items()}
    return receipt, units


def verify_ir(app, mode, units):
    caller = units[CALLER_UNIT]
    mapper = units[MAPPER_UNIT]
    assert b'%ir_nullable_int64 = type { i64, i64 }' in caller
    assert b'call { %ir_nullable_int64, i64 } @fn_project_nullable(i64 ' in caller
    assert b'define { %ir_nullable_int64, i64 } @fn_project_nullable(i64 ' in mapper
    assert b'@fn_g.Q_13_RuntimeVector_member_6_append(ptr @physical.ir_nullable_int64' in caller
    generated = app / '.scpp' / mode / 'compiler/generated'
    for filename in generated.glob('llvm-*.ll'):
        verified = run('opt-18', '-passes=verify', '-disable-output', filename)
        assert verified.returncode == 0, verified


def verify_recovery(stage, work, mode, flags, app, program, original_units):
    source = app / 'mappers.phs'
    original = source.read_text()
    edited = original.replace('"map:"', '"changed:"')
    changed_output = EXPECTED.replace(b'map:', b'changed:')
    source.write_text(edited)
    assert build(stage, app, flags) == program
    observe(program, changed_output)
    edited_receipt, edited_units = snapshot(app, mode)
    assert edited_units[CALLER_UNIT] == original_units[CALLER_UNIT]
    assert edited_units[MAPPER_UNIT] != original_units[MAPPER_UNIT]
    product = program.read_bytes()

    source.write_text(edited.replace('function project_nullable(', 'function renamed_nullable('))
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
        _, units = snapshot(app, mode)
        verify_ir(app, mode, units)
        count, visited = allocation_rollbacks(program, probe)
        verify_recovery(stage, work, mode, flags, app, program, units)
        print(f'{mode}: named nullable-int results, {count} allocation denials with zero live blocks, '
              f'prior destination preserved after visits {visited}, and warm/fresh LLVM matched.', flush=True)

    scalar_source = 'function project(int $value):?int { return $value; } $words vector<int> = [0]; '
    reject(stage, work / 'array-map', scalar_source + 'array_map(project(...), $words);',
           b'array_map requires a scalar collection result')
    reject(stage, work / 'closure', scalar_source + 'sequence_map($words, fn(int $value):?int => $value);',
           b'sequence_map requires a scalar collection result')
    boolean_source = 'function project(bool $value):?int { if ($value) return 0; return null; } '                     '$words vector<bool> = [false]; '
    reject(stage, work / 'boolean-input', boolean_source + 'sequence_map($words, project(...));',
           b'sequence_map requires a scalar collection result')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
