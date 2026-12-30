"""Qualify direct inferred vector<int> readers without materializing callable storage."""

import argparse
import json
import os
from pathlib import Path
import re
import shutil
import struct
import subprocess


HERE = Path(__file__).resolve().parent
MODULE_NAME = json.loads((HERE / 'module.json').read_text())['name']
CALLER_UNIT = f'{MODULE_NAME}/main.phs'
SOURCE_UNIT = f'{MODULE_NAME}/source.phs'
PROFILES = (('debug', ()), ('release', ('--release',)))
REPORT = struct.Struct('@NNN')
EXPECTED = (b'first:read:2|-3|empty:read:0|9|temporary:source|read:2|1|'
            b'read:2|preserved|retry:read:2|2|transform|')


def run(*command, env=None):
    return subprocess.run(command, capture_output=True, timeout=30, env=env)


def build(stage, app, flags):
    result = run(stage / 'scpp', 'build', app, *flags)
    assert (result.returncode, result.stderr) == (0, b''), result
    return Path(result.stdout.decode().strip())


def fixture(app):
    app.mkdir()
    for name in ('main.phs', 'source.phs', 'module.json'):
        shutil.copyfile(HERE / name, app / name)


def observe(program, expected, probe):
    result = run(program, env=dict(os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT='0'))
    assert (result.returncode, result.stdout, result.stderr[:-REPORT.size]) == (0, expected, b''), result
    allocated, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
    assert allocated and not denied and not live, result
    return allocated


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
    reader, = re.findall(rb'define internal \{ i64, i64 \} (@fn_Q_lambda_\w+)\(ptr %p0\)', caller)
    assert caller.count(b'call { i64, i64 } ' + reader + b'(ptr ') == 5
    assert b'%Q_callable_' not in caller
    assert b'call i1 @bytes.i64.copy(ptr ' in caller
    for filename in (app / '.scpp' / mode / 'compiler/generated').glob('llvm-*.ll'):
        verified = run('opt-18', '-passes=verify', '-disable-output', filename)
        assert verified.returncode == 0, verified


def verify_recovery(stage, work, mode, flags, app, program, original_units, probe):
    source = app / 'main.phs'
    original = source.read_text()
    edited = original.replace('"read:"', '"edited:"')
    changed_output = EXPECTED.replace(b'read:', b'edited:')
    source.write_text(edited)
    observe(build(stage, app, flags), changed_output, probe)
    edited_receipt, edited_units = snapshot(app, mode)
    assert edited_units[SOURCE_UNIT] == original_units[SOURCE_UNIT]
    assert edited_units[CALLER_UNIT] != original_units[CALLER_UNIT]
    product = program.read_bytes()

    source.write_text(edited + '\n$alias = $reader; echo $alias($input);\n')
    rejected = run(stage / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'Callable value can only be invoked or forwarded' in rejected.stderr, rejected
    assert program.read_bytes() == product and snapshot(app, mode) == (edited_receipt, edited_units)
    observe(program, changed_output, probe)

    source.write_text(original)
    observe(build(stage, app, flags), EXPECTED, probe)
    fresh = work / f'{mode}-fresh'
    fixture(fresh)
    observe(build(stage, fresh, flags), EXPECTED, probe)
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def reject(stage, project, source, expected):
    project.mkdir()
    (project / 'module.json').write_text('{"entry":"main.phs","general_api":true,"sources":["main.phs"]}\n')
    (project / 'main.phs').write_text(source)
    result = run(stage / 'scpp', 'build', project)
    assert result.returncode == 1 and expected in result.stderr, result


def verify(stage, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled

    for mode, flags in PROFILES:
        app = work / f'{mode}-warm'
        fixture(app)
        program = build(stage, app, flags)
        count = observe(program, EXPECTED, probe)
        _, units = snapshot(app, mode)
        verify_ir(app, mode, units)
        verify_recovery(stage, work, mode, flags, app, program, units, probe)
        print(f'{mode}: direct snapshots, escaping-use rejection, {count} allocations with zero live blocks, '
              'and warm/fresh LLVM equivalence passed.', flush=True)

    direct = ('$reader = function(vector<int> $items):int { return count($items); }; '
              '$values vector<int> = [0]; echo $reader($values); ')
    reject(stage, work / 'owned', direct + '$owned function<int(vector<int>)> = $reader; echo $owned($values);',
           b'Unsupported scalar lowering')
    reject(stage, work / 'forward',
           direct + 'function through(callback<int,vector<int>> $reader, vector<int> $items):int '
           '{return $reader($items);} echo through($reader, $values);',
           b'Runtime 2 typed callbacks require a named synchronous target')
    reject(stage, work / 'capture',
           '$extra = 1; $reader = function(vector<int> $items) use ($extra):int {return count($items) + $extra;}; '
           '$values vector<int> = [0]; echo $reader($values);',
           b'Unavailable in runtime_2: closures')
    reject(stage, work / 'text-vector',
           '$reader = function(vector<string> $items):int {return count($items);}; '
           '$values vector<string> = ["word"]; echo $reader($values);',
           b'Unavailable in runtime_2: closures')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
