"""Replay shared text field effects and owned string delivery through a Runtime 2 cursor."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('text_fields')
TEXT = b'a string large enough to own its storage'
RESULT = b'opened|S|first ' + TEXT + b':caller|second ' + TEXT + b'|Y|old '
TRACES = (
    (0, RESULT + TEXT + b'!|Y', b''),
    (1, b'|prior existing caller-owned text', b'ownership_empty_access\n'),
    (0, b'TY|caught text field RHS|RHS changed\x00retained bytesY', b''),
    (0, b'unopened|Y|expired', b''),
    (0, b'S|break|YY|saved ' + TEXT, b''),
    (0, RESULT + b'binary\x00captured source with heap storage!|Y', b''),
    (0, b'S|body||body|Y|prior ' + TEXT + b'|old ' + TEXT + b'!|Y', b''),
)
EDITED = tuple((status, stdout.replace(b'S|', b'M|', 1) if index in (0, 4, 5, 6) else stdout, stderr)
               for index, (status, stdout, stderr) in enumerate(TRACES))


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameTextField')
    end = frozen.index('function frame_text_temporary()', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end] + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='frame_text_fields', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['frame_text_fields/producer.phs']
    frame = b'%r2.cursor.frame.frame_text_fields = type { i32, i32, ptr, [3 x i64] }'
    assert frame in producer and frame in units['frame_text_fields/main.phs']
    assert b'define internal void @cursor_retire_frame_text_fields' in producer
    assert b'.copy(ptr %out, ptr %slot.text.' in producer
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
        edited_source = original.replace('echo "S";', 'echo "M";', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['frame_text_fields/producer.phs'] != original_units['frame_text_fields/producer.phs']
        # Another live text local falls outside the current qualified shape.
        producer.write_text(edited_source.replace(
            '    yield $snapshot;', '    $extra = $slot->text;\n    yield $snapshot;', 1))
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
        print(f'{mode}: text field ordering, owned delivery and retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
