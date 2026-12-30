"""Build a private, offline Windows host pack from a fresh native SDK installation."""

import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from inventory import ROLES, check, companions, digest, native_files


HERE = Path(__file__).resolve().parent
TARGET_TOOLS = HERE.parents[1] / 'tools'
sys.path.insert(0, str(TARGET_TOOLS))
from sdk_identity import compiler_identity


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
    pins = inputs['sha256'].copy()
    if receipt['profile'] == 'wide':
        for name, notice in inputs['wide_notices'].items():
            pins[name] = notice['sha256']
            sources[name] = notices / name
    for name, path in sources.items():
        if not path.is_file() or digest(path) != pins[name]:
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
        application_manifest = 'runtime_2/platform/windows/utf8.manifest'
        manifest_pin = digest(HERE.parent / 'utf8.manifest')
        check(root / application_manifest, manifest_pin)
        files = {application_manifest: manifest_pin}
        for name, source in sources.items():
            dest = host / ('notices' if name.endswith('.txt') else 'bin') / name
            shutil.copyfile(source, dest)
            pin = digest(dest)
            if pin != pins[name]:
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
            records = root / 'windows-inputs'
            records.mkdir()
            for role in ('wide', *ROLES.values()):
                shutil.copyfile(sdk / 'windows-inputs' / (role + '.json'), records / (role + '.json'))
            companions(root, files, inputs, receipt)
        manifest = {'format': 'scpp-windows-host-tools-v1', 'target': receipt['target'], 'profile': receipt['profile'],
                    'native': native_files(root, inputs, receipt),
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
