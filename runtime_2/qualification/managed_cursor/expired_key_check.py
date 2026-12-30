"""Qualify weak capture expiry while staging a cursor text key."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('expired_key')
PRIOR = b'a prior heap key\x00with live bytes'
EMPTY = b'ownership_empty_access\n'
TRACES = (
    (1, b'seen|Kinner|outer|' + PRIOR + b':20|', EMPTY),
    (1, b'', EMPTY),
    (0, b'Kunopened|', b''),
    (0, b'seen|V|seen|inner|outer|' + PRIOR + b':17|K', b''),
)
EDITED = (*TRACES[:3], (0, TRACES[3][1].replace(b':17|', b':19|'), b''))


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameKeyFields')
    end = frozen.index('function frame_keyed_weak', start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:end] + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='expired_key', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['expired_key/producer.phs']
    frame = b'%r2.cursor.frame.expiry_after_yield = type { i32, i32, ptr }'
    assert frame in producer and frame in units['expired_key/main.phs']
    retire = producer.split(b'define internal void @cursor_retire_expiry_after_yield(', 1)[1].split(b'\n}', 1)[0]
    assert b'call void @release.weak(' in retire
    assert b'call void @release(' not in retire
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
        edited_source = original.replace('echo "V|";\n    return 17;', 'echo "V|";\n    return 19;', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['expired_key/producer.phs'] != original_units['expired_key/producer.phs']
        # A persistent text local falls outside the ephemeral key plan.
        producer.write_text(edited_source.replace(
            '            yield lock($watch)->label => 20;',
            '            $snapshot = lock($watch)->label;\n            yield $snapshot => 20;', 1))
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
        print(f'{mode}: weak expiry, paired delivery and ordered retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
