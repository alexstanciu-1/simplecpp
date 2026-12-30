"""Prepare a private local Windows Sandbox input from a fresh host pack and explicit libraries."""

from hashlib import file_digest
import argparse
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
from xml.etree import ElementTree as xml


def digest(path):
    with path.open('rb') as stream:
        return file_digest(stream, 'sha256').hexdigest()


def command(guest, without_browser):
    # Both replays use the same local script and leave machine policy unchanged.
    script = "& ([scriptblock]::Create([IO.File]::ReadAllText((Join-Path $pwd 'clean_consumer.ps1')))) -Kit $pwd"
    if guest:
        script = r"Set-Location C:\Trial; " + script + " -RequireCleanGuest"
    if without_browser:
        script += " -WithoutBrowser"
    return script


def replay(destination, without_browser):
    inputs = destination / 'inputs'
    env = {name: os.environ[name] for name in (
        'SystemRoot', 'WINDIR', 'COMSPEC', 'PATHEXT', 'TEMP', 'TMP', 'USERPROFILE', 'LOCALAPPDATA',
        'APPDATA', 'ProgramData', 'ProgramFiles', 'ProgramFiles(x86)', 'PROCESSOR_ARCHITECTURE', 'SystemDrive')}
    env['PATH'] = str(Path(env['SystemRoot']) / 'System32')
    shell = Path(env['PATH']) / 'WindowsPowerShell/v1.0/powershell.exe'
    lock = inputs / 'SDK/targets/.lock'
    lock.chmod(0o444)
    try:
        subprocess.run([shell, '-NoLogo', '-NoProfile', '-NonInteractive', '-Command', command(False, without_browser)],
                       env=env, cwd=inputs, check=True, timeout=300)
    finally:
        lock.chmod(0o666)


def prepare(sdk, vc, ucrt, um, destination, without_browser):
    if destination.exists() or destination.is_relative_to(sdk):
        raise ValueError('Expected a new private trial directory outside the pack')
    receipt = sdk / 'host-tools/manifest.json'
    manifest = json.loads(receipt.read_bytes())
    if (manifest['format'] != 'scpp-windows-host-tools-v1' or manifest['target'] != 'windows-x86_64'
            or manifest['profile'] not in ('core', 'wide') or not manifest['private']
            or {p.name for p in (sdk / 'targets').iterdir()} != {'.lock'}):
        raise ValueError('Expected a fresh private Windows x64 pack')
    external = manifest['external']
    libraries = {name: vc for name in external['msvc_x64']}
    libraries.update({name: ucrt if name == 'libucrt.lib' else um for name in external['windows_sdk_x64']})
    if manifest['profile'] == 'wide':
        for names in external['provider_imports'].values():
            libraries.update({name: um for name in names})
    with tempfile.TemporaryDirectory(dir=destination.parent) as temp:
        stage = Path(temp) / 'trial'
        inputs = stage / 'inputs'
        libs = inputs / 'libs'
        libs.mkdir(parents=True)
        pins = {}
        for name, directory in sorted(libraries.items()):
            if not re.fullmatch('[a-zA-Z0-9_]+[.]lib', name):
                raise ValueError('Unexpected library name')
            pins[name] = digest(directory / name)
            shutil.copyfile(directory / name, libs / name)
            if digest(libs / name) != pins[name]:
                raise ValueError(f'Changed library {name}')
        shutil.copytree(sdk, inputs / 'SDK')
        shutil.copyfile(Path(__file__).with_name('clean_consumer.ps1'), inputs / 'clean_consumer.ps1')
        record = dict(format='scpp-private-consumer-v1', profile=manifest['profile'],
                      manifest=digest(receipt), libraries=pins)
        (inputs / 'trial.json').write_text(json.dumps(record, indent=2) + '\n')
        config = xml.Element('Configuration')
        for option in ('Networking', 'ClipboardRedirection', 'AudioInput', 'VideoInput', 'PrinterRedirection'):
            xml.SubElement(config, option).text = 'Disable'
        folder = xml.SubElement(xml.SubElement(config, 'MappedFolders'), 'MappedFolder')
        xml.SubElement(folder, 'HostFolder').text = str(destination / 'inputs')
        xml.SubElement(folder, 'SandboxFolder').text = r'C:\Trial'
        xml.SubElement(folder, 'ReadOnly').text = 'true'
        logon = xml.SubElement(xml.SubElement(config, 'LogonCommand'), 'Command')
        logon.text = 'powershell.exe -NoLogo -NoProfile -NoExit -Command "' + command(True, without_browser) + '"'
        xml.ElementTree(config).write(stage / 'trial.wsb', encoding='utf-8')
        stage.rename(destination)


if __name__ == '__main__':
    if sys.platform != 'win32':
        raise SystemExit('Expected native Windows')
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('vc', type=Path)
    parser.add_argument('ucrt', type=Path)
    parser.add_argument('um', type=Path)
    parser.add_argument('destination', type=Path)
    parser.add_argument('--without-browser', action='store_true', help='Expect no WebView2 runtime')
    parser.add_argument('--replay', action='store_true', help='Also replay locally with an isolated process environment')
    args = parser.parse_args()
    prepare(args.sdk.resolve(), args.vc.resolve(), args.ucrt.resolve(), args.um.resolve(), args.destination.resolve(),
            args.without_browser)
    if args.replay:
        replay(args.destination.resolve(), args.without_browser)
