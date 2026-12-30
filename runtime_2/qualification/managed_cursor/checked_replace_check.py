"""Qualify checked suspended shared-owner replacement and weak output in an installed SDK."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('checked_replace')
TRACES = (
    (0, b'first2|suspended|L2|second1|L1|done|L3', b''),
    (1, b'first1|L1|caller finally', b'ownership_empty_access\n'),
    (0, b'first1|attempt|producer finally|L1|caught frame replacement failed|caller finally|expired', b''),
    (0, b'first1|L1|empty', b''),
    (0, b'first1|attempt|L1|second2|producer finally|L2|done', b''),
)


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameOwnerSerial')
    previous = frozen.index('function frame_owner_views()')
    checked = frozen.index('function checked_frame_replacement(')
    end = frozen.index('function check_frame_owner_slots()')
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:previous] + frozen[checked:end] +
                                         (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='checked_frame_replace', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    prefix = 'checked_frame_replace'
    frame = b'%r2.cursor.frame.checked_frame_replacement = type { i32, i32, ptr, ptr }'
    assert frame in units[f'{prefix}/producer.phs'] and frame in units[f'{prefix}/main.phs']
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
        edited_source = original.replace('    $current = $replacement;', '    echo "replace|";\n    $current = $replacement;', 1)
        edited_traces = list(TRACES)
        edited_traces[0] = (0, b'first2|suspended|replace|L2|second1|L1|done|L3', b'')
        edited_traces[1] = (1, b'first1|replace|L1|caller finally', b'ownership_empty_access\n')
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, edited_traces)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['checked_frame_replace/producer.phs'] != original_units['checked_frame_replace/producer.phs']
        # A second live shared local requires a different verified frame plan.
        producer.write_text(edited_source.replace(
            '    $current = $replacement;', '    $extra ?FrameOwner = $replacement;\n    $current = $replacement;', 1))
        denied = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert denied.returncode == 1 and not denied.stdout, denied
        assert b'Unavailable runtime service: generator' in denied.stderr, denied
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, edited_traces)
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()))
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: checked and optional replacement, construction rollback, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
