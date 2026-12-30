"""Package a pinned installed Runtime 2 SDK and replay the relocated R05 workflow."""

import argparse
import gzip
import hashlib
import json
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


def authored_payload(sdk, revision):
    collection_paths = git('ls-tree', '-r', '--name-only', revision, '--', 'runtime_2/collections').splitlines()
    if not collection_paths:
        raise ValueError(f'No authored collections in candidate {revision}')
    installed = sorted(path.relative_to(sdk).as_posix()
                       for path in (sdk / 'runtime_2/collections').rglob('*') if path.is_file())
    if sorted(collection_paths) != installed:
        raise ValueError('The installed collection source inventory differs from the candidate')
    expected = {}
    for name in ['runtime_2/numeric.module.json', *collection_paths]:
        tracked = subprocess.check_output(['git', 'show', revision + ':' + name], cwd=ROOT)
        expected[name] = hashlib.sha256(tracked).hexdigest()
        if digest(sdk / name) != expected[name]:
            raise ValueError(f'The installed authored input differs from the candidate: {name}')
    return expected


def release_notices(sdk, identity):
    """Check notices against the selected native inputs and the pinned repository."""
    if identity['profile'] != 'wide':
        return {}
    packages = identity['stage']['packages']
    notices = {}

    def pinned_notice(alias, filename, expected):
        package = packages.get(alias, {})
        publication = package.get('publication')
        if not isinstance(publication, str) or not PIN.fullmatch(publication):
            raise ValueError(f'Missing selected notice-bearing package: {alias}')
        relative = Path('runtime_2') / alias / publication / filename
        if not (sdk / relative).is_file() or digest(sdk / relative) != expected:
            raise ValueError(f'Missing or mismatched release notice: {relative}')
        notices[str(relative)] = expected
        return sdk / relative

    def repository_digest(path):
        source = subprocess.check_output(['git', 'show', identity['revision'] + ':' + path], cwd=ROOT)
        return hashlib.sha256(source).hexdigest()

    timelib = repository_digest('runtime/src/datetime/timelib/LICENSE.rst')
    for alias in ('datetime-date', 'datetime-strtotime'):
        pinned_notice(alias, 'LICENSE.timelib.rst', timelib)
    regex_notice = pinned_notice('regex', 'LICENSE.unicode.txt', repository_digest('tools/unicode/LICENSE.txt'))
    receipt_path = regex_notice.with_name('pcre2-notice.json')
    if not receipt_path.is_file():
        raise ValueError('Missing PCRE2 release notice receipt')
    receipt = json.loads(receipt_path.read_bytes())
    if not isinstance(receipt, dict):
        raise ValueError('Invalid PCRE2 release notice receipt')
    archive = receipt.get('archive_sha256')
    notice = receipt.get('notice_sha256')
    origin = receipt.get('origin')
    if (receipt.get('format') != 'runtime-2-pcre2-notice-v1' or not isinstance(origin, str) or not origin.strip()
        or not isinstance(archive, str) or not PIN.fullmatch(archive)
        or not isinstance(notice, str) or not PIN.fullmatch(notice)
        or archive not in packages['regex']['archives']):
        raise ValueError('Invalid PCRE2 release notice receipt')
    engine = receipt_path.with_name(archive + '.a')
    symbols = subprocess.check_output(['nm', '-g', '--defined-only', '-P', engine], text=True, timeout=30)
    if not any(line.startswith('pcre2_compile_8 T ') for line in symbols.splitlines()):
        raise ValueError('PCRE2 release notice receipt does not identify the engine archive')
    pinned_notice('regex', 'LICENSE.pcre2.txt', notice)
    notices[str(receipt_path.relative_to(sdk))] = digest(receipt_path)
    return notices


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
    authored = authored_payload(sdk, revision)
    notices = release_notices(sdk, identity) if args.require_notices else None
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
        if authored_payload(extracted, revision) != authored:
            raise ValueError('Extracted authored inputs differ from the staged records')
        if args.require_notices and release_notices(extracted, relocated) != notices:
            raise ValueError('Extracted release notices differ from the staged records')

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
    receipt = dict(archive=package.name, sha256=checksum, bytes=package.stat().st_size,
                   payload_entries=len(entries), workflow_calls=calls, source=identity,
                   extracted=relocated, authored_inputs=authored)
    if notices is not None:
        receipt['release_notices'] = notices
    write_json(work / 'distribution.json', receipt)
    print(f'Repeatable {args.profile} archive and relocated R05 workflow passed: {package} ({checksum})')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--revision', required=True)
    parser.add_argument('--profile', required=True, choices=('core', 'wide'))
    parser.add_argument('--catalog', required=True)
    parser.add_argument('--fundamentals', required=True)
    parser.add_argument('--require-notices', action='store_true',
                        help='verify the exact retained third-party notices before release packaging')
    if not __debug__:
        parser.error('Keep Python assertions enabled for the R05 workflow')
    try:
        qualify(parser.parse_args())
    except (OSError, ValueError, subprocess.SubprocessError) as error:
        parser.exit(1, f'{error}\n')
