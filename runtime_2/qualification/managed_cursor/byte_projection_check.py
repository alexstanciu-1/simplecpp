"""Replay a captured shared owner's byte field through the installed cursor protocol."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('byte_projection') / 'main.phs'
TRACES = (
    (0, b'255|break|Z|expired', b''),
    (1, b'prior7', b'ownership_empty_access\n'),
    (0, b'0|Z', b''),
    (0, b'11|Z|caught consumer|caller finally', b''),
    (0, b'unopened|Z|expired', b''),
)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record = frozen[frozen.index('struct FrameProjection'):frozen.index('function frame_projected_unique')]
    producer = frozen[frozen.index('function frame_projection_byte('):frozen.index('function frame_observer_projection(')]
    project.mkdir()
    (project / 'producer.phs').write_text(record + producer)
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='byte_projection', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['byte_projection/producer.phs']
    frame = b'%r2.cursor.frame.frame_projection_byte = type { i32, i32, ptr }'
    assert frame in producer and frame in units['byte_projection/main.phs']
    assert b'zext i8 ' in producer and b'store i8 %narrow.' in producer
    assert b'%status.narrow.' in producer and b'%status.0.0' in producer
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
        edited_source = original.replace('byte $tag = 11;', 'byte $tag = 12;')
        edited_traces = list(TRACES)
        edited_traces[3] = (0, b'12|Z|caught consumer|caller finally', b'')
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, edited_traces)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        # The unchanged consumer owns the default initialization of its allocations.
        assert edited_units['byte_projection/main.phs'] != original_units['byte_projection/main.phs']
        assert edited_units['byte_projection/producer.phs'] == original_units['byte_projection/producer.phs']
        # A computed narrowing from an integer field is outside the exact byte projection.
        producer.write_text(edited_source.replace('yield $owner->tag;', 'yield $owner->n;'))
        denied = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert denied.returncode == 1 and not denied.stdout, denied
        assert b'Unavailable runtime service: generator' in denied.stderr, denied
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, edited_traces)
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()))
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: byte projection, failed yield, retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
