"""Qualify empty, live and expired observer branches in a suspended cursor."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_observer_states.phs')
NORMAL = (b'1|K2|0|', b'K2|', b'1|Kexpired|', b'1|K', b'Kunopened|')
EDITED = (b'1|K3|0|', b'K3|', *NORMAL[2:])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        frozen[frozen.index('struct FrameKeyFields'):frozen.index('function frame_key_prepare(')]
        + frozen[frozen.index('function frame_observer_states'):frozen.index('function check_frame_method_operations')]
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='observer_states', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, expected):
    for arguments, trace in enumerate(expected):
        result = subprocess.run([program, *(['arg'] * arguments)], capture_output=True, timeout=5)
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
    producer = units['observer_states/producer.phs']
    caller = units['observer_states/main.phs']
    frame = b'%r2.cursor.frame.frame_observer_states = type { i32, i32, ptr }'
    assert frame in producer and frame in caller
    empty = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_observer_states_0(', 1)[1].split(b'\n}', 1)[0]
    locked = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_observer_states_1(', 1)[1].split(b'\n}', 1)[0]
    assert b'@lock.weak(' not in empty and b'load ptr, ptr %p0' in empty
    assert locked.count(b'@lock.weak(') == 1 and locked.count(b'call void @release(') == 2
    assert locked.index(b'@lock.weak(') < locked.index(b'@release(') < locked.rindex(b'@release(') < locked.index(b'ret { i64, i64 }')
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

        producer.write_text(original.replace('yield 2;', 'yield 3;'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('if ($watch->is_empty())', '$extra = $watch;\n    if ($watch->is_empty())'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: generator' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, EDITED)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: empty/live/expired branches, scoped strong lock, unopened drop and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
