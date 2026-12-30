"""Qualify weak capture and weak yield through installed Runtime 2 cursor frames."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess

from check import run


SOURCE = Path(__file__).with_name('weak')
TRACES = (
    b'start|first|second|D9|done|start|break|D9|expired|reset|D9|empty',
    b'unopened|live|D9|expired|empty|empty|',
    b'first|producer finally|D9|caught advance|caller finally|expired',
    b'D9|caught capture|caller finally|original|D9',
)


def stage(project):
    project.mkdir()
    for path in SOURCE.glob('*.phs'):
        shutil.copyfile(path, project / path.name)
    (project / 'module.json').write_text(json.dumps(dict(
        name='weak_cursor', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, traces=TRACES):
    for count, trace in enumerate(traces):
        assert run(program, *['arg'] * count) == trace, (program, count)
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed


def inspect(project, mode):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    producer = units['weak_cursor/producer.phs']
    for name in ('weak_output', 'copy_observer'):
        frame = f'%r2.cursor.frame.{name} = type {{ i32, i32, ptr }}'.encode()
        assert frame in producer and frame in units['weak_cursor/main.phs']
    assert b'define internal void @cursor_retire_copy_observer' in producer
    assert b'call void @release.weak(ptr %owner)' in producer
    assert b'call void @retain.weak(ptr %yield.' in producer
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
        edited_source = original.replace('"start|"', '"edited|"')
        edited_traces = [trace.replace(b'start|', b'edited|') for trace in TRACES]
        producer.write_text(edited_source)
        edited = Path(run(*command, project).decode().strip())
        witness(edited, edited_traces)
        edited_units = inspect(project, mode)
        edited_product = edited.read_bytes()
        assert edited_units['weak_cursor/producer.phs'] != original_units['weak_cursor/producer.phs']
        # A third suspended strong owner falls outside the qualified two-slot frame.
        producer.write_text(edited_source.replace(
            '    yield weak($source);',
            '    $extra shared<Observed> = new Observed();\n'
            '    $third shared<Observed> = new Observed();\n'
            '    yield weak($source);', 1))
        rejected = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert rejected.returncode == 1 and not rejected.stdout, rejected
        assert b'Unavailable runtime service: generator' in rejected.stderr, rejected
        assert edited.read_bytes() == edited_product and inspect(project, mode) == edited_units
        witness(edited, edited_traces)
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product and inspect(project, mode) == original_units
        cold = work / f'{mode}-fresh'
        stage(cold)
        witness(Path(run(*command, cold).decode().strip()))
        assert inspect(cold, mode).keys() == original_units.keys()
        print(f'{mode}: weak delivery, expiry, failure, producer edit, rollback and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
