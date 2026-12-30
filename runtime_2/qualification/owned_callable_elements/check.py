"""Qualify ordinary owned callable slots in installed Runtime 2 collections."""

import argparse
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess


HERE = Path(__file__).resolve().parent
EFFECTS = b'vector argument|hash argument|'
COMMITTED = b'arm|commit|observe|31|31|'
REPORT = struct.Struct('@NNN')


def run(*command, env=None):
    return subprocess.run(command, capture_output=True, timeout=30, env=env)


def build(sdk, app, flags):
    result = run(sdk / 'scpp', 'build', app, *flags)
    assert (result.returncode, result.stderr) == (0, b''), result
    return Path(result.stdout.decode().strip())


def observe(program, arguments, status, output, error=b''):
    result = run(program, *arguments)
    assert (result.returncode, result.stdout, result.stderr) == (status, output, error), result


def prepare(work):
    work.mkdir()
    for name in ('module.json', 'main.phs', 'targets.phs'):
        shutil.copyfile(HERE / name, work / name)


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


def rollback(program, probe):
    def inject(ordinal):
        result = run(program, 'allocate', env=dict(
            os.environ, LD_PRELOAD=str(probe), SCPP_VECTOR_ALLOC_AT=str(ordinal),
        ))
        reached, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        return result, result.stderr[:-REPORT.size], reached, denied, live

    success, stderr, count, denied, live = inject(0)
    assert (success.returncode, success.stdout, stderr, denied, live) == (0, COMMITTED, b'', 0, 0), success
    prior_vector = b'arm|observe|2|6|'
    prior_hash = b'arm|observe|31|6|'
    seen = set()
    for ordinal in range(1, count + 1):
        failed, stderr, reached, denied, live = inject(ordinal)
        assert (failed.returncode, stderr, live) == (1, b'allocation_failed\n', 0), failed
        assert reached >= ordinal and denied > 0, failed
        if failed.stdout in (prior_vector, prior_hash):
            seen.add(failed.stdout)
        else:
            assert COMMITTED.startswith(failed.stdout), failed
    assert seen == {prior_vector, prior_hash}, seen
    return count


def recover(sdk, work, app, mode, flags, program, original_units):
    source = app / 'targets.phs'
    original = source.read_text()
    edited = original.replace("'vector argument|'", "'edited argument|'")
    edited_output = EFFECTS.replace(b'vector', b'edited') + b'owned|'
    source.write_text(edited)
    assert build(sdk, app, flags) == program
    observe(program, [], 0, edited_output)
    receipt, units = snapshot(app, mode)
    entry = json.loads(receipt)['entry']
    target = Path(entry).with_name('targets.phs').as_posix()
    assert units[entry] == original_units[entry]
    assert units[target] != original_units[target]
    product = program.read_bytes()

    source.write_text(edited.replace('function add_one(', 'function renamed('))
    rejected = run(sdk / 'scpp', 'build', app, *flags)
    assert rejected.returncode == 1 and b'add_one' in rejected.stderr, rejected
    assert program.read_bytes() == product and snapshot(app, mode) == (receipt, units)
    observe(program, [], 0, edited_output)

    source.write_text(original)
    observe(build(sdk, app, flags), [], 0, EFFECTS + b'owned|')
    fresh = work / f'{mode}-fresh'
    prepare(fresh)
    observe(build(sdk, fresh, flags), [], 0, EFFECTS + b'owned|')
    assert snapshot(fresh, mode)[1] == snapshot(app, mode)[1] == original_units


def deny(sdk, path, source, error):
    path.mkdir()
    (path / 'module.json').write_text('{"entry":"main.phs","general_api":true,"sources":["main.phs"]}\n')
    (path / 'main.phs').write_text(source)
    result = run(sdk / 'scpp', 'check', path)
    assert result.returncode == 1 and error in result.stderr, result


def verify(sdk, work):
    work.mkdir()
    probe = work / 'allocation.so'
    compiled = run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
                   HERE.parent / 'authored_scheduler/vector_inputs/allocation.c', '-o', probe)
    assert compiled.returncode == 0, compiled
    deny(sdk, work / 'bool-signature', '$values vector<function<bool(int)>> = [];',
         b'Type does not accept arguments: function')
    deny(sdk, work / 'integer-key', '$values hash<function<int(int)>,int> = [];',
         b'Type does not accept arguments: function')
    deny(sdk, work / 'borrowed', '$n int=1; $values vector<function<int(int)>> = []; '
         '$values[] = function(int $v) use (&$n):int { return $v+$n; };',
         b'Owned callable cannot erase a borrowed environment')

    for mode, flags in (('debug', ()), ('release', ('--release',))):
        app = work / f'{mode}-warm'
        prepare(app)
        program = build(sdk, app, flags)
        observe(program, [], 0, EFFECTS + b'owned|')
        observe(program, ['allocate'], 0, COMMITTED)
        observe(program, ['x'] * 2, 1, EFFECTS, b'sequence_index_out_of_range\n')
        observe(program, ['x'] * 3, 1, EFFECTS, b'hash_missing_key\n')
        observe(program, ['x'] * 4, 1, EFFECTS + b'late argument|', b'empty_owner\n')
        observe(program, ['x'] * 5, 1, EFFECTS + b'late argument|', b'empty_owner\n')
        _, units = snapshot(app, mode, verify=True)
        count = rollback(program, probe)
        recover(sdk, work, app, mode, flags, program, units)
        print(f'{mode}: callable retention, missing and empty entries, {count} allocation denials with zero live blocks, '
              'and warm/fresh LLVM matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
