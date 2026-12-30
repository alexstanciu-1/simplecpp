"""Pack and validate separate, host-pinned iPhone embedded qualification payloads."""
import argparse
import gzip
import hashlib
import io
import json
from pathlib import Path
import re
import subprocess
import tarfile
import tempfile

from macho import verify_archive
from verify import ARCHIVE, require

TARGETS = {'ios-arm64-device': 'iphoneos', 'ios-arm64-simulator': 'iphonesimulator'}
INPUTS = ('manifest.json', 'embedded_smoke.h', ARCHIVE)
FORMAT = 'scpp-iphone-embedded-smoke-v1'


def sha(data):
    return hashlib.sha256(data).hexdigest()


def encode(record):
    return (json.dumps(record, sort_keys=True, indent=2) + '\n').encode()


def host_identity(host):
    data = (host / 'host-tools/manifest.json').read_bytes()
    manifest = json.loads(data)
    require(manifest.get('format') == 'scpp-macos-host-tools-v1', 'Expected the companion macOS SDK')
    identity = manifest.get('identity', {})
    for name in ('compiler/metadata/installed-target.json', 'compiler/metadata/macos-arm64.json',
                 'compiler/generated/fundamentals.json', 'compiler/host/developer.php', 'compiler/metadata/sdk_target.php'):
        path = host / name
        require(path.resolve(strict=True) == path and sha(path.read_bytes()) == identity.get(name),
                f'Changed host SDK input {name}')
    installed = json.loads((host / 'compiler/metadata/installed-target.json').read_bytes())
    require(installed.get('id') == 'macos-arm64', 'Incompatible host')
    return sha(data)


def receipt(host_sha, revision, target, files):
    require(re.fullmatch('[0-9a-f]{40}', revision), 'Expected a full source revision')
    simulator = target == 'ios-arm64-simulator'
    triple = 'arm64-apple-ios18.0.0' + ('-simulator' if simulator else '')
    manifest = json.loads(files['manifest.json'])
    require(manifest.get('target') == target and manifest.get('triple') == triple
            and manifest.get('object_format') == 'macho', 'Incompatible embedded target')
    require(re.fullmatch(r'runtime_2-[0-9a-f]{64}', manifest.get('abi', '')), 'Expected a Runtime 2 ABI')
    require(manifest.get('archive') == ARCHIVE and manifest.get('sha256') == sha(files[ARCHIVE]),
            'Changed embedded archive')
    require(b'scpp_embedded_smoke_v1(' in files['embedded_smoke.h'], 'Missing embedded entry')
    count = verify_archive(files[ARCHIVE], simulator=simulator)
    return dict(format=FORMAT, revision=1, source_revision=revision, host='macos-arm64',
                host_sdk_sha256=host_sha, target=target, sdk=TARGETS[target], minimum='18.0', triple=triple,
                abi=manifest['abi'], object_format='macho', objects=count, entry='scpp_embedded_smoke_v1',
                files={name: sha(files[name]) for name in INPUTS})


def produce(host, source, bundles, output):
    host_sha = host_identity(host)
    revision = subprocess.check_output(['git', '-C', source, 'rev-parse', 'HEAD'], text=True).strip()
    header = (source / 'runtime_2/qualification/mobile/embedded_smoke.h').read_bytes()
    output.mkdir()
    for target in TARGETS:
        directory = bundles / target
        require(all((directory / name).is_file() and not (directory / name).is_symlink() for name in INPUTS),
                'Expected regular embedded input files')
        files = {name: (directory / name).read_bytes() for name in INPUTS}
        require(files['embedded_smoke.h'] == header, 'Embedded header differs from the selected revision')
        files['target.json'] = encode(receipt(host_sha, revision, target, files))
        package = output / (target + '.tar.gz')
        with package.open('xb') as raw, gzip.GzipFile(filename='', mode='wb', fileobj=raw, mtime=0) as compressed:
            with tarfile.open(fileobj=compressed, mode='w', format=tarfile.USTAR_FORMAT) as archive:
                for name, data in sorted(files.items()):
                    entry = tarfile.TarInfo(target + '/' + name)
                    entry.size = len(data)
                    archive.addfile(entry, io.BytesIO(data))
        (output / (target + '.json')).write_bytes(files['target.json'])
        (output / (target + '.sha256')).write_text(
            f"{sha(package.read_bytes())}  {package.name}\n{sha(files['target.json'])}  {target}.json\n")


def restore(host, target, package, expected_sha, output):
    require(not output.exists() and not output.is_symlink(), 'Expected a fresh destination')
    payload = package.read_bytes()
    require(sha(payload) == expected_sha, 'Target package digest mismatch')
    files = {}
    with tarfile.open(fileobj=io.BytesIO(payload), mode='r:gz') as archive:
        for entry in archive:
            name = entry.name.removeprefix(target + '/')
            require(entry.name == target + '/' + name and name in (*INPUTS, 'target.json') and name not in files
                    and entry.isfile() and 0 < entry.size <= 64 * 1024 * 1024, 'Unexpected target package member')
            files[name] = archive.extractfile(entry).read()
    require(set(files) == {*INPUTS, 'target.json'}, 'Incomplete target package')
    record = json.loads(files['target.json'])
    checked = receipt(host_identity(host), record.get('source_revision', ''), target, files)
    require(files['target.json'] == encode(checked), 'Incompatible target receipt or host SDK')
    with tempfile.TemporaryDirectory(dir=output.parent) as temp:
        prepared = Path(temp) / target
        prepared.mkdir()
        for name, data in files.items():
            (prepared / name).write_bytes(data)
        prepared.rename(output)
    print(target, checked['triple'], checked['objects'], 'objects verified')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    commands = parser.add_subparsers(dest='command', required=True)
    pack = commands.add_parser('produce')
    for name in ('host', 'source', 'bundles', 'output'):
        pack.add_argument(name, type=Path)
    install = commands.add_parser('restore')
    install.add_argument('host', type=Path)
    install.add_argument('target', choices=TARGETS)
    install.add_argument('package', type=Path)
    install.add_argument('sha256')
    install.add_argument('output', type=Path)
    args = parser.parse_args()
    if args.command == 'produce':
        produce(args.host.resolve(strict=True), args.source, args.bundles, args.output)
    else:
        restore(args.host.resolve(strict=True), args.target, args.package, args.sha256, args.output)
