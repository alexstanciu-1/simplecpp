"""Audit a private Windows pack offline using checkout pins and optional vendor archives."""

import argparse
from hashlib import sha256, sha512
from pathlib import Path
import subprocess
import sys
import tempfile
from zipfile import ZipFile

HERE = Path(__file__).resolve().parent
TOOLS = HERE.parents[2] / 'platform/windows/tools'
sys.path.insert(0, str(TOOLS))
from inventory import check, companions, digest, native_files, read


def upstream(directory, inputs, sdk):
    for role, record in inputs['distributions'].items():
        path = directory / ('llvm.exe' if role == 'llvm' else role + '.zip')
        check(path, record['sha256'])
        if role == 'llvm':
            with tempfile.TemporaryDirectory() as output:
                subprocess.run(['7z', 'x', '-o' + output, path, *record['members']],
                               check=True, stdout=subprocess.DEVNULL)
                for member in record['members']:
                    check(Path(output) / member, inputs['sha256'][Path(member).name])
        else:
            with ZipFile(path) as archive:
                for member in record['members']:
                    if sha256(archive.read(member)).hexdigest() != inputs['sha256'][member]:
                        raise ValueError(f'Host member mismatch: {member}')
    if not (sdk / 'windows-inputs').exists():
        return
    for role in ('pcre2', 'curl', 'mariadb', 'fcgi'):
        record = read(sdk / f'windows-inputs/{role}.json')['source']
        path = directory / record['url'].split('/')[-1]
        check(path, record['sha256'])
        for notice in inputs['wide_notices'].values():
            if notice['role'] == role:
                with ZipFile(path) as archive:
                    if sha256(archive.read(notice['member'])).hexdigest() != notice['sha256']:
                        raise ValueError(f'Notice mismatch: {role}')
    engine = read(sdk / 'windows-inputs/webview2.json')
    package = directory / 'webview2.nupkg'
    if not engine['origin'].endswith('sha512=' + sha512(package.read_bytes()).hexdigest()):
        raise ValueError('WebView2 NuGet package mismatch')
    with ZipFile(package) as archive:
        for key in ('archive', 'notice', 'attribution'):
            record = engine[key]
            if not any(sha256(archive.read(name)).hexdigest() == record['sha256']
                       for name in archive.namelist() if name.endswith('/' + record['path']) or name == record['path']):
                raise ValueError(f'WebView2 member mismatch: {key}')


def verify(sdk):
    host = sdk / 'host-tools'
    check(host / 'inputs.json', digest(TOOLS / 'inputs.json'))
    inputs = read(TOOLS / 'inputs.json')
    check(host / 'manifest.json', (host / 'manifest.sha256').read_text().strip())
    manifest = read(host / 'manifest.json')
    install = read(sdk / 'windows-install.json')
    if (manifest['private'] is not True or manifest['redistribution'] != 'pending'
            or install['profile'] != manifest['profile'] or manifest['profile'] not in ('core', 'wide')
            or install['target'] != manifest['target'] or manifest['target'] != 'windows-x86_64'):
        raise ValueError('Unexpected Windows host profile')
    descriptor = read(sdk / 'compiler/metadata/installed-target.json')
    if manifest['external'] != {
            'msvc_x64': ['libcmt.lib', 'oldnames.lib', 'libvcruntime.lib'],
            'windows_sdk_x64': ['libucrt.lib', 'kernel32.lib', 'uuid.lib'],
            'provider_imports': descriptor['import_libraries']}:
        raise ValueError('Mismatched Windows consumer prerequisites')
    pins = inputs['sha256'].copy()
    required = {'runtime_2/platform/windows/utf8.manifest': digest(TOOLS.parent / 'utf8.manifest')}
    if install['profile'] == 'wide':
        check(sdk / 'windows-inputs/wide.json', digest(HERE / 'wide-pins.json'))
        companions(sdk, required, inputs, install)
        pins.update({name: row['sha256'] for name, row in inputs['wide_notices'].items()})
    for name, pin in pins.items():
        folder = 'notices' if name.endswith('.txt') else 'bin'
        required[f'host-tools/{folder}/{name}'] = pin
    if not required.items() <= manifest['files'].items():
        raise ValueError('Unrecorded package input')
    for name, pin in manifest['files'].items():
        path = sdk / name
        if not path.resolve().is_relative_to(sdk):
            raise ValueError('Unexpected host input path')
        check(path, pin)
    if native_files(sdk, inputs, install) != manifest['native']:
        raise ValueError('Native file inventory mismatch')
    print(install['profile'], len(manifest['native']), 'native files,',
          sum(name.endswith('.txt') for name in required), 'notices verified')
    return inputs


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('--upstream', type=Path)
    args = parser.parse_args()
    inputs = verify(args.sdk.resolve())
    if args.upstream:
        upstream(args.upstream.resolve(), inputs, args.sdk)
        print('Matched vendor archives and embedded notice inputs')
