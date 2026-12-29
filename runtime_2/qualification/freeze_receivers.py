"""Verify and install the reviewed archives for a fresh Alpha replay."""

import argparse
from pathlib import Path
import shutil
import subprocess
import tarfile
import tempfile

from distribution import authored_payload, release_notices
from support_replay import PIN, ROOT, compiler_inputs, digest, git, stage_info, write_json
from switch_rehearsal import tree, tree_identity


def extract_receiver(work, profile, source, checksum, revision, inputs, object_format):
    private = work / f'{profile}.tar.gz'
    shutil.copyfile(source, private)
    if digest(private) != checksum:
        raise ValueError(f'The {profile} archive differs from the reviewed SHA-256')
    destination = work / 'installed' / f'{profile.title()} SDK'
    destination.mkdir(parents=True)
    with tarfile.open(private, 'r:gz') as archive:
        archive.extractall(destination, filter='data')
    sdk = destination / 'simplecpp'
    if not sdk.is_dir() or sdk.is_symlink() or set(destination.iterdir()) != {sdk}:
        raise ValueError(f'The {profile} archive must contain one simplecpp SDK directory')
    inventory = tree(sdk)
    stage = stage_info(sdk, profile, inputs, object_format)
    if stage['missing_wide_modules'] or any('error' in package for package in stage['packages'].values()):
        raise ValueError(f'The installed {profile} catalog is incomplete or contains invalid packages')
    authored = authored_payload(sdk, revision)
    notices = release_notices(sdk, dict(profile=profile, revision=revision, stage=stage))
    return stage, dict(archive=str(source), sha256=checksum, tree_sha256=tree_identity(inventory),
                       authored_inputs=authored, release_notices=notices)


def install(args):
    root = args.run.resolve(strict=True)
    installation = root / 'installed'
    receipt = root / 'stage-attestation.json'
    if any(path.exists() or path.is_symlink() for path in (installation, receipt)):
        raise ValueError('The run already has an installed SDK or stage attestation')
    checkout = git('rev-parse', 'HEAD')
    if checkout != args.qualifier_revision or git('status', '--porcelain', '--untracked-files=no'):
        raise ValueError('Use the clean, exact qualification checkout')
    revision = git('rev-parse', '--verify', '--end-of-options', args.product + '^{commit}')
    if revision != args.product or subprocess.run(
            ['git', '-C', ROOT, 'merge-base', '--is-ancestor', revision, checkout]).returncode:
        raise ValueError('Supply the full product commit contained in the qualification checkout')
    inputs = compiler_inputs(revision)
    object_format = git('rev-parse', '--show-object-format')
    with tempfile.TemporaryDirectory(prefix='.receivers-', dir=root) as temporary:
        work = Path(temporary)
        stages, archives = {}, {}
        for profile in ('core', 'wide'):
            source = getattr(args, profile).resolve(strict=True)
            checksum = getattr(args, profile + '_sha256')
            stage, archive = extract_receiver(work, profile, source, checksum, revision, inputs, object_format)
            stage['path'] = str(installation / f'{profile.title()} SDK' / 'simplecpp')
            stages[profile], archives[profile] = stage, archive
        prepared_receipt = work / receipt.name
        write_json(prepared_receipt, dict(format='runtime-2-frozen-receivers-v1', product=revision,
                                         oracle_checkout=checkout, stages=stages, archives=archives))
        (work / 'installed').rename(installation)
        try:
            prepared_receipt.rename(receipt)
        except OSError:
            installation.rename(work / 'installed')
            raise
    print(receipt)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('run', type=Path, help='existing fresh qualification run directory')
    parser.add_argument('--product', required=True)
    parser.add_argument('--qualifier-revision', required=True)
    for profile in ('core', 'wide'):
        parser.add_argument('--' + profile, type=Path, required=True)
        parser.add_argument('--' + profile + '-sha256', required=True)
    args = parser.parse_args()
    if any(not PIN.fullmatch(checksum) for checksum in (args.core_sha256, args.wide_sha256)):
        parser.error('Supply both independently reviewed archive SHA-256 values')
    try:
        install(args)
    except (OSError, ValueError, tarfile.TarError, subprocess.SubprocessError) as error:
        parser.exit(1, f'{error}\n')


if __name__ == '__main__':
    main()
