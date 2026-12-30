"""Replay the frozen shared field operators and their ordered RHS effects after suspension."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('field_operators') / 'main.phs'
TRACES = (
    (0, b'opened8|15|suspended15|15|14|15|done16:0:3', b''),
    (0, b'R|replacement8|original11', b''),
    (0, b'T|caught frame field RHS failed|prior7|field20', b''),
    (1, b'prior7', b'ownership_empty_access\n'),
    (0, b'unopened8|first15|suspended15|abandoned15:255:1.5', b''),
    (0, b'last|15|retired', b''),
)
EDITED = (
    (0, b'opened8|effect|15|suspended15|15|14|15|done16:0:3', b''),
    *TRACES[1:4],
    (0, b'unopened8|effect|first15|suspended15|abandoned15:255:1.5', b''),
    (0, b'last|effect|15|retired', b''),
)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameWriteFields')
    end = frozen.index('function frame_unique_consume(', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end])
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='field_operators', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, traces=TRACES):
    for count, expected in enumerate(traces):
        result = subprocess.run([program, *['arg'] * count], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == expected, (program, count, result)
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['field_operators/producer.phs']
    frame = b'%r2.cursor.frame.frame_field_operators = type { i32, i32, ptr, i64, i64 }'
    assert frame in producer and frame in units['field_operators/main.phs']
    assert b'define internal void @cursor_retire_frame_field_operators' in producer
    assert b'store i8' in producer and b'fmul double' in producer
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        project = work / mode
        stage(project)
        command = [sdk / 'scpp', 'build', *flags]
        program = Path(run(*command, project).decode().strip())
        witness(program)
        original_units = inspect(project, mode)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()
        edited_source = original.replace('    $record->n += 2;', '    echo "effect|";\n    $record->n += 2;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['field_operators/producer.phs'] != original_units['field_operators/producer.phs']
        # The scalar field frame does not claim another suspended owner local.
        producer.write_text(edited_source.replace('    $record->n += 2;', '    $saved = $record;\n    $record->n += 2;', 1))
        denied = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert denied.returncode == 1 and not denied.stdout, denied
        assert b'Unavailable runtime service: generator' in denied.stderr, denied
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, EDITED)
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()))
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: captured field effects, RHS ordering and failure, cursor cleanup, and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
