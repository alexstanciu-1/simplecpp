"""Audit the native loader and application link inputs in a local guest.py trial."""

from hashlib import file_digest
import json
import os
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile

from guest import digest
from process import CASES
from provenance import verify


APPLICATION = 'runtime_2/platform/windows/utf8.manifest'


def member(path):
    # LLD stores absolute drive paths as inputs/C/path, relative to the tar root.
    if len(path.drive) != 2 or path.drive[1] != ':':
        raise ValueError('Expected a local drive for the SDK and trial')
    return 'inputs/' + path.drive[0] + path.as_posix()[2:]


def audit(trace, inputs, app, library_pins, manifest):
    sdk = inputs / 'SDK'
    libraries = {member(inputs / 'libs' / name): pin for name, pin in library_pins.items()}
    bundled = {member(sdk / name): pin for name, pin in manifest['native'].items()}
    xml = member(sdk / APPLICATION)
    bundled[xml] = manifest['files'][APPLICATION]
    selected = set()
    objects = 0
    with tarfile.open(trace, 'r:') as archive:
        for item in archive:
            name = item.name
            if not item.isfile() or name in selected:
                raise ValueError(f'Unexpected linker entry {name}')
            selected.add(name)
            if name == 'inputs/response.txt':
                continue
            if name.startswith(member(app / '.scpp/release/compiler/native') + '/'):
                if name.endswith('.o'):
                    objects += 1
                    continue
                if name.endswith('/program.exe.manifest.res'):
                    continue
            pin = libraries.get(name, bundled.get(name))
            if not pin:
                raise ValueError(f'Undeclared link input {name}')
            with archive.extractfile(item) as stream:
                actual = file_digest(stream, 'sha256').hexdigest()
            if actual != pin:
                raise ValueError(f'Changed linker input {name}')
    if not objects or xml not in selected or not libraries.keys() <= selected:
        raise ValueError(f'Incomplete application link, missing {libraries.keys() - selected}')
    print(manifest['profile'], len(libraries), 'external libraries,', len(bundled.keys() & selected),
          'packaged inputs and', objects, 'application objects verified')


def verified_trial(trial):
    inputs = trial / 'inputs'
    sdk = inputs / 'SDK'
    record = json.loads((inputs / 'trial.json').read_bytes())
    path = sdk / 'host-tools/manifest.json'
    if record['format'] != 'scpp-private-consumer-v1' or record['manifest'] != digest(path):
        raise ValueError('Mismatched guest trial')
    manifest = json.loads(path.read_bytes())
    if not manifest['private'] or manifest['profile'] != record['profile'] or manifest['target'] != 'windows-x86_64':
        raise ValueError('Expected a private Windows trial')
    verify(sdk)
    external = manifest['external']
    libraries = set(external['msvc_x64'] + external['windows_sdk_x64'])
    if record['profile'] == 'wide':
        for names in external['provider_imports'].values():
            libraries.update(names)
    if libraries != record['libraries'].keys():
        raise ValueError('Trial and host prerequisites differ')
    for name in libraries:
        if digest(inputs / 'libs' / name) != record['libraries'][name]:
            raise ValueError(f'Changed trial library {name}')
    return inputs, record, manifest


def trial_environment(inputs, work):
    system = Path(os.environ['SystemRoot']) / 'System32'
    env = {name: os.environ[name] for name in ('SystemRoot', 'WINDIR', 'COMSPEC', 'PATHEXT')}
    env.update(PATH=str(system), TEMP=str(work), TMP=str(work), LIB=str(inputs / 'libs'))
    return env


def check(trial):
    inputs, record, manifest = verified_trial(trial)
    sdk = inputs / 'SDK'
    with tempfile.TemporaryDirectory(prefix='link audit ') as scratch:
        work = Path(scratch)
        env = trial_environment(inputs, work)
        shell = Path(env['PATH']) / 'WindowsPowerShell/v1.0/powershell.exe'
        observer = Path(__file__).with_name('host_loader.ps1').read_text()
        subprocess.run([shell, '-NoProfile', '-NonInteractive', '-Command', observer],
                       cwd=sdk / 'host-tools/bin', env=env, check=True, timeout=30)
        app = work / 'app'
        app.mkdir()
        if record['profile'] == 'wide':
            for name in ('module.json', 'main.phs'):
                (app / name).write_bytes((CASES / 'wide_selection' / name).read_bytes())
        else:
            (app / 'main.phs').write_text('echo "demo";')
            (app / 'module.json').write_text('{"name":"app","sources":["main.phs"]}')
        trace = work / 'inputs.tar'
        env['LLD_REPRODUCE'] = str(trace)
        subprocess.run([sdk / 'scpp.cmd', 'build', app, '--release'], cwd=work, check=True,
                       stdout=subprocess.PIPE, env=env, timeout=90)
        audit(trace, inputs, app, record['libraries'], manifest)


if __name__ == '__main__':
    if sys.platform != 'win32' or len(sys.argv) != 2:
        raise SystemExit('Usage: python link_inputs.py PRIVATE_TRIAL (native Windows)')
    check(Path(sys.argv[1]).resolve())
