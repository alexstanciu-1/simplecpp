"""Qualify a fallible unique-owner replacement call on cursor resume."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_call_values.phs')
OWNER_FIRST = 'owner: move($incoming), word: frame_call_word($word + $offset)'
WORD_FIRST = 'word: frame_call_word($word + $offset), owner: move($incoming)'
TRACES = (b'JF3R3Q2JQ1AF0Q3Q4X', b'unopened|Q1', b'first 2|abandon|Q2Q1')
REORDERED = (b'JF3R3Q2JQ1AF0Q4Q3X', *TRACES[1:])


def section(source, first, after):
    start = source.index(first)
    return source[start:source.index(after, start)]


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    project.mkdir()
    (project / 'producer.phs').write_text(
        section(frozen, 'struct FrameOwnerSerial', 'class FrameOwner')
        + section(frozen, 'struct LocalCursorOwner', 'function frame_unique_locals(')
        + section(frozen, 'function computed_frame_owner', 'struct FrameProjection')
    )
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='frame_calls', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, expected):
    for count, trace in enumerate(expected):
        result = subprocess.run([program, *['arg'] * count], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, trace, b''), (count, result)
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode, owner_first):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['frame_calls/producer.phs']
    caller = units['frame_calls/main.phs']
    frame = b'%r2.cursor.frame.frame_call_values = type { i32, i32, ptr, i64, i64, ptr }'
    assert frame in producer and frame in caller
    call = producer.split(b'define i64 @fn_Q_cursor_operation_frame_call_values_2(', 1)[1].split(b'\n}', 1)[0]
    suffix = call.index(b'@fn_frame_call_word(')
    move = call.index(b'store ptr null, ptr %p')
    relay = call.index(b'@fn_relay_frame_owner(')
    assert (move < suffix < relay) if owner_first else (suffix < move < relay)
    assert b'@retain(' not in call
    advance = producer.split(b'define {i64, i64} @fn_Q_cursor_next_frame_call_values(', 1)[1].split(b'\n}', 1)[0]
    assert b'@fn_Q_cursor_operation_frame_call_values_2(ptr %owner.stage,' in advance
    failed = advance.split(b'\ncomputed.fail.1.1:', 1)[1].split(b'\ncomputed.ok.1.1:', 1)[0]
    assert b'@cursor_drain_frame_call_values' in failed and b'%owner.stage' not in failed
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        project = work / mode
        stage(project)
        command = [sdk / 'scpp', 'build', *flags]
        program = Path(run(*command, project).decode().strip())
        witness(program, TRACES)
        original_units = inspect(project, mode, owner_first=True)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()
        assert OWNER_FIRST in original
        alternate = original.replace(OWNER_FIRST, WORD_FIRST)
        producer.write_text(alternate)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, REORDERED)
        edited_units = inspect(project, mode, owner_first=False)
        edited_product = edited.read_bytes()

        producer.write_text(alternate.replace('owner: move($incoming)', 'owner: computed_frame_owner()'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: generator' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode, owner_first=False) == edited_units
        witness(edited, REORDERED)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, TRACES)
        assert restored.read_bytes() == original_product and inspect(project, mode, owner_first=True) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), TRACES)
        assert inspect(fresh, mode, owner_first=True).keys() == original_units.keys()
        print(f'{mode}: written order, checked rollback, retirement, warm and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
