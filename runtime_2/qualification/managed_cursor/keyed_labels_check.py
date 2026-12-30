"""Qualify keyed cursor text results from ordinary shared receiver methods."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('keyed_labels')
FIRST = b'one heap key\x00with live bytes:one heap value\x00with live bytes|'
SECOND = b'two heap key\x00with live bytes:two heap value\x00with live bytes|'
PREFIX = b'open|M1|M2|first|M3|'
CLEANUP = b'inner|outer|'
TRACES = (
    (0, PREFIX + b'M4|second|' + CLEANUP + SECOND + FIRST + b'D4|', b''),
    (0, b'frame method text:frame method text|D', b''),
    (0, PREFIX + CLEANUP + b'label failed|' + FIRST * 2 + b'D3|', b''),
    (0, PREFIX + b'M4|' + CLEANUP + b'label failed|' + FIRST * 2 + b'D4|', b''),
    (0, b'D0|open|base|base|first|base|base|second|' + CLEANUP + b':|:|D0|', b''),
    (0, b'unopened|D0|', b''),
)
EDITED = tuple((status, stdout.replace(b'frame method text', b'edited method text'), stderr)
               for status, stdout, stderr in TRACES)


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'interface FrameMethodReader', 'function frame_replace_method_owner(')
        + source_slice(frozen, 'function frame_labels(', 'function frame_observer_states(')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='keyed_labels', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['keyed_labels/producer.phs']
    frame = b'%r2.cursor.frame.frame_labels = type { i32, i32, ptr }'
    assert frame in producer and frame in units['keyed_labels/main.phs']
    stock = producer.split(b'define i64 @fn_Q_cursor_operation_frame_labels_0(', 1)[1].split(b'\n}', 1)[0]
    assert b'call i64 @fn_Q_15_FrameMethodBase_member_5_label(' in stock
    virtual = producer.split(b'define i64 @fn_Q_cursor_operation_observed_labels_4(', 1)[1].split(b'\n}', 1)[0]
    assert b'call i64 %' in virtual and b'.target(ptr ' in virtual
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_observed_labels(', 1)[1].split(b'\n}', 1)[0]
    assert (advance.index(b'@fn_Q_cursor_operation_observed_labels_4(ptr %key.stage')
            < advance.index(b'@fn_Q_cursor_operation_observed_labels_5(ptr %out')
            < advance.index(b'ptr %key.out', advance.index(b'%commit.key.1.1.same')))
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
        edited_source = original.replace('return "frame method text";', 'return "edited method text";', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['keyed_labels/producer.phs'] != original_units['keyed_labels/producer.phs']
        # A persistent text local falls outside the bounded capture plan.
        producer.write_text(edited_source.replace(
            '    yield $owner->label() => $owner->label();',
            '    $snapshot = $owner->label();\n    yield $snapshot => $owner->label();', 1))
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
        print(f'{mode}: dispatch, ordered text delivery and prior-pair preservation, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
