"""Qualify owned text staging, reassignment and keys in a packed cursor."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('packed_text')
LABEL = b'a prior heap key\x00with live bytes'
NEXT = b'a replacement heap key\x00with live bytes and a much longer suffix to force growth'
TRACES = (
    (0, b'TRC8C7C9FC10H', b''),
    (0, LABEL + b':3|' + NEXT + b':2|C2C1prior ' + NEXT + b':2|caller first:caller next|expired|', b''),
    (0, b'Fpacked capture failed|2|' + LABEL + b':' + NEXT + b'|C2C1', b''),
    (0, b'FC2packed capture failed|' + LABEL + b':' + NEXT + b'|C1', b''),
    (0, b'unopened|C2C1', b''),
    (1, b'previous destination:18|C2C1', b'ownership_empty_access\n'),
)
EDITED = ((0, b'Tmarker|RC8C7C9FC10H', b''),
          (0, TRACES[1][1].replace(b':3|', b':3|marker|'), b''), *TRACES[2:])


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'struct PackedFrameItem', 'function packed_frame_items(')
        + source_slice(frozen, 'function fail_packed_capture(', 'function check_packed_frame(')
        + source_slice(frozen, 'function packed_frame_text(', 'function adjust_frame_number(')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='packed_text', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['packed_text/producer.phs']
    caller = units['packed_text/main.phs']
    frame = b'%r2.cursor.frame.packed_frame_text'
    definition = frame + b' = type { i32, i32, [3 x i64], ptr, ptr, [3 x i64], i64 }'
    assert definition in producer and definition in caller
    assert b' = alloca ' + frame + b', align 8' in caller
    for unit in (producer, caller):
        assert re.search(rb'call void @llvm.memcpy.p0.p0.i64\(ptr %capture\.[0-9]+\.0, ptr %s[0-9]+, i64 24', unit)
        assert re.search(rb'call void @llvm.memcpy.p0.p0.i64\(ptr %capture\.[0-9]+\.3, ptr %s[0-9]+, i64 24', unit)
    retire = producer.split(b'define internal void @cursor_retire_packed_frame_text(', 1)[1].split(b'\n}', 1)[0]
    assert re.findall(rb'call void (@(?:release|bytes\.wide_in23x24_u8\.drop))\(ptr %(?:owner|slot)\.([0-9]+)\)', retire) == [
        (b'@bytes.wide_in23x24_u8.drop', b'5'), (b'@release', b'4'),
        (b'@release', b'3'), (b'@bytes.wide_in23x24_u8.drop', b'2')]
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_packed_frame_text(', 1)[1].split(b'\n}', 1)[0]
    assert re.findall(rb'@bytes\.wide_in23x24_u8\.copy\(ptr (%key\.stage|%text\.local)', advance) == [
        b'%key.stage', b'%text.local', b'%key.stage']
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
        edited_source = original.replace('        $label = $next;',
                                         '        echo "marker|";\n        $label = $label;\n        $label = $next;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['packed_text/producer.phs'] != original_units['packed_text/producer.phs']
        # A new text local falls outside the capture-only plan.
        producer.write_text(edited_source.replace(
            '        yield $label => $right->id;',
            '        $scratch = $label;\n        yield $scratch => $right->id;', 1))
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
        print(f'{mode}: packed text snapshots, key copies and reverse retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
