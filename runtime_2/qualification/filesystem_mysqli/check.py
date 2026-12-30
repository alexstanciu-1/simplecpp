"""Check owned scan names as retained MySQLi byte inputs in the same SDK."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'mysqli'))
from fixture import database


def published_archive(sdk, module):
    package = sdk / 'runtime_2' / module
    pin = json.loads((package / 'module.json').read_text())['publication']
    generation = package / pin
    interface = (generation / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    digest, = json.loads(interface)['archives']
    archive = generation / (digest + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return archive


def verify(sdk, work):
    project = work / 'scan_and_bind'
    project.mkdir(parents=True)
    shutil.copyfile(HERE / 'main.phs', project / 'main.phs')
    modules = ['filesystem', 'mysqli']
    (project / 'module.json').write_text(json.dumps({
        'name': project.name, 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': modules}},
    }))
    directory = work / 'names'
    directory.mkdir()
    for name in (b'long-for-owned-storage-name-' + b'x' * 39, b'A', b'\xff'):
        with open(os.fsencode(directory) + b'/' + name, 'wb'):
            pass

    archives = {module: published_archive(sdk, module) for module in modules}
    env = os.environ | {'XDEBUG_MODE': 'off', 'LC_ALL': 'C'}
    with tempfile.TemporaryDirectory(prefix='scpp-scan-db-') as temporary:
        with database(Path(temporary), env) as address:
            for mode, flags in (('debug', ()), ('release', ('--release',))):
                build = subprocess.run([sdk / 'scpp', 'build', project, *flags],
                                       capture_output=True, timeout=30, env=env)
                assert (build.returncode, build.stderr) == (0, b''), build
                program = Path(build.stdout.decode().strip())
                generated = project / '.scpp' / mode / 'compiler/generated'
                receipt = json.loads((generated / 'llvm-manifest.json').read_text())
                assert set(archives.values()) <= set(map(Path, receipt['link_inputs'])), receipt
                assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), receipt
                assert not any(receipt['adapters'].values()) and not list(generated.rglob('*.cpp')), receipt
                result = subprocess.run([program, directory, address], capture_output=True, timeout=15, env=env)
                assert (result.returncode, result.stdout, result.stderr) == (
                    0, b'sorted|counted|empty|null|rebound', b''), (mode, result)
                print(f'{mode} matches the scan and retained-byte cases', flush=True)
    for module, archive in archives.items():
        print(f'{module} publication {archive.parent.name}, archive {archive.stem}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
