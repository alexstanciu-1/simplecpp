"""Qualify direct PHP integer packs using ordinary LLVM 2 vector snapshots."""

import argparse
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess


HERE = Path(__file__).resolve().parent
MODULE_NAME = json.loads((HERE / 'module.json').read_text())['name']
CALLER_UNIT = f'{MODULE_NAME}/main.phs'
CALLEE_UNIT = f'{MODULE_NAME}/callee.phs'
PROFILES = (('debug', ()), ('release', ('--release',)))
REPORT = struct.Struct('@NNN')
EXPECTED = (b'enter:7:0|7|one-prefix|one|enter:10:1|13|many-prefix|first|second|enter:1:2|6|'
            b'spread-prefix|spread|enter:5:2|21|named-prefix|enter:2:2|9|enter:6:0|6|'
            b'failed-prefix|before|later|caught operand|enter:-1:2|caught body|')
ALLOCATED = b'arm|fixed|enter:1:4|commit|state:18:4:2|'
PRIOR = b'state:42:4:2|'


def run(*command, env=None):
    return subprocess.run(command, capture_output=True, timeout=30, env=env)


def build(stage, app, flags):
    result = run(stage / 'scpp', 'build', app, *flags)
    assert (result.returncode, result.stderr) == (0, b''), result
    return Path(result.stdout.decode().strip())


def fixture(app):
    app.mkdir()
    for name in ('main.phs', 'callee.phs', 'module.json'):
        shutil.copyfile(HERE / name, app / name)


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

    result, stderr, count, denied, live = allocation(0)
    assert (result.returncode, result.stdout, stderr, denied, live) == (0, ALLOCATED, b'', 0, 0), result
    observed = set()
    for ordinal in range(1, count + 1):
        failed, stderr, reached, denied, live = allocation(ordinal)
        assert (failed.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failed
        assert reached == ordinal and denied > 0, failed
        observed.add(failed.stdout)
    assert observed == {b'', b'arm|fixed|' + PRIOR, b'arm|fixed|enter:1:4|' + PRIOR}, observed
    observe(program, ALLOCATED, 'allocate')
    return count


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
    callee = units[CALLEE_UNIT]
    assert b'define { i64, i64 } @fn_total(i64 %p0, ptr %p1)' in callee
    assert b'call { i64, i64 } @fn_total(i64 7, ptr ' in caller
    assert b'call i1 @bytes.i64.copy(ptr ' in caller
    assert b'call void @bytes.i64.drop(ptr %' in caller
    for filename in (app / '.scpp' / mode / 'compiler/generated').glob('llvm-*.ll'):
        verified = run('opt-18', '-passes=verify', '-disable-output', filename)
        assert verified.returncode == 0, verified


def verify_recovery(stage, work, mode, flags, app, program, original_units):
    source = app / 'callee.phs'
    original = source.read_text()
    edited = original.replace('"enter:"', '"edited:"')
    changed_output = EXPECTED.replace(b'enter:', b'edited:')
    source.write_text(edited)
    observe(build(stage, app, flags), changed_output)
    edited_receipt, edited_units = snapshot(app, mode)
    assert edited_units[CALLER_UNIT] == original_units[CALLER_UNIT]
    assert edited_units[CALLEE_UNIT] != original_units[CALLEE_UNIT]
    product = program.read_bytes()

    source.write_text(edited.replace('int ...$values', 'vector<int> $values').replace('int $base = 7', 'int $base'))
    rejected = run(stage / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'Unpacking requires' in rejected.stderr, rejected
    assert program.read_bytes() == product and snapshot(app, mode) == (edited_receipt, edited_units)
    observe(program, changed_output)

    source.write_text(original)
    observe(build(stage, app, flags), EXPECTED)
    fresh = work / f'{mode}-fresh'
    fixture(fresh)
    observe(build(stage, fresh, flags), EXPECTED)
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def reject(stage, project, source, expected, *, library=False):
    project.mkdir()
    setup = {'name': project.name, 'general_api': True, 'sources': ['main.phs']}
    setup.update({'kind': 'library'} if library else {'entry': 'main.phs'})
    (project / 'module.json').write_text(json.dumps(setup))
    (project / 'main.phs').write_text(source)
    result = run(stage / 'scpp', 'check', project)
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
        observe(program, EXPECTED)
        _, units = snapshot(app, mode)
        verify_ir(app, mode, units)
        denials = allocation_rollbacks(program, probe)
        verify_recovery(stage, work, mode, flags, app, program, units)
        print(f'{mode}: integer packs, {denials} allocation denials with zero live blocks, '
              'warm/fresh LLVM matched.', flush=True)

    for name, source in (
        ('byte', 'function unsupported(byte ...$args):int { return count($args); }'),
        ('readonly', 'function unsupported(int &...$args):int { return count($args); }'),
        ('method', 'class Host { public function unsupported(int ...$args):int { return count($args); } }'),
    ):
        reject(stage, work / name, source, b'Variadic parameter requires a supported vector element')
    reject(stage, work / 'export', 'export function unsupported(int ...$args):int { return count($args); }',
           b'Variadic parameter requires a supported vector element', library=True)
    reject(stage, work / 'owned',
           'function total(int ...$args):int { return count($args); } $callback function<int(int...)> = total(...);',
           b'Variadic marker requires a trailing input with a supported vector element')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve())
