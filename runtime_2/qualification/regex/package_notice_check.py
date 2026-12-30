"""Check explicit PCRE2 packaging inputs and opt-in release notice validation."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys


HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from distribution import release_notices
from support_replay import digest
from switch_rehearsal import runtime2_identity


def run(*args, expected_error=None, environment=None):
    seen = subprocess.run(args, capture_output=True, timeout=60, env=environment)
    if expected_error is not None:
        assert (seen.returncode, seen.stdout) == (1, b'') and expected_error in seen.stderr, seen
    else:
        assert (seen.returncode, seen.stderr) == (0, b''), seen
    return seen.stdout


def rejects_notice(sdk, identity, expected):
    try:
        release_notices(sdk, identity)
    except ValueError as error:
        assert expected in str(error), error
    else:
        raise AssertionError('The release notice validation accepted damaged input')


def qualify(args):
    work = args.work.resolve()
    work.mkdir()
    sdk = Path(shutil.copytree(args.sdk.resolve(), work / 'publisher-sdk'))
    identity = runtime2_identity(sdk, args.revision, 'wide', args.catalog, args.fundamentals)
    publisher = ['php8.5', sdk / 'publish_regex.php']
    provider = sdk / 'runtime_2/regex'
    provider_manifest = provider / 'module.json'
    selection = provider_manifest.read_bytes()
    generation = json.loads(selection)['publication']
    package = provider / generation
    interface = json.loads((package / 'interface.json').read_bytes())
    original = {file: digest(file) for file in package.iterdir() if file.is_file()}
    source = args.input.resolve()
    supplied = json.loads(source.read_text())
    inputs = work / 'inputs'
    inputs.mkdir()
    pinned = {'origin': supplied['origin']}
    for role in ('archive', 'notice'):
        filename = role + '.input'
        shutil.copyfile(source.parent / supplied[role]['path'], inputs / filename)
        pinned[role] = dict(path=filename, sha256=supplied[role]['sha256'])
    for name, changes, error in (
        ('bad-engine', {'archive': pinned['archive'] | {'sha256': '0' * 64}},
         b'PCRE2 archive does not match the input receipt'),
        ('bad-notice', {'notice': pinned['notice'] | {'sha256': '0' * 64}},
         b'PCRE2 notice does not match the input receipt'),
        ('incomplete', {'notice': None}, b'Expected pinned PCRE2 notice path and SHA-256'),
    ):
        input_path = inputs / (name + '.json')
        input_path.write_text(json.dumps(pinned | changes))
        run(*publisher, f'--pcre2-input={input_path}', expected_error=error)
        assert provider_manifest.read_bytes() == selection
        assert {file: digest(file) for file in package.iterdir() if file.is_file()} == original

    receipt = package / 'pcre2-notice.json'
    notice = package / 'LICENSE.pcre2.txt'
    notice.unlink()
    receipt.unlink()
    tools = work / 'tools'
    tools.mkdir()
    dpkg = tools / 'dpkg-query'
    dpkg.write_text('#!/bin/sh\nexit 1\n')
    dpkg.chmod(0o755)
    environment = dict(os.environ, PATH=str(tools) + os.pathsep + os.environ['PATH'])
    assert run(*publisher, environment=environment).decode().strip() == generation
    assert not receipt.exists() and not notice.exists()
    rejects_notice(sdk, identity, 'Missing PCRE2 release notice receipt')

    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps({'entry':'main.phs', 'sources':['main.phs'],
        'dependencies':{'runtime':{'modules':['regex']}}}))
    (app / 'main.phs').write_text('echo preg_match("/a/","a");\n')
    for flags in ([], ['--release']):
        assert run(sdk / 'scpp', 'run', app, *flags) == b'1'

    approved = inputs / 'approved.json'
    approved.write_text(json.dumps(pinned))
    assert run(*publisher, f'--pcre2-input={approved}').decode().strip() == generation
    observed = release_notices(sdk, identity)
    assert observed[str(notice.relative_to(sdk))] == pinned['notice']['sha256']
    original_notice = notice.read_bytes()
    notice.write_bytes(original_notice + b'altered\n')
    rejects_notice(sdk, identity, 'Missing or mismatched release notice')
    notice.write_bytes(original_notice)

    original_receipt = receipt.read_bytes()
    forged = json.loads(original_receipt)
    [authored] = set(interface['archives']) - {forged['archive_sha256']}
    forged['archive_sha256'] = authored
    receipt.write_text(json.dumps(forged))
    rejects_notice(sdk, identity, 'does not identify the engine archive')
    receipt.write_bytes(original_receipt)
    assert release_notices(sdk, identity) == observed
    print('Explicit PCRE2 inputs, ordinary discovery and release notice validation passed.')


if __name__ == '__main__':
    assert __debug__
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--input', type=Path, required=True)
    parser.add_argument('--revision', required=True)
    parser.add_argument('--catalog', required=True)
    parser.add_argument('--fundamentals', required=True)
    qualify(parser.parse_args())
