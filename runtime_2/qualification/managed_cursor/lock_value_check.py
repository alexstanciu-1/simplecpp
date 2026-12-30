"""Replay shared cursor delivery from the original suspended weak-lock producer."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('lock_value')
TRACES = (
    b'first|D|expired||done',
    b'D|unresumed|expired|expired|',
    b'empty|empty|',
    b'first|again|held|D|done',
    b'break|held|D|abandoned',
    b'first|D|caught consumer|caller finally',
)
EDITED = (
    b'first|Drelock||expired||done',
    b'D|unresumed|expired|relock|expired|',
    b'empty|relock|empty|',
    b'first|relock|again|held|D|done',
    *TRACES[4:],
)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record = frozen.split('\n}', 1)[0] + '\n}\n'
    start = frozen.index('function frame_lock_value(')
    end = frozen.index('function check_frame_computed_lock()')
    project.mkdir()
    (project / 'producer.phs').write_text(record + '\n' + frozen[start:end])
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='lock_value', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, traces=TRACES):
    for count, trace in enumerate(traces):
        assert run(program, *['arg'] * count) == trace, (program, count)
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['lock_value/producer.phs']
    frame = b'%r2.cursor.frame.frame_lock_value = type { i32, i32, ptr, ptr, ptr }'
    assert frame in producer and frame in units['lock_value/main.phs']
    assert producer.count(b'call ptr @lock.weak(') == 2
    assert b'define internal void @cursor_retire_frame_lock_value' in producer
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
        edited_source = original.replace('    yield lock($saved);', '    echo "relock|";\n    yield lock($saved);')
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['lock_value/producer.phs'] != original_units['lock_value/producer.phs']
        # Another live observer requires its own qualified slot and cleanup.
        producer.write_text(edited_source.replace('    unset($watch);', '    $extra = $watch;\n    unset($watch);'))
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
        print(f'{mode}: two lazy locks, shared delivery, retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
