"""Replay a field projected from a temporary weak lock at each cursor advance."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('observer_projection') / 'main.phs'
EMPTY = b'ownership_empty_access\n'
TRACES = (
    (0, b'first13|second23|Z|expired', b''),
    (1, b'Z|opened|prior7', EMPTY),
    (1, b'first13|Z|between|prior13', EMPTY),
    (1, b'opened|prior7', EMPTY),
    (0, b'Z|unopened', b''),
)
EDITED = (
    (0, b'observe|first13|second23|Z|expired', b''),
    (1, b'Z|opened|observe|prior7', EMPTY),
    (1, b'observe|first13|Z|between|prior13', EMPTY),
    (1, b'opened|observe|prior7', EMPTY),
    TRACES[4],
)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record = frozen[frozen.index('struct FrameProjection'):frozen.index('function frame_projected_unique')]
    producer = frozen[frozen.index('function frame_observer_projection('):frozen.index('function check_frame_projection(')]
    project.mkdir()
    (project / 'producer.phs').write_text(record + producer)
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='observer_projection', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['observer_projection/producer.phs']
    frame = b'%r2.cursor.frame.frame_observer_projection = type { i32, i32, ptr }'
    assert frame in producer and frame in units['observer_projection/main.phs']
    assert producer.count(b'call ptr @lock.weak(') == 2
    assert b'define internal void @cursor_retire_frame_observer_projection' in producer
    assert b'call void @release.weak(ptr %owner)' in producer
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
        edited_source = original.replace('    yield lock($watch)->n;', '    echo "observe|";\n    yield lock($watch)->n;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['observer_projection/producer.phs'] != original_units['observer_projection/producer.phs']
        # A computed expression beyond the immediate checked projection stays gated.
        producer.write_text(edited_source.replace('yield lock($watch)->n;', 'yield lock($watch)->n + 1;', 1))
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
        print(f'{mode}: resume-time locks, missing-owner status, retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
