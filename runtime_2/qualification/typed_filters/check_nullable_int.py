"""Qualify named predicates for dense filters of installed vector<?int> storage."""

import argparse
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess

from check import CASES as SCALAR_FILTERS


HERE = Path(__file__).resolve().parent
PROFILES = (('debug', ()), ('release', ('--release',)))
REPORT = struct.Struct('@NNN')
VISITS = b'visit:null|visit:0|visit:42|'
EXPECTED = b'source|' + VISITS + b'visit:-5|dense|' + VISITS + b'preserved|' + VISITS + b'visit:-5|selected|'
AFTER_COMMIT = b'arm|' + b'keep|' * 11 + b'commit|state:11:-99:0:1|'
PRIOR = b'state:3:11:-99:0|'


def run(*command, env=None):
    return subprocess.run(command, capture_output=True, timeout=30, env=env)


def build(stage, app, flags):
    result = run(stage / 'scpp', 'build', app, *flags)
    assert (result.returncode, result.stderr) == (0, b''), result
    return Path(result.stdout.decode().strip())


def observe(program, expected, *args):
    result = run(program, *args)
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result


def allocation_rollbacks(program, probe):
    def allocation(ordinal):
        result = run(program, 'allocate', env=dict(
            os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal),
        ))
        reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        return result, result.stderr[:-REPORT.size], reached, denied, live

    initial, stderr, count, denied, live = allocation(0)
    assert (initial.returncode, initial.stdout, stderr, denied, live) == (0, AFTER_COMMIT, b'', 0, 0), initial
    observed_visits = set()
    for ordinal in range(1, count + 1):
        failed, stderr, reached, denied, live = allocation(ordinal)
        assert (failed.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failed
        assert reached == ordinal and denied > 0, failed
        if failed.stdout:
            # At least one successful append must precede a later allocation denial.
            assert failed.stdout.endswith(PRIOR), failed
            prefix = failed.stdout[:-len(PRIOR)]
            assert prefix.startswith(b'arm|') and AFTER_COMMIT.startswith(prefix), failed
            observed_visits.add(prefix.count(b'keep|'))
    assert 1 in observed_visits and any(visits > 2 for visits in observed_visits), observed_visits
    observe(program, AFTER_COMMIT, 'allocate')
    return count, sorted(observed_visits)


def app_ir(app, mode):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not any(manifest['adapters'].values()), manifest
    units = {
        source: (generated / filename).read_bytes() for source, filename in manifest['sources'].items()
    }
    for filename in manifest['sources'].values():
        verified = run('opt-18', '-passes=verify', '-disable-output', generated / filename)
        assert verified.returncode == 0, verified
    entry = manifest['entry']
    predicate = Path(entry).with_name('predicates.phs').as_posix()
    return units[entry], units[predicate]


def reject(stage, project, source, expected):
    project.mkdir()
    (project / 'module.json').write_text('{"entry":"main.phs","general_api":true,"sources":["main.phs"]}\n')
    (project / 'main.phs').write_text(source)
    result = run(stage / 'scpp', 'check', project)
    assert result.returncode == 1 and expected in result.stderr, result


def verify(stage, work):
    work.mkdir()
    app = work / 'nullable-int'
    shutil.copytree(HERE / 'nullable_int', app)
    scalar = work / 'scalar-control'
    scalar.mkdir()
    for name in ('main.phs', 'predicates.phs', 'module.json'):
        shutil.copyfile(HERE / name, scalar / name)
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled

    for mode, flags in PROFILES:
        program = build(stage, app, flags)
        observe(program, EXPECTED)
        caller, predicate = app_ir(app, mode)
        assert b'%ir_nullable_int64 = type { i64, i64 }' in caller
        assert b'call { i64, i64 } @fn_keep_nullable_int(%ir_nullable_int64 ' in caller
        assert b'define { i64, i64 } @fn_keep_nullable_int(%ir_nullable_int64 ' in predicate
        assert b'@fn_g.Q_13_RuntimeVector_member_6_append(ptr @physical.ir_nullable_int64' in caller
        count, visited = allocation_rollbacks(program, probe)
        control = build(stage, scalar, flags)
        for args, expected in SCALAR_FILTERS:
            observe(control, expected, *args)
        print(f'{mode}: named nullable-int filters and scalar controls passed, {count} allocation denials '
              f'with zero live blocks, prior destination preserved after visits {visited}.', flush=True)

    nullable = 'function keep(?int $x):bool { return isset($x); } $input vector<?int> = [null, 0]; '
    reject(stage, work / 'keyed-result', nullable + 'array_filter($input, keep(...));',
           b'array_filter requires a canonical scalar vector or hash')
    reject(stage, work / 'closure', nullable + 'sequence_filter($input, fn(?int $x):bool => isset($x));',
           b'sequence_filter requires a canonical scalar vector or hash')
    boolean = 'function keep(?bool $x):bool { return isset($x); } $input vector<?bool> = [null, false]; '
    reject(stage, work / 'boolean', boolean + 'sequence_filter($input, keep(...));',
           b'sequence_filter requires a canonical scalar vector or hash')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
