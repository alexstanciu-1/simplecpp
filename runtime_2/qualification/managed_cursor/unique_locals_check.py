"""Qualify consuming moves between unique cursor capture and local slots."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('unique_locals')
TRACES = (
    (0, b'VVQ2VQ1BQ3TQ4X', b''),
    (0, b'unopened|Q1', b''),
    (0, b'first 1|second 2|abandon|Q1Q2', b''),
    (1, b'prior 18|Q1', b'ownership_empty_access\n'),
    (0, b'item 1|item 2|Q2item 1|P|Q1prior 1|', b''),
    (0, b'Q11|', b''),
)
EDITED = (*TRACES[:4], (0, b'edit|' + TRACES[4][1], b''), TRACES[5])


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'struct FrameOwnerSerial', 'class FrameOwner')
        + source_slice(frozen, 'struct LocalCursorOwner', 'function frame_lock_value(')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='unique_locals', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['unique_locals/producer.phs']
    caller = units['unique_locals/main.phs']
    frame = b'%r2.cursor.frame.frame_unique_locals = type { i32, i32, ptr, ptr, ptr }'
    assert frame in producer and frame in caller
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_unique_locals(', 1)[1].split(b'\n}', 1)[0]
    for source, target in [(b'input', b'local.owner.0'), (b'local.owner.0', b'local.owner.1'),
                           (b'local.owner.1', b'local.owner.0'), (b'local.owner.0', b'input')]:
        assert re.search(rb'(%owner\.[\d.]+) = load ptr, ptr %' + re.escape(source) + rb'\n  store ptr null, ptr %'
                         + re.escape(source) + rb'\n(?:  [^\n]+load ptr, ptr %' + re.escape(target)
                         + rb'\n)?  store ptr \1, ptr %' + re.escape(target), advance)
    assert b'@retain(' not in advance
    private = producer.split(b'define { i64, i64 } @fn_private_unique_local(', 1)[1].split(b'\n}', 1)[0]
    assert b'getelementptr %r_LocalCursorOwner, ptr null' in private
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
        before, control = original.split('function guarded_unique_locals(', 1)
        edited_control = control.replace('        yield $owner->id;', '        echo "edit|";\n        yield $owner->id;', 1)
        edited_source = before + 'function guarded_unique_locals(' + edited_control
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['unique_locals/producer.phs'] != original_units['unique_locals/producer.phs']
        # A third suspended unique local is outside the qualified frame.
        producer.write_text(edited_source.replace('        echo "edit|";',
                                                  '        $spare unique<LocalCursorOwner> = new LocalCursorOwner();\n        echo "edit|";', 1))
        denied = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert denied.returncode == 1 and not denied.stdout, denied
        assert b'Unavailable runtime service: generator' in denied.stderr, denied
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, EDITED)
        producer.write_text(edited_source.replace('$owner = move($incoming);', '$owner = $incoming;', 1))
        copied = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert copied.returncode == 1 and not copied.stdout and b'Cannot copy a local of type unique<LocalCursorOwner>' in copied.stderr, copied
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()))
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: unique moves, lexical cleanup and checked replacement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
