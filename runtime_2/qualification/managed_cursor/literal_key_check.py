"""Qualify canonical literal text keys from a capture-free cursor."""

import argparse
import json
import re
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('literal_key')
SECOND = b'heap literal key\x00with live bytes'
THIRD = b'another heap literal key\x00that stays counted'
PREFIX = b':1|' + SECOND + b':2|'
CLEANUP = b'inner|outer|'
TRACES = (
    (0, b'provider key:18|', b''),
    (0, b'unopened|', b''),
    (0, b':1|prior :1|' + CLEANUP, b''),
    (0, PREFIX + b'consumer failed|prior ' + SECOND + b':2|' + CLEANUP, b''),
    (0, PREFIX + b'3|' + CLEANUP + b'prior ' + SECOND + b':2|', b''),
    (0, PREFIX + THIRD + b':3|' + CLEANUP + b'prior ' + THIRD + b':3|', b''),
)
EDITED = ((0, b'edited key:18|', b''), *TRACES[1:])


def stage(project):
    frozen = FROZEN / 'owner_capture_lifetime_provider.phs'
    project.mkdir()
    (project / 'producer.phs').write_text(frozen.read_text() + '\n' + (SOURCE / 'controls.phs').read_text())
    (project / 'main.phs').write_bytes((SOURCE / 'main.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='literal_key', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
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
    producer = units['literal_key/producer.phs']
    caller = units['literal_key/main.phs']
    frame = b'%r2.cursor.frame.frame_literal_key = type { i32, i32, i64 }'
    assert frame in producer and frame in caller
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_observed_literal_keys(', 1)[1].split(b'\n}', 1)[0]
    assert b'%key.stage = alloca [3 x i64]' in advance
    assert len(re.findall(rb'call i64 @r2\.[^\n]+\(ptr %key.stage, ptr @literal\.', advance)) == 2, advance
    assert b'ptr %key.out' in advance and b'call void @bytes.wide_in23x24_u8.drop(ptr %key.stage)' in advance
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
        edited_source = original.replace('"provider key"', '"edited key"', 1)
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, EDITED)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['literal_key/producer.phs'] != original_units['literal_key/producer.phs']
        # A persistent text local is outside the capture-free literal plan.
        producer.write_text(edited_source.replace('    yield "edited key" => 18;',
                                                  '    $saved = "edited key";\n    yield $saved => 18;', 1))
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
        print(f'{mode}: capture-free literal keys, lazy delivery and retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
