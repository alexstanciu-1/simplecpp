"""Qualify cross-unit shared capture and exact shared yield on an installed Runtime 2 SDK."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

from check import run


SOURCE = Path(__file__).with_name('shared')
FRAME = b'%r2.cursor.frame.shared_output = type { i32, i32, ptr }'
OUTCOMES = (
    b'held|start|10|10|finish|completed|D10|expired|start|null|null|finish|D8',
    b'unopened|D9|expired',
    b'capture|D7|caught capture failed|caller finallyD9',
    b'D9start|17|17|finish|D17|caller finally',
)


def stage(project):
    project.mkdir()
    for path in SOURCE.glob('*.phs'):
        shutil.copyfile(path, project / path.name)
    (project / 'module.json').write_text(json.dumps(dict(
        name='shared_cursor', general_api=True, entry='main.phs', sources=['main.phs', 'producer.phs'],
        dependencies=dict(runtime=dict(modules=['numeric'])),
    )))


def witness(program, outcomes=OUTCOMES):
    for count, expected in enumerate(outcomes):
        assert run(program, *['arg'] * count) == expected, (program, count)


def inspect(project, mode, program):
    generated = project / '.scpp' / mode / 'compiler/generated'
    receipt = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert receipt['format'] == 'scpp-llvm-text-v1', receipt
    assert not any(receipt[key] for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), receipt
    assert not any(receipt['adapters'].values()), receipt
    units = {source: (generated / filename).read_bytes() for source, filename in receipt['sources'].items()}
    assert all(hashlib.sha256(unit).hexdigest() == receipt['artifacts'][receipt['sources'][source]]
               for source, unit in units.items())
    assert FRAME in units['shared_cursor/main.phs'] and FRAME in units['shared_cursor/producer.phs']
    assert b'define internal void @cursor_retire_shared_output' in units['shared_cursor/producer.phs']
    needed = run('readelf', '-d', program)
    assert needed.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in needed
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
        original_units = inspect(project, mode, program)
        original_product = program.read_bytes()
        producer = project / 'producer.phs'
        original = producer.read_text()
        producer.write_text(original.replace('"start|"', '"edited|"'))
        edited = Path(run(*command, project).decode().strip())
        witness(edited, [expected.replace(b'start|', b'edited|') for expected in OUTCOMES])
        edited_units = inspect(project, mode, edited)
        assert edited_units['shared_cursor/producer.phs'] != original_units['shared_cursor/producer.phs']
        edited_product = edited.read_bytes()
        # Edit only the producer. A distinct owned yield still requires the general cursor service.
        producer.write_text(original.replace('yield $source;', 'yield new CapturedOwner();', 1))
        rejected = subprocess.run([*command, project], capture_output=True, timeout=30)
        assert rejected.returncode == 1 and not rejected.stdout, rejected
        assert b'Unavailable runtime service: generator' in rejected.stderr, rejected
        assert edited.read_bytes() == edited_product and original_product != edited_product
        assert inspect(project, mode, edited) == edited_units
        witness(edited, [expected.replace(b'start|', b'edited|') for expected in OUTCOMES])
        producer.write_text(original)
        recovered = Path(run(*command, project).decode().strip())
        witness(recovered)
        assert recovered.read_bytes() == original_product
        assert inspect(project, mode, recovered) == original_units
        cold = work / f'{mode}-fresh'
        stage(cold)
        fresh = Path(run(*command, cold).decode().strip())
        witness(fresh)
        assert inspect(cold, mode, fresh).keys() == original_units.keys()
        print(f'{mode}: shared capture and yield, producer edit, rollback and clean replay matched.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    check(args.sdk.resolve(), args.work.resolve())
