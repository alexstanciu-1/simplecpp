"""Replay controlled unique and required shared cursor captures in an installed Runtime 2 SDK."""
import argparse
import json
from pathlib import Path
import subprocess

from check import FROZEN, run


SOURCE = Path(__file__).with_name('owned_word')
TRACE = {
    'unique': (
        (0, b'unopened|D|yield9|breakD|done|9D', b''),
        (1, b'opened|D|caller finally', b'ownership_empty_access\n'),
    ),
    'ordered': ((0, b'95D|FDHgenerator argument|FKgenerator argument|D', b''),),
    'required': (
        (0, b'held|9|break|expired', b''),
        (1, b'P|caller finally', b'ownership_empty_access\n'),
    ),
    'unrelated': ((0, b'9D|caller finally|7P', b''),),
}
PRODUCER = dict(unique='unique_capture', ordered='unique_capture_with_word',
                required='required_capture', unrelated='unique_capture')


def stage(project, name):
    fixture = (FROZEN / 'owner_capture_lifetime.phs').read_text()
    record = fixture.split('\n}', 1)[0] + '\n}\n'
    if name == 'ordered':
        start = fixture.index('function unique_capture_with_word(')
        end = fixture.index('class RequiredYieldCapture')
    elif name == 'required':
        start = fixture.index('class RequiredYieldCapture')
        end = fixture.index('function check_generator_outputs()')
        record = ''
    else:
        start = fixture.index('function unique_capture(')
        end = fixture.index('function unique_capture_with_word(')
    project.mkdir()
    (project / 'producer.phs').write_text(record + '\n' + fixture[start:end])
    (project / 'main.phs').write_bytes((SOURCE / f'{name}.phs').read_bytes())
    (project / 'module.json').write_text(json.dumps(dict(
        name=f'cursor_{name}', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, traces):
    for count, expected in enumerate(traces):
        result = subprocess.run([program, *['arg'] * count], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == expected, (program, count, result)
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode, name):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    prefix = f'cursor_{name}'
    consumer = units[f'{prefix}/main.phs']
    producer = units[f'{prefix}/producer.phs']
    fields = 'i32, i32, ptr, i64' if name == 'ordered' else 'i32, i32, ptr'
    frame = f'%r2.cursor.frame.{PRODUCER[name]} = type {{ {fields} }}'.encode()
    assert frame in consumer and frame in producer
    if name == 'unrelated':
        assert b'getelementptr { %control, %r_CapturedOwner }, ptr null, i32 1' in consumer
        assert b'getelementptr %r_PrivateGuard, ptr null, i32 1' in consumer
        assert b'getelementptr { %control, %r_PrivateGuard }, ptr null' not in consumer
    return units


def check(sdk, work):
    assert not (sdk / 'compiler/05_backend/emit_cpp').exists()
    work.mkdir()
    for name in TRACE:
        stage(work / name, name)
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        command = [sdk / 'scpp', 'build', *flags]
        for name, traces in TRACE.items():
            project = work / name
            program = Path(run(*command, project).decode().strip())
            witness(program, traces)
            units = inspect(project, mode, name)
            if name != 'ordered':
                continue
            producer = project / 'producer.phs'
            original = producer.read_text()
            original_product = program.read_bytes()
            producer.write_text(original.replace('yield $suffix;', 'yield 6;'))
            edited = Path(run(*command, project).decode().strip())
            edited_traces = [(0, traces[0][1].replace(b'95D', b'96D'), b'')]
            witness(edited, edited_traces)
            edited_product = edited.read_bytes()
            edited_units = inspect(project, mode, name)
            producer.write_text(original.replace('yield $suffix;', 'yield $suffix + 1;'))
            failed = subprocess.run([*command, project], capture_output=True, timeout=30)
            assert failed.returncode == 1 and not failed.stdout, failed
            assert b'Unavailable runtime service: generator' in failed.stderr, failed
            assert edited.read_bytes() == edited_product and inspect(project, mode, name) == edited_units
            witness(edited, edited_traces)
            producer.write_text(original)
            recovered = Path(run(*command, project).decode().strip())
            assert recovered.read_bytes() == original_product and inspect(project, mode, name) == units
            fresh = work / f'ordered-{mode}-fresh'
            stage(fresh, 'ordered')
            witness(Path(run(*command, fresh).decode().strip()), traces)
        print(f'{mode}: owner captures, evaluation order, failure, private owner locality and warm recovery matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
