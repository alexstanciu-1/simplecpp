"""Qualify an offline private Windows host pack from a native SDK install."""

from hashlib import sha256
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

from installed import core, wide
from process import CASES, run
from provenance import verify


def check(installed, notices):
    work = installed.parent
    bundle = CASES.parent / 'platform/windows/tools/bundle.py'
    source = work / 'pack'
    command = [sys.executable, '-B', bundle, installed, notices, source]
    missing = subprocess.run([*command[:4], work / 'absent', source], capture_output=True, timeout=30)
    assert missing.returncode and b'Missing or changed package input:' in missing.stderr and not source.exists(), missing
    run(command, work)
    sdk = work / 'moved pack'
    source.rename(sdk)
    verify(sdk.resolve())
    launcher = sdk / 'scpp.cmd'
    host = sdk / 'host-tools'
    manifest = json.loads((host / 'manifest.json').read_bytes())
    inputs = json.loads((host / 'inputs.json').read_bytes())
    for name, pin in inputs['sha256'].items():
        folder = 'notices' if name.endswith('.txt') else 'bin'
        path = host / folder / name
        assert sha256(path.read_bytes()).hexdigest() == pin == manifest['files'][path.relative_to(sdk).as_posix()]
    assert manifest['private'] and manifest['profile'] in {'core', 'wide'}
    missing_files = ['host-tools/bin/ninja.exe', 'host-tools/notices/llvm.txt', 'runtime_2/platform/windows/utf8.manifest']
    if manifest['profile'] == 'wide':
        missing_files.extend('host-tools/notices/' + name for name in inputs['wide_notices'])
    for local in missing_files:
        file = sdk / local
        saved = file.rename(file.with_suffix('.saved'))
        failed = subprocess.run([launcher, 'doctor'], capture_output=True, timeout=30)
        assert failed.returncode == 1 and local.encode() in failed.stderr, failed
        saved.rename(file)
    print('Host tool hashes and notices matched. Missing inputs rejected without fallback.', flush=True)
    os.environ['SCPP_TEST_READOBJ'] = shutil.which('llvm-readobj.exe')
    path = os.environ['SystemRoot'] + r'\System32'
    os.environ['PATH'] = path
    for name in ('LIB', 'INCLUDE', 'LIBPATH', 'VCToolsInstallDir', 'WindowsSdkDir'):
        os.environ.pop(name, None)
    doctor = run([launcher, 'doctor'], work)
    assert str(host / 'bin/clang.exe').encode().lower() in doctor.replace(b'/', b'\\').lower(), doctor
    assert b'windows-x86_64' in run([launcher, 'targets'], work)
    app = work / 'fresh app'
    run([launcher, 'new', app], work)
    (app / 'main.phs').write_text('''$path string = "";
take($path, $found) = getenv("PATH");
if (!$found) return 1;
echo $path;''')
    empty = work / 'empty lib'
    empty.mkdir()
    failed = subprocess.run([launcher, 'build', app], capture_output=True, timeout=30, env=os.environ | {'LIB': str(empty)})
    assert failed.returncode and b'libcmt.lib' in failed.stderr, failed
    assert not (app / 'build/debug/fresh app.exe').exists()
    selector = subprocess.run([sdk / 'scpp-selector.cmd'], capture_output=True, timeout=30)
    assert selector.returncode == 1 and b'Expected an inventory' in selector.stderr, selector
    run([launcher, 'run', app], work, path.encode())
    run([launcher, 'test', app], work)
    print('Relocated doctor, targets, new, run and test passed. The application saw only System32.', flush=True)
    if manifest['profile'] == 'wide':
        wide(sdk, work)
        subprocess.run([sys.executable, '-B', Path(__file__).with_name('selector.py'), sdk], cwd=work, check=True, timeout=360)
    else:
        core(work, [launcher])
    sdk.rename(work / 'retired')
    run([app / 'build/debug/fresh app.exe'], work, path.encode())
    print('Standalone program passed after retiring the SDK.')


if __name__ == '__main__':
    if sys.platform != 'win32' or not __debug__:
        raise RuntimeError('Expected native Python with assertions')
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
