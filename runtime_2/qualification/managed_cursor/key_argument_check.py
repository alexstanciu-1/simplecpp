"""Qualify keyed unique cursor handoff across written argument effects."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('key_argument')
PRIOR = b'a prior heap key\x00with live bytes'
TRACES = (
    (0, b'E|F0Kcaught late frame argument|ready:1|', b''),
    (0, b'unopened|K', b''),
    (0, b'body|F0Kinner|outer|caught late frame argument|' + PRIOR + b':1|', b''),
    (0, b'body|F0P|Kcaught late frame argument|ready:1|', b''),
    (0, b':1|F7called|Knext:17|P|original:18|', b''),
    (0, b'E|Kready:1|', b''),
)
EDITED = tuple((status, stdout.replace(b'ready:1|', b'cached:1|') if index in (0, 5) else stdout, stderr)
               for index, (status, stdout, stderr) in enumerate(TRACES))


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'struct FrameKeyFields', 'function frame_key_prepare')
        + source_slice(frozen, 'function frame_key_temporary(', 'function frame_keyed_fields(')
        + source_slice(frozen, 'function frame_call_word(', 'function relay_frame_owner(')
        + source_slice(frozen, 'function frame_take_key_owner(', 'function check_frame_owner_conditions(')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='key_argument', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['key_argument/producer.phs']
    frame = b'%r2.cursor.frame.frame_key_argument_failure = type { i32, i32, ptr }'
    assert frame in producer and frame in units['key_argument/main.phs']
    helper = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_key_argument_failure_1(', 1)[1]
    helper = helper.split(b'\n}', 1)[0]
    assert helper.index(b'store ptr null, ptr %p0') < helper.index(b'@fn_frame_call_word(') < helper.index(b'@fn_frame_take_key_owner(')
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
        edited_source = original.replace('yield "ready" => 1;', 'yield "cached" => 1;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['key_argument/producer.phs'] != original_units['key_argument/producer.phs']
        # A persistent text local falls outside the bounded capture plan.
        producer.write_text(edited_source.replace(
            '    yield "cached" => 1;',
            '    $snapshot = "cached";\n    yield $snapshot => 1;', 1))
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
        print(f'{mode}: key staging, unique handoff, written argument order and retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
