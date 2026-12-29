"""Package a pinned installed Runtime 2 SDK and replay the relocated R05 workflow."""

import argparse
import gzip
from pathlib import Path
import shutil
import subprocess
import tarfile

from support_replay import PIN, ROOT, digest, git, write_json
from switch_rehearsal import ENV, runtime2_identity, tree, tree_identity


PAYLOAD = ('scpp', 'scpp-selector', 'compiler', 'runtime_2', 'tools')
WORKFLOW = ROOT / 'compiler/tests/compiler_capabilities/release/workflow.py'


def archive(payload, destination):
    tar = ['tar', '--sort=name', '--format=gnu', '--mtime=@0', '--owner=0', '--group=0',
           '--numeric-owner', '-C', payload, '-cf', '-', 'simplecpp']
    with destination.open('xb') as output, gzip.GzipFile(filename='', fileobj=output, mode='wb', mtime=0) as compressed:
        with subprocess.Popen(tar, stdout=subprocess.PIPE) as producer:
            shutil.copyfileobj(producer.stdout, compressed)
            if producer.wait():
                raise subprocess.CalledProcessError(producer.returncode, tar)


def qualify(args):
    sdk = args.sdk.resolve(strict=True)
    work = args.work.resolve()
    if not sdk.is_dir() or work.is_relative_to(sdk) or work.is_relative_to(ROOT):
        raise ValueError('Use a fresh work directory outside the checkout and installed SDK')
    revision = git('rev-parse', '--verify', '--end-of-options', args.revision + '^{commit}')
    if revision != args.revision or any(not PIN.fullmatch(pin) for pin in (args.catalog, args.fundamentals)):
        raise ValueError('Supply the full compiler commit and both SHA-256 pins')

    original = tree(sdk)
    identity = runtime2_identity(sdk, revision, args.profile, args.catalog, args.fundamentals)
    work.mkdir(parents=True)
    try:
        payload = work / 'payload' / 'simplecpp'
        payload.mkdir(parents=True)
        for name in PAYLOAD:
            source = sdk / name
            if source.is_dir():
                shutil.copytree(source, payload / name, symlinks=True)
            else:
                shutil.copy2(source, payload / name, follow_symlinks=False)
        entries = tree(payload)
        expected = {name: item for name, item in original.items() if name.split('/', 1)[0] in PAYLOAD}
        if tree_identity(entries) != tree_identity(expected):
            raise ValueError('Payload differs from the selected installed files')

        package = work / 'simplecpp.tar.gz'
        repeat = work / 'repeat.tar.gz'
        archive(payload.parent, package)
        archive(payload.parent, repeat)
        checksum = digest(package)
        if digest(repeat) != checksum:
            raise ValueError('Packing the same SDK twice produced different archives')
        repeat.unlink()
        extracted = work / 'extracted' / 'simplecpp'
        with tarfile.open(package, 'r:gz') as unpack:
            unpack.extractall(extracted.parent, filter='data')
        if tree_identity(tree(extracted)) != tree_identity(entries):
            raise ValueError('Extracted files, permissions, or links differ from the staged payload')
        relocated = runtime2_identity(extracted, revision, args.profile, args.catalog, args.fundamentals)

        workflow = work / 'workflow'
        command = ['python3', '-B', WORKFLOW, workflow, '--runtime2-stage', extracted]
        with (work / 'workflow.log').open('wb') as log:
            result = subprocess.run(command, cwd=ROOT, env=ENV | {'PHP': 'php8.5'}, stdout=log, stderr=subprocess.STDOUT)
        if result.returncode:
            raise ValueError(f'Extracted SDK workflow failed ({result.returncode}): {work / "workflow.log"}')
    finally:
        if tree(sdk) != original:
            raise ValueError(f'Supplied SDK changed during qualification: {sdk}')
    calls = len((workflow / 'timings.jsonl').read_text().splitlines())
    write_json(work / 'distribution.json', dict(archive=package.name, sha256=checksum, bytes=package.stat().st_size,
                                               payload_entries=len(entries), workflow_calls=calls,
                                               source=identity, extracted=relocated))
    print(f'Repeatable {args.profile} archive and relocated R05 workflow passed: {package} ({checksum})')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--revision', required=True)
    parser.add_argument('--profile', required=True, choices=('core', 'wide'))
    parser.add_argument('--catalog', required=True)
    parser.add_argument('--fundamentals', required=True)
    if not __debug__:
        parser.error('Keep Python assertions enabled for the R05 workflow')
    try:
        qualify(parser.parse_args())
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        parser.exit(1, f'{error}\n')
