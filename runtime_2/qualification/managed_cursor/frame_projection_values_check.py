"""Qualify synchronous unique field projections from a borrowed cursor word."""

import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('frame_projection_values.phs')
NORMAL = b'PZ16|PZ9|prior 9|'
FALSE = b'PZ16|PZprior 16|'
FAILURE = b'PZ16|Pprojection failure|prior 16|'


def stage(project):
    frozen = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    start = frozen.index('struct FrameProjection')
    project.mkdir()
    (project / 'producer.phs').write_text(frozen[start:frozen.index('function frame_projection_byte(', start)])
    (project / 'main.phs').write_bytes(SOURCE.read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name='projection', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, expected):
    for arguments, trace in [((), expected), (('unopened',), b'unopened|')]:
        result = subprocess.run([program, *arguments], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, trace, b''), result
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['projection/producer.phs']
    caller = units['projection/main.phs']
    frame = b'%r2.cursor.frame.frame_projection_values = type { i32, i32, i64 }'
    assert frame in producer and frame in caller
    first = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_projection_values_0(', 1)[1].split(b'\n}', 1)[0]
    second = producer.split(b'define { i64, i64 } @fn_Q_cursor_operation_frame_projection_values_1(', 1)[1].split(b'\n}', 1)[0]
    assert first.index(b'load i64, ptr %p0') < first.index(b'@fn_frame_projected_unique(') < first.index(b'add nsw i64')
    for helper in (first, second):
        assert helper.count(b'@fn_frame_projected_unique(') == 1
        assert b'ptr %s1, ptr %p0)' in helper and b'call void @release(ptr' in helper
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        project = work / mode
        stage(project)
        command = [sdk / 'scpp', 'build', *flags]
        program = Path(run(*command, project).decode().strip())
        witness(program, NORMAL)
        original_units = inspect(project, mode)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()

        producer.write_text(original.replace('ready = true', 'ready = false'))
        witness(Path(run(*command, project).decode().strip()), FALSE)
        producer.write_text(original.replace('echo "P";', 'echo "P";\n    if ($sample === 9) { throw new Exception("projection failure"); }'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, FAILURE)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()

        producer.write_text(original.replace('yield $sample +', 'yield $sample *'))
        failed = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert failed.returncode == 1 and not failed.stdout, failed
        assert b'Unavailable runtime service: generator' in failed.stderr, failed
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, FAILURE)

        producer.write_text(original)
        restored = Path(run(*command, project).decode().strip())
        witness(restored, NORMAL)
        assert restored.read_bytes() == original_product and inspect(project, mode) == original_units
        fresh = work / f'{mode}-fresh'
        stage(fresh)
        witness(Path(run(*command, fresh).decode().strip()), NORMAL)
        assert inspect(fresh, mode).keys() == original_units.keys()
        print(f'{mode}: left snapshot, reference updates, temporary cleanup, failure and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
