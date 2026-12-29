"""Qualify copied cursor text from a synchronous unique temporary."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('temporary_text_projection')
FROZEN_TEXT = b'a string large enough to own its storage'
TEXT = b'a temporary heap string\x00with a tail'
DROP = b'drop[' + TEXT + b']|'
TRACES = (
    (0, b'open|Y|body ' + FROZEN_TEXT + b'|kept ' + FROZEN_TEXT, b''),
    (0, b'unopened', b''),
    (0, b'factory|' + DROP + b'body|producer finally|caller finally ' + TEXT, b''),
    (0, b'construct|producer finally|caught text construction|caller finally existing caller-owned text', b''),
    (0, b'factory|' + DROP + b'body ' + TEXT + b'|producer finally|caught consumer', b''),
    (0, DROP + b'private ' + TEXT, b''),
)
EDITED = ((0, TRACES[0][1].replace(b'open|', b'open|resume|', 1), b''), *TRACES[1:])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameTextField')
    projection = frozen.index('function frame_text_temporary()', start)
    definition = frozen[start:frozen.index('function frame_text_fields(', start)]
    projection_end = frozen.index('}', frozen.index('function frame_text_projection()', projection)) + 1
    project.mkdir()
    (project / 'producer.phs').write_text(definition + frozen[projection:projection_end] + '\n\n' + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='temporary_text', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['temporary_text/producer.phs']
    frame = b'%r2.cursor.frame.frame_text_projection = type { i32, i32, i64 }'
    assert frame in producer and frame in units['temporary_text/main.phs']
    private = producer.split(b'define i64 @fn_private_text(', 1)[1].split(b'\n}', 1)[0]
    factory = producer.split(b'define i64 @fn_inspect_text_temporary(', 1)[1].split(b'\n}', 1)[0]
    assert b'getelementptr %r_InspectedText, ptr null' in private
    assert b'getelementptr { %control, %r_InspectedText }, ptr null' in factory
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
        edited_source = original.replace('    yield frame_text_temporary()->text;', '    echo "resume|";\n    yield frame_text_temporary()->text;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['temporary_text/producer.phs'] != original_units['temporary_text/producer.phs']
        # A persistent text local would require a distinct frame plan.
        producer.write_text(edited_source.replace(
            '    yield frame_text_temporary()->text;',
            '    $snapshot = frame_text_temporary()->text;\n    yield $snapshot;', 1))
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
        print(f'{mode}: temporary text delivery, destructor order and rollback, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
