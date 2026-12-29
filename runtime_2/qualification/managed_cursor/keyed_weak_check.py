"""Qualify an owned weak cursor value delivered with a staged text key."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('keyed_weak')
PRIOR = b'a prior heap key\x00with live bytes'
NEXT = b'second heap key\x00with different bytes'
TRACES = (
    (0, b'seen|live|' + PRIOR + b'|inner|outer|Kexpired|', b''),
    (1, b'missing finally|', b'ownership_empty_access\n'),
    (0, b'unopened|K', b''),
    (0, PRIOR + b'|Kexpired|', b''),
    (0, b'seen|seen|inner|outer|live|' + NEXT + b'|Kexpired|', b''),
)
EDITED = (*TRACES[:4], (0, TRACES[4][1].replace(b'seen|seen|', b'seen|resume|seen|'), b''))


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record_start = frozen.index('struct FrameKeyFields')
    record_end = frozen.index('function frame_key_prepare', record_start)
    producer_start = frozen.index('function frame_keyed_weak(')
    producer_end = frozen.index('function frame_keyed_expired(', producer_start)
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[record_start:record_end] + frozen[producer_start:producer_end]
                                          + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='keyed_weak', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['keyed_weak/producer.phs']
    frame = b'%r2.cursor.frame.repeated_keyed_weak = type { i32, i32, ptr }'
    assert frame in producer and frame in units['keyed_weak/main.phs']
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_repeated_keyed_weak(', 1)[1].split(b'\n}', 1)[0]
    assert b'%key.stage = alloca [3 x i64]' in advance
    assert advance.count(b'call void @retain.weak(') == 2, advance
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
        edited_source = original.replace('            yield $owner->label => weak($owner);\n        } finally',
                                         '            echo "resume|";\n            yield $owner->label => weak($owner);\n        } finally', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['keyed_weak/producer.phs'] != original_units['keyed_weak/producer.phs']
        # A persistent text local falls outside the ephemeral key plan.
        producer.write_text(edited_source.replace(
            '            yield $owner->label => weak($owner);',
            '            $snapshot = $owner->label;\n            yield $snapshot => weak($owner);', 1))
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
        print(f'{mode}: keyed weak delivery, prior-pair preservation and retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
