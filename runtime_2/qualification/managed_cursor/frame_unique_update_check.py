"""Qualify synchronous checked mutations of a cursor's sole unique owner."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_unique_update.phs')
NORMAL = (b'15|prior 15|', b'unopened|')
OBSERVED = (b'15|drop 15|prior 15|', b'unopened|drop 8|')
FAILED_RHS = (b'rhs|drop 16|update failed|prior 17|', b'unopened|drop 8|')


def section(source, first, after):
    start = source.index(first)
    return source[start:source.index(after, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        section(frozen, 'struct FrameWriteFields', 'function frame_field_operators')
        + section(frozen, 'function frame_unique_consume(', 'function check_frame_field_writes')
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='unique_update', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, expected):
    for arguments, trace in [((), expected[0]), (('unopened',), expected[1])]:
        result = subprocess.run([program, *arguments], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, trace, b''), result
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['unique_update/producer.phs']
    caller = units['unique_update/main.phs']
    frame = b'%r2.cursor.frame.frame_unique_update = type { i32, i32, ptr }'
    assert frame in producer and frame in caller
    for index in range(2):
        name = f'define i64 @fn_Q_cursor_operation_frame_unique_update_{index}('.encode()
        helper = producer.split(name, 1)[1].split(b'\n}', 1)[0]
        assert b'ptr %p0)' in helper and b'load ptr, ptr %p0' in helper
        assert b'@retain(' not in helper and b'@release(' not in helper
        if b'@fn_frame_update_failure(' in helper:
            assert helper.index(b'load i64, ptr') < helper.index(b'@fn_frame_update_failure(') < helper.index(b'store i64')
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        project = work / mode
        stage(project)
        command = [sdk / 'scpp', 'build', *flags]
        program = Path(run(*command, project).decode().strip())
        witness(program, NORMAL)
        original_units = inspect(project, mode)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()

        traced = original.replace('public float $fraction = 1.5;',
                                  'public float $fraction = 1.5;\n    public function __destruct() { echo "drop ", $this->n, "|"; }')
        producer.write_text(traced)
        witness(Path(run(*command, project).decode().strip()), OBSERVED)
        fallible = traced.replace('function frame_unique_update(', 'function frame_update_failure(): int { '
                                   'echo "rhs|"; throw new Exception("update failed"); }\n\nfunction frame_unique_update(')
        producer.write_text(fallible.replace('--$slot->n;', '$slot->n += frame_update_failure();'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILED_RHS)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(traced.replace('--$slot->n;', '$slot->n += frame_unique_consume(move($slot));'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Compound RHS may invalidate the selected unique field owner' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, FAILED_RHS)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: selected-field updates, failed RHS retirement, invalidation denial and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
