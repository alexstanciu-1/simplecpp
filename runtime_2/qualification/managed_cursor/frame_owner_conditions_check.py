"""Qualify lazy shared-owner conditions across suspension and capture clear."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_owner_conditions.phs')
NORMAL = (b'10|11|Kprior 11|', b'unopened|K', b'10|break|Kprior 10|', b'prior 17|')
SELECTED = (b'unexpected condition10|11|Kprior 11|',)
FAILURE = (b'10|rhs|Kselected failure|prior 10|',)


def section(source, first, after):
    start = source.index(first)
    return source[start:source.index(after, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        section(frozen, 'struct FrameKeyFields', 'function frame_key_prepare(')
        + section(frozen, 'function frame_condition_rhs', 'function frame_take_key_owner')
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='owner_conditions', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['owner_conditions/producer.phs']
    caller = units['owner_conditions/main.phs']
    frame = b'%r2.cursor.frame.frame_owner_conditions = type { i32, i32, ptr, i64, ptr }'
    assert frame in producer and frame in caller
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_owner_conditions(', 1)[1].split(b'\n}', 1)[0]
    assert advance.count(b'call void @retain(') == 1 and b'ptr %local.owner.0' in advance
    clear = advance.split(b'\nresume.3:', 1)[1].split(b'\ncomputed.fail.', 1)[0]
    assert b'store ptr null, ptr %input' in clear and b'call void @release(' in clear
    for index in (1, 3):
        name = f'define {{ i64, i64 }} @fn_Q_cursor_operation_frame_owner_conditions_{index}('.encode()
        helper = producer.split(name, 1)[1].split(b'\n}', 1)[0]
        assert helper.count(b'@fn_frame_condition_rhs(') == 1
        assert helper.index(b'br i1 ') < helper.index(b'@fn_frame_condition_rhs(')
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

        producer.write_text(original.replace('$owner !== null || frame_condition_rhs()', '$owner === null || frame_condition_rhs()'))
        witness(Path(run(*command, project).decode().strip()), SELECTED)
        failure = original.replace('if ($owner && frame_condition_rhs())', 'if ($owner || frame_condition_rhs())')
        failure = failure.replace('echo "unexpected condition"; return true;', 'echo "rhs|"; throw new Exception("selected failure");')
        producer.write_text(failure)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILURE)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('$alias = $owner;', '$alias = $owner;\n    $second = $owner;'))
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
        print(f'{mode}: lazy conditions, capture replacement, alias cleanup and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
