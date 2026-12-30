"""Qualify synchronous interface dispatch on a frame-owned shared receiver."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_interface_values.phs')
NORMAL = (b'V23|Dprior 23|', b'M11|Dprior 11|', b'V23|break|prior 23|D', b'unopened|D')
FAILURE = (b'AVDinterface call failed|prior 17|',)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        frozen[frozen.index('interface FrameMethodReader'):frozen.index('function frame_replace_method_owner')]
        + frozen[frozen.index('function frame_interface_values'):frozen.index('function frame_labels')]
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='interface_values', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['interface_values/producer.phs']
    caller = units['interface_values/main.phs']
    frame = b'%r2.cursor.frame.frame_interface_values = type { i32, i32, ptr }'
    assert frame in producer and frame in caller
    dispatch = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_interface_values_0(', 1)[1].split(b'\n}', 1)[0]
    assert (dispatch.index(b'@retain(') < dispatch.index(b'@owner.lookup(')
            < dispatch.index(b'.target(i64') < dispatch.rindex(b'@release('))
    assert b'ptr @owner.slot.Q_17_FrameMethodReader_member_4_read)' in dispatch
    if b'@fn_frame_interface_argument(' in dispatch:
        assert dispatch.index(b'@owner.lookup(') < dispatch.index(b'@fn_frame_interface_argument(') < dispatch.index(b'.target(i64')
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

        failing = original.replace('echo "V"; return $this->extra + $offset;', 'echo "V"; throw new Exception("interface call failed");')
        failing = failing.replace('function frame_interface_values(', 'function frame_interface_argument(): int { echo "A"; return 3; }\n\n'
                                  'function frame_interface_values(')
        producer.write_text(failing.replace('yield $reader->read(3);', 'yield $reader->read(frame_interface_argument());'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILURE)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('yield $reader->read(3);', '$extra = 1;\n    yield $reader->read(3);'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: generator' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, FAILURE)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: interface dispatch, receiver lifetime, callee failure and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
