"""Qualify numeric slots and by-reference updates in packed cursors."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('packed_numeric')
TRACES = (
    (0, b'NVC11', b''),
    (0, b'-128:32767|-2147483648:4295033085|-127:21|C21caller -128|', b''),
    (1, b'22|C22prior 22|', b'integer_cast_out_of_range\n'),
    (0, b'subnormal 11|infinity 11|quiet|', b''),
    (0, b'unopened|C23', b''),
    (0, b'suppressed 0|C24', b''),
)
EDITED = ((0, b'marker|' + TRACES[0][1], b''), *TRACES[1:])


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'struct PackedFrameItem', 'function packed_frame_items(')
        + source_slice(frozen, 'function adjust_frame_number(', 'class YieldedFieldOwner')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='packed_numeric', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['packed_numeric/producer.phs']
    caller = units['packed_numeric/main.phs']
    frame = b'%r2.cursor.frame.packed_frame_numeric'
    definition = frame + b' = type { i32, i32, ptr, i64, i64, i64, i8, i64, i64, i64 }'
    assert definition in producer and definition in caller
    assert b' = alloca ' + frame + b', align 8' in caller
    assert re.search(rb'%capture\.[0-9]+\.4\.byte = trunc i64 255 to i8', caller)
    assert b'load i8, ptr %p2' in producer and b'zext i8 ' in producer
    assert b'fcmp ogt double' in producer and b'fcmp oeq double' in producer and b'fcmp olt double' in producer
    assert b'call i64 @fn_adjust_frame_number(ptr %p0, ptr %p1, i64 ' in producer
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_packed_frame_numeric(', 1)[1].split(b'\n}', 1)[0]
    helper = re.search(rb'ptr (%slot\.helper\.[\w.]+\.0), ptr (%slot\.helper\.[\w.]+\.1), ptr (%slot\.helper\.[\w.]+\.2)\)', advance)
    assert helper, advance
    for operand, field in zip(helper.groups(), (9, 3, 7), strict=True):
        assert operand + b' = getelementptr ' + frame + b', ptr %frame, i32 0, i32 ' + str(field).encode() in advance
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
        edited_source = original.replace('        yield $offset => $low;',
                                         '        echo "marker|";\n        yield $offset => $low;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['packed_numeric/producer.phs'] != original_units['packed_numeric/producer.phs']
        # A new persistent word falls outside the capture-only plan.
        producer.write_text(edited_source.replace(
            '        yield $offset => $low;',
            '        $scratch = (int)$offset;\n        yield $scratch => $low;', 1))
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
        print(f'{mode}: packed widths, float state and by-reference updates, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
