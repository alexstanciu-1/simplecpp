"""Qualify lazy weak observer selection in packed cursor frames."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('selected_observer')
TRACES = (
    (0, b'live|empty|Dexpired|', b''),
    (0, b'Dfallback|D', b''),
    (0, b'Dunopened|', b''),
    (0, b'Q|Dyield|X|inner|outer|observer failed|expired|', b''),
    (0, b'Q|X|inner|outer|observer failed|live|D', b''),
    (0, b'Q|Dyield|expired|inner|outer|', b''),
)
EDITED = ((0, b'edit|live|edit|empty|Dedit|expired|', b''), (0, b'Dedit|fallback|D', b''), *TRACES[2:])


def source_slice(frozen, first, following):
    start = frozen.index(first)
    return frozen[start:frozen.index(following, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    original = (
        source_slice(frozen, 'class YieldedFieldOwner', 'class YieldedFieldHolder')
        + source_slice(frozen, 'function frame_selected_observer(', 'function frame_yielded_owner(')
    )
    project.mkdir()
    (project / 'producer.phs').write_text(original + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='selected_observer', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['selected_observer/producer.phs']
    caller = units['selected_observer/main.phs']
    frame = b'%r2.cursor.frame.frame_selected_observer = type { i32, i32, i64, ptr, ptr }'
    assert frame in producer and frame in caller
    choose = producer.split(b'define i64 @fn_Q_cursor_operation_frame_selected_observer_0(', 1)[1].split(b'\n}', 1)[0]
    assert re.search(rb'\nmatch[0-9]+:\n  %[\w.]+ = load ptr, ptr %p1\n', choose)
    assert re.search(rb'\nmatch_default[0-9]+:\n  %[\w.]+ = load ptr, ptr %p2\n', choose)
    assert choose.count(b'= load ptr, ptr %p1\n') == choose.count(b'= load ptr, ptr %p2\n') == 1
    assert b'@lock' not in choose
    retire = producer.split(b'define internal void @cursor_retire_frame_selected_observer(', 1)[1].split(b'\n}', 1)[0]
    assert re.findall(rb'call void @release.weak\(ptr %owner\.([0-9]+)\)', retire) == [b'4', b'3']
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
        edited_source = original.replace('    yield match (true) { $choose',
                                         '    echo "edit|";\n    yield match (true) { $choose', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['selected_observer/producer.phs'] != original_units['selected_observer/producer.phs']
        # A persistent weak local is a different frame lifetime.
        producer.write_text(edited_source.replace('    yield match (true) { $choose',
                                                  '    $scratch = $watch;\n    yield match (true) { $choose', 1))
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
        print(f'{mode}: selected-arm reads, expired weak identity and cleanup, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
