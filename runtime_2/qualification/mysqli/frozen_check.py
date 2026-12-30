"""Run the unchanged published mysqli fixture through installed LLVM 2."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

from fixture import database

ROOT = Path(__file__).resolve().parents[3]
sys.path.insert(0, str(ROOT / 'compiler/tests'))
from module_services import check_mysqli


FIXTURE = ROOT / 'compiler/tests/fixtures/lowered_ir/mysqli_module'


def verify_build(stage, project, mode, env, archives):
    flags = ('--release',) if mode == 'release' else ()
    built = subprocess.run([stage / 'scpp', 'build', project, *flags], env=env, capture_output=True, timeout=15)
    assert (built.returncode, built.stderr) == (0, b''), built
    executable = Path(os.fsdecode(built.stdout.strip()))
    generated = project / f'.scpp/{mode}/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    sources = json.loads((project / 'module.json').read_text())['sources']
    assert all(manifest['sources']['database/' + file].endswith('.ll') for file in sources), manifest
    assert archives <= set(map(Path, manifest['link_inputs'])), manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls')), manifest
    assert not any(manifest['adapters'].values()) and not list(generated.glob('*.cpp')), manifest
    dependencies = subprocess.check_output(['readelf', '-d', executable], timeout=5)
    assert set(re.findall(rb'\(NEEDED\).*\[(.*?)\]', dependencies)) == {b'libc.so.6', b'libmariadb.so.3'}
    return executable


def qualify(stage, work, references):
    work.mkdir()
    project = work / 'fixture'
    shutil.copytree(FIXTURE, project)
    package = stage / 'runtime_2/mysqli'
    pin = json.loads((package / 'module.json').read_text())['publication']
    generation = package / pin
    serialized = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(serialized).hexdigest() == pin
    archives = {generation / (digest + '.a') for digest in json.loads(serialized)['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    env = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}
    programs = [(str(reference), reference) for reference in references]
    programs += [(mode, verify_build(stage, project, mode, env, archives)) for mode in ('debug', 'release')]
    with tempfile.TemporaryDirectory(prefix='scpp-mq-') as tmp:
        with database(Path(tmp), env) as socket:
            for index, (mode, executable) in enumerate(programs):
                execution = work / f'run-{index}'
                execution.mkdir()
                check_mysqli(executable, execution, mode, socket, db_env=env)
                print(f'{mode} passed seven fixture branches.', flush=True)
    print(f'Frozen mysqli fixture passed on {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('reference', nargs='*', type=Path)
    args = parser.parse_args()
    qualify(args.stage.resolve(), args.work.resolve(), [path.resolve() for path in args.reference])
