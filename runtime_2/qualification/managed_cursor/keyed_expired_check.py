"""Qualify expired weak cursor values paired with signed word keys."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('keyed_expired')
TRACES = (
    (0, b'K19:expired|saved|', b''),
    (0, b'19:empty|', b''),
    (0, b'Kunopened|', b''),
    (0, b'Kfail|inner|outer|replacement|expired|-9223372036854775807|', b''),
    (0, b'K19:expired|value only|abandon|done|', b''),
    (0, b'K19:expired|value only|done|drained|', b''),
)
EDITED = (*TRACES[:4], *((0, stdout.replace(b'done|', b'end|'), stderr) for _, stdout, stderr in TRACES[4:]))


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record_start = frozen.index('struct FrameKeyFields')
    record_end = frozen.index('function frame_key_prepare', record_start)
    producer_start = frozen.index('function frame_keyed_expired(')
    producer_end = frozen.index('function check_frame_keyed_fields(', producer_start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[record_start:record_end] + frozen[producer_start:producer_end]
                                          + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='keyed_expired', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['keyed_expired/producer.phs']
    frame = b'%r2.cursor.frame.frame_keyed_expired = type { i32, i32, ptr, i64 }'
    assert frame in producer and frame in units['keyed_expired/main.phs']
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_keyed_expired(', 1)[1].split(b'\n}', 1)[0]
    steps = (
        b'load i64, ptr %slot.word.key.',
        b'store i64 %word.key.0.0, ptr %key.out',
        b'load ptr, ptr %slot.yield.owner.',
        b'@retain.weak(ptr %yield.0.1)',
        b'store ptr %yield.0.1, ptr %out',
        b'@release.weak(ptr %yield.0.1.old)',
    )
    positions = [advance.index(step) for step in steps]
    assert positions == sorted(positions) and b'@lock' not in advance, advance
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
        edited_source = original.replace('echo "done|";', 'echo "end|";', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['keyed_expired/producer.phs'] != original_units['keyed_expired/producer.phs']
        # A persistent word local falls outside the bounded capture plan.
        producer.write_text(edited_source.replace(
            '            yield $key => $watch;',
            '            $snapshot = $key;\n            yield $snapshot => $watch;', 1))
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
        print(f'{mode}: expired weak identity, pending replacement and ordered cleanup, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
