"""Qualify independently owned cursor results from a shared holder field."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('yielded_owner')
TRACES = (
    (0, b'DG', b''),
    (1, b'inner|outer|prior 8|I8|', b'ownership_empty_access\n'),
    (0, b'unopened|H|I1|', b''),
    (0, b'first 1|P|H|producer failed|kept 1|I1|expired|', b''),
    (0, b'I1|first 2|inner|outer|H|kept 2|I2|expired|', b''),
    (0, b'I1|first 2|empty|inner|outer|H|kept 2|I2|expired|', b''),
)
EDITED = ((0, b'Dedited|', b''), *TRACES[1:])


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('class YieldedFieldOwner')
    end = frozen.index('if (cli_argc() === 8)', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end] + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='yielded_owner', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['yielded_owner/producer.phs']
    caller = units['yielded_owner/main.phs']
    assert b'%r2.cursor.frame.frame_yielded_owner = type { i32, i32, ptr }' in producer
    assert b'%r2.cursor.frame.observed_field = type { i32, i32, ptr }' in caller
    snapshot = producer.split(b'define i64 @fn_Q_cursor_operation_frame_yielded_owner_0(', 1)[1].split(b'\n}', 1)[0]
    assert b'getelementptr %r_YieldedFieldHolder' in snapshot and b'call void @retain(' in snapshot
    assert b'@malloc' not in snapshot
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_yielded_owner(', 1)[1].split(b'\n}', 1)[0]
    assert b'%owner.stage = alloca ptr' in advance
    assert re.search(rb'computed\.ok\.[0-9.]+:\n  %[\w.]+ = load ptr, ptr %owner.stage', advance)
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
        edited_source = original.replace('    echo "G";', '    echo "edited|";', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['yielded_owner/producer.phs'] != original_units['yielded_owner/producer.phs']
        # A persistent strong local needs a distinct frame lifetime.
        producer.write_text(edited_source.replace('    yield $holder->item;',
                                                  '    $saved = $holder->item;\n    yield $saved;', 1))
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
        print(f'{mode}: yielded field identity, independent lifetime and cleanup, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
