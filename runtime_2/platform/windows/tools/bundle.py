"""Build a private, offline Windows host pack from a fresh native SDK installation."""

from hashlib import file_digest
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile


HERE = Path(__file__).resolve().parent
TARGET_TOOLS = HERE.parents[1] / 'linux/tools'
sys.path.insert(0, str(TARGET_TOOLS))
from target_package import compiler_identity


def digest(path):
    with path.open('rb') as stream:
        return file_digest(stream, 'sha256').hexdigest()


def installed_tools(notices):
    where = Path(os.environ['ProgramFiles(x86)']) / 'Microsoft Visual Studio/Installer/vswhere.exe'
    vs = Path(subprocess.check_output([where, '-latest', '-products', '*', '-requires',
        'Microsoft.VisualStudio.Component.VC.Tools.x86.x64', '-property', 'installationPath', '-utf8']).decode().strip())
    php = Path(shutil.which('php.exe')).parent
    llvm = Path(shutil.which('clang.exe')).parent
    return {
        **{name: php / name for name in ('php.exe', 'php8ts.dll', 'license.txt', 'readme-redist-bins.txt')},
        **{name: llvm / name for name in ('clang.exe', 'lld-link.exe', 'llvm-ar.exe')},
        'ninja.exe': Path(shutil.which('ninja.exe')),
        'vcruntime140.dll': vs / 'VC/Redist/MSVC/14.44.35112/x64/Microsoft.VC143.CRT/vcruntime140.dll',
        **{name: vs / 'Licenses/1033' / name for name in ('Redist.txt', 'ThirdPartyNotices.txt')},
        **{name: notices / name for name in ('llvm.txt', 'clang.txt', 'lld.txt', 'ninja.txt')},
    }


def companion_files(root, files):
    roles = {'regex': 'pcre2', 'curl': 'curl', 'mysqli': 'mariadb', 'webview': 'webview2', 'fcgi': 'fcgi'}
    for module, role in roles.items():
        package = root / 'runtime_2' / module
        generation = json.loads((package / 'module.json').read_bytes())['publication']
        if not re.fullmatch('[a-f0-9]{64}', generation):
            raise ValueError(f'Unexpected publication for {module}')
        source = package / generation
        receipt = source / f'{role}-notice.json'
        data = json.loads(receipt.read_bytes())
        archive = data['archive_sha256']
        if (data['format'] != f'runtime-2-{role}-notice-v1' or not data['origin']
                or not re.fullmatch('[a-f0-9]{64}', archive) or digest(source / (archive + '.a')) != archive):
            raise ValueError(f'Invalid companion receipt for {module}')
        files[receipt.relative_to(root).as_posix()] = digest(receipt)
        checks = {f'LICENSE.{role}.txt': data['notice_sha256']}
        if role == 'webview2':
            checks['NOTICE.webview2.txt'] = data['attribution_sha256']
        if role == 'pcre2':
            checks['LICENSE.unicode.txt'] = digest(source / 'LICENSE.unicode.txt')
        for name, pin in checks.items():
            path = source / name
            if digest(path) != pin:
                raise ValueError(f'Changed companion notice: {name}')
            files[path.relative_to(root).as_posix()] = pin


def bundle(sdk, notices, destination):
    if sys.platform != 'win32' or destination.exists() or destination.is_relative_to(sdk):
        raise ValueError('Expected native Windows and a fresh destination outside the SDK')
    receipt = json.loads((sdk / 'windows-install.json').read_bytes())
    if (receipt['format'] != 'runtime-2-windows-install-v1' or receipt['target'] != 'windows-x86_64'
            or receipt['profile'] not in ('core', 'wide') or (sdk / 'host-tools').exists()):
        raise ValueError('Expected a native Windows SDK installation')
    inputs = json.loads((HERE / 'inputs.json').read_bytes())
    sources = installed_tools(notices)
    if sources.keys() != inputs['sha256'].keys():
        raise ValueError('Unexpected Windows host input list')
    for name, path in sources.items():
        if not path.is_file() or digest(path) != inputs['sha256'][name]:
            raise ValueError(f'Missing or changed package input: {name}')
    with tempfile.TemporaryDirectory(dir=destination.parent, prefix='pack-') as scratch:
        root = Path(scratch) / 'sdk'
        root.mkdir()
        for directory in ('compiler', 'runtime_2', 'tools'):
            shutil.copytree(sdk / directory, root / directory)
        shutil.copyfile(sdk / 'windows-install.json', root / 'windows-install.json')
        shutil.copyfile(sdk / 'scpp-selector', root / 'scpp-selector')
        host = root / 'host-tools'
        (host / 'bin').mkdir(parents=True)
        (host / 'notices').mkdir()
        files = {}
        for name, source in sources.items():
            dest = host / ('notices' if name.endswith('.txt') else 'bin') / name
            shutil.copyfile(source, dest)
            pin = digest(dest)
            if pin != inputs['sha256'][name]:
                raise ValueError(f'Changed package input: {name}')
            files[dest.relative_to(root).as_posix()] = pin
        (root / 'targets').mkdir()
        (root / 'targets/.lock').touch()
        for name in ('target_install.php', 'android.php'):
            shutil.copyfile(TARGET_TOOLS / name, host / name)
        for name in ('manage-target.cmd', 'targets.php', 'launcher.php'):
            shutil.copyfile(HERE / name, host / name)
        shutil.copyfile(HERE / 'packaged.cmd', root / 'scpp.cmd')
        shutil.copyfile(HERE / 'packaged.cmd', root / 'scpp-selector.cmd')
        shutil.copyfile(HERE / 'inputs.json', host / 'inputs.json')
        for name in ('scpp.cmd', 'scpp-selector.cmd', 'scpp-selector', 'host-tools/launcher.php', 'host-tools/inputs.json',
                     'host-tools/targets.php', 'host-tools/manage-target.cmd', 'host-tools/target_install.php', 'host-tools/android.php', 'windows-install.json',
                     'compiler/metadata/installed-target.json', 'compiler/generated/fundamentals.json', 'runtime_2/module.json'):
            files[name] = digest(root / name)
        if receipt['profile'] == 'wide':
            companion_files(root, files)
        manifest = {'format': 'scpp-windows-host-tools-v1', 'target': receipt['target'], 'profile': receipt['profile'],
                    'private': True, 'redistribution': 'pending', 'files': files, 'compiler_sha256': compiler_identity(root, digest),
                    'external': {'msvc_x64': ['libcmt.lib', 'oldnames.lib', 'libvcruntime.lib'],
                                 'windows_sdk_x64': ['libucrt.lib', 'kernel32.lib', 'uuid.lib'],
                                 'provider_imports': json.loads((root / 'compiler/metadata/installed-target.json').read_bytes())['import_libraries']}}
        path = host / 'manifest.json'
        path.write_bytes((json.dumps(manifest, indent=4) + '\n').encode())
        (host / 'manifest.sha256').write_bytes((digest(path) + '\n').encode())
        root.rename(destination)


if __name__ == '__main__':
    if len(sys.argv) != 4:
        raise SystemExit('Usage: python bundle.py INSTALLED_SDK NOTICES NEW_DESTINATION')
    bundle(*(Path(arg).resolve() for arg in sys.argv[1:]))
