"""Qualify weak output backed by two independently live shared frame locals."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('owner_views')
TRACES = (
    (0, b'L1L2CBL3AYL4E', b''),
    (0, b'unopened|', b''),
    (0, b'first 1|P|L1frame replacement failed|first expired|retired|', b''),
    (0, b'first 1|second 2|first live|L2P|L1retired|', b''),
    (0, b'first 1|second 2|consumer failed|first live|L2P|L1retired|', b''),
    (0, b'first 1|second 2|L2P|L1first expired|retired|', b''),
)
EDITED = tuple((status, b'marker|' + stdout if index >= 2 else stdout, stderr)
               for index, (status, stdout, stderr) in enumerate(TRACES))


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameOwnerSerial')
    end = frozen.index('function frame_weak_locals(', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end] + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='owner_views', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['owner_views/producer.phs']
    caller = units['owner_views/main.phs']
    assert b'%r2.cursor.frame.frame_owner_views = type { i32, i32, ptr, ptr }' in producer
    assert b'%r2.cursor.frame.guarded_two_owners = type { i32, i32, ptr, ptr }' in caller
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_owner_views(', 1)[1].split(b'\n}', 1)[0]
    assert b'%local.owner.0 = getelementptr %r2.cursor.frame.frame_owner_views, ptr %frame, i32 0, i32 2' in advance
    assert b'%local.owner.1 = getelementptr %r2.cursor.frame.frame_owner_views, ptr %frame, i32 0, i32 3' in advance
    retain = re.search(rb'(%owner\.[\d.]+) = load ptr, ptr %local.owner.0\n  call void @retain\(ptr \1\)', advance)
    assert retain and b'store ptr ' + retain[1] + b', ptr %local.owner.0' in advance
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
        edited_source = original.replace('        yield weak($first);', '        echo "marker|";\n        yield weak($first);', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['owner_views/producer.phs'] != original_units['owner_views/producer.phs']
        # A third suspended owner falls outside the qualified two-slot frame.
        producer.write_text(edited_source.replace('        yield weak($first);',
                                                  '        $extra ?FrameOwner;\n        yield weak($first);', 1))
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
        print(f'{mode}: two owner slots, checked replacement and reverse retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
