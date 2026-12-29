"""Qualify weak capture clearing, weak locals, and temporary observer retirement."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('weak_locals')
TRACES = (
    (0, b'DDDW', b''),
    (0, b'Dunopened|', b''),
    (0, b'Dfirst|second|Dexpired|', b''),
    (0, b'drop 1|first|rejected|P|observer construction failed|expired|', b''),
    (0, b'drop 1|first|drop 2|observed expired|P|saved expired|', b''),
    (0, b'drop 1|first|drop 2|observed expired|saved expired|P|', b''),
)
EDITED = ((0, b'DDedit|DW', b''), *TRACES[1:])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record_start = frozen.index('struct CapturedOwner')
    record_end = frozen.index('function check_shared_capture(', record_start)
    start = frozen.index('function frame_weak_locals(')
    end = frozen.index('struct LocalCursorOwner', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[record_start:record_end] + frozen[start:end]
                                          + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='weak_locals', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['weak_locals/producer.phs']
    caller = units['weak_locals/main.phs']
    frame = b'%r2.cursor.frame.frame_weak_locals = type { i32, i32, ptr, ptr, ptr, ptr }'
    assert frame in producer and frame in caller
    drain = producer.split(b'define internal i64 @cursor_drain_frame_weak_locals(', 1)[1].split(b'\n}', 1)[0]
    assert re.findall(rb'call void (@release(?:\.weak)?)\(ptr %owner.drop.([0-9]+)\)', drain) == [
        (b'@release.weak', b'1'), (b'@release', b'2'), (b'@release.weak', b'3')]
    temporary = producer.split(b'define i64 @fn_Q_cursor_operation_frame_weak_locals_1(', 1)[1].split(b'\n}', 1)[0]
    assert temporary.index(b'call void @release(ptr ') < temporary.rindex(b', ptr %out')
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
        edited_source = original.replace('    $watch = weak(new CapturedOwner());',
                                         '    echo "edit|";\n    $watch = weak(new CapturedOwner());', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['weak_locals/producer.phs'] != original_units['weak_locals/producer.phs']
        # A third weak local falls outside the qualified two-observer frame.
        producer.write_text(edited_source.replace('    $empty weak<CapturedOwner>;',
                                                  '    $extra weak<CapturedOwner>;\n    $empty weak<CapturedOwner>;', 1))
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
        print(f'{mode}: weak capture, temporary expiry and checked observer rollback, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
