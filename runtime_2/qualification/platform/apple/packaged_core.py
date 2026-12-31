"""Consume a relocated macOS Core package with no Wide runtime or external developer tools on PATH."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[4]
sys.path.insert(0, str(ROOT / 'runtime_2/qualification/core_frozen'))
import check as frozen

PROFILE = '''(version 1)
(allow default)
(deny file-read* (subpath "/opt/homebrew") (subpath "/usr/local"))
(deny network-outbound (remote ip "*:*"))'''


def check(original, work):
    work.mkdir()
    home = work / 'home'
    home.mkdir()
    stage = work / 'producer'
    shutil.copytree(original, stage, symlinks=True)
    subprocess.run([sys.executable, '-B', ROOT / 'runtime_2/platform/apple/tools/bundle.py', stage], check=True)
    manifest = json.loads((stage / 'host-tools/manifest.json').read_bytes())
    assert manifest['profile'] == 'core' and not manifest['review']['missing_notices']
    assert not (stage / 'host-tools/runtime').exists()
    assert not any(name.startswith('runtime/') for name in manifest['entries'])
    archive = work / 'core.tar.gz'
    subprocess.run(['/usr/bin/tar', '-czf', archive, '-C', stage, '.'],
                   env=os.environ | {'COPYFILE_DISABLE': '1'}, check=True)
    subprocess.run(['/usr/bin/shasum', '-a', '256', archive], check=True)
    stage.rename(work / 'retired producer')
    sdk = work / 'Core SDK'
    sdk.mkdir()
    subprocess.run(['/usr/bin/tar', '-xzf', archive, '-C', sdk], check=True)
    subprocess.run(['/usr/bin/shasum', '-a', '256', '-c', 'SHA256SUMS'], cwd=sdk,
                   stdout=subprocess.DEVNULL, check=True)
    subprocess.run(['/bin/chmod', '-R', 'a-w', sdk], check=True)

    def isolated(*args):
        return subprocess.check_output(['/usr/bin/sandbox-exec', '-p', PROFILE, *args], cwd=work,
                                       env={'PATH': '', 'HOME': str(home)}, timeout=120).strip()

    for path in ['/opt/homebrew', '/usr/local']:
        if os.access(path, os.R_OK):
            isolated('/bin/sh', '-c', 'test ! -r "$1"', 'check', path)
    assert b'macos-arm64 arm64-apple-macosx15.0.0' in isolated(sdk / 'scpp', 'targets').splitlines()
    assert f'Clang {sdk}/host-tools/bin/clang'.encode() in isolated(sdk / 'scpp', 'doctor').splitlines()
    app = work / 'core_fixture'
    shutil.copytree(frozen.FIXTURE, app)
    programs = []
    for mode, flags in [('debug', []), ('release', ['--release'])]:
        product = Path(os.fsdecode(isolated(sdk / 'scpp', 'build', *flags, app)))
        assert product == app / 'build' / mode / app.name
        libraries = subprocess.check_output(['/usr/bin/otool', '-L', product], text=True)
        assert [row.split()[0] for row in libraries.splitlines()[1:]] == ['/usr/lib/libSystem.B.dylib'], libraries
        deployed = work / ('standalone-' + mode)
        shutil.copy2(product, deployed)
        programs.append(deployed)
    sdk.chmod(0o755)
    sdk.rename(work / 'retired consumer')
    app.rename(work / 'retired project')
    for program in programs:
        frozen.verify(program, work)
        print(f'{program.name} passed all {len(frozen.CASES)} Core outcomes after SDK retirement')


if __name__ == '__main__':
    if not __debug__ or sys.platform != 'darwin':
        raise SystemExit('Expected native macOS Python with assertions')
    check(*(Path(arg).resolve() for arg in sys.argv[1:]))
