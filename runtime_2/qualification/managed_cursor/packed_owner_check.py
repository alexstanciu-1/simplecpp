"""Qualify controlled owner and word captures in a packed cursor."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('packed_owner')
TRACES = (
    (0, b'JRC2C3C1FC4HC5C6', b''),
    (0, b'W4|W5|12|C15|C2C3prior 5|expired|', b''),
    (0, b'L|W0|C2C7packed word failed|', b''),
    (0, b'W0|packed word failed|2|C2', b''),
    (0, b'C2different|C9C1', b''),
    (0, b'C88|', b''),
)
EDITED = ((0, b'marker|' + TRACES[0][1], b''),
          (0, TRACES[1][1].replace(b'W5|', b'W5|marker|'), b''), *TRACES[2:])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct PackedFrameItem')
    end = frozen.index('function packed_frame_text(', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end] + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='packed_owner', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['packed_owner/producer.phs']
    caller = units['packed_owner/main.phs']
    for name, fields in [('packed_frame_items', b'i32, i32, i64, ptr, ptr, ptr, i64'),
                         ('packed_frame_defaults', b'i32, i32, ptr, i64, ptr')]:
        frame = b'%r2.cursor.frame.' + name.encode()
        assert frame + b' = type { ' + fields + b' }' in producer
        expected = [b'2', b'3', b'4', b'5', b'6'] if name == 'packed_frame_items' else [b'2', b'3', b'4']
        if name == 'packed_frame_items':
            assert frame + b' = type { ' + fields + b' }' in caller
        opened_in = caller if name == 'packed_frame_items' else producer
        assert re.search(rb'store ' + re.escape(frame) + rb' zeroinitializer, ptr %s[0-9]+', opened_in)
        op_slots = re.findall(rb'%capture\.[0-9]+\.[0-9]+ = getelementptr ' + re.escape(frame)
                              + rb', ptr %s[0-9]+, i32 0, i32 ([0-9]+)', opened_in)
        assert op_slots == expected * (len(op_slots) // len(expected)) and op_slots
    retire = producer.split(b'define internal void @cursor_retire_packed_frame_items(', 1)[1].split(b'\n}', 1)[0]
    assert re.findall(rb'call void (@release(?:\.weak)?)\(ptr %owner\.([0-9]+)\)', retire) == [
        (b'@release', b'5'), (b'@release.weak', b'4'), (b'@release', b'3')]
    private = producer.split(b'define { i64, i64 } @fn_private_unique_word(', 1)[1].split(b'\n}', 1)[0]
    assert b'getelementptr %r_PackedFrameItem, ptr null' in private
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
        edited_source = original.replace('    yield $start + $left->id + $right->id + $suffix;',
                                         '    echo "marker|";\n    yield $start + $left->id + $right->id + $suffix;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['packed_owner/producer.phs'] != original_units['packed_owner/producer.phs']
        # A persistent word local falls outside this capture-only plan.
        producer.write_text(edited_source.replace(
            '    yield $start + $left->id + $right->id + $suffix;',
            '    $initial = $start;\n    yield $initial + $left->id + $right->id + $suffix;', 1))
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
        print(f'{mode}: packed argument staging, owner identity and reverse retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
