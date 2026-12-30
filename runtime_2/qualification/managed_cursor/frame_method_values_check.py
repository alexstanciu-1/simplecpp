"""Qualify a suspended checked cast and synchronous calls on the shared capture."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_method_values.phs')
NORMAL = (
    b'20|20|RVD22|AP3D77|prior 77|',
    b'RMD10|AP3D77|prior 77|',
    b'20|break|Dprior 20|',
    b'unopened|D',
    b'AM11|Dprior 11|',
)
FAILURE = (b'20|20|RDDselected argument failed|prior 20|',)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[frozen.index('interface FrameMethodReader'):frozen.index('function frame_interface_values')])
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='method_values', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['method_values/producer.phs']
    caller = units['method_values/main.phs']
    frame = b'%r2.cursor.frame.frame_method_values = type { i32, i32, ptr, ptr }'
    assert frame in producer and frame in caller
    dispatch = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_method_values_4(', 1)[1].split(b'\n}', 1)[0]
    assert (dispatch.index(b'@retain(') < dispatch.index(b'getelementptr %r_FrameMethodBase')
            < dispatch.index(b'@fn_frame_replace_method_owner(') < dispatch.index(b'.target(i64'))
    for index, result in [(5, 'i64'), (6, 'i64'), (7, '{ i64, i64 }')]:
        definition = f'define {result} @fn_Q_cursor_operation_frame_method_values_{index}('.encode()
        helper = producer.split(definition, 1)[1].split(b'\n}', 1)[0]
        assert helper.index(b'br i1 ') < helper.index(b'@fn_frame_method_argument(')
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

        producer.write_text(original.replace('return 2;', 'throw new Exception("selected argument failed");'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILURE)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('$selected = object_cast($owner, FrameMethodDerived::class);',
                                              '$selected = object_cast($owner, FrameMethodDerived::class);\n'
                                              '        $second = object_cast($owner, FrameMethodDerived::class);'))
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
        print(f'{mode}: narrowed alias, retained receiver, nullsafe calls, argument failure and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
