"""Verify the existing HashKey projection in an ordinary tagged record archive."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

from installed_generic_exports import extract_source, publish, run, write_manifest
from installed_generic_record_pair import PREVIEW
from installed_generic_record_replace import snapshot


LOCAL = Path(__file__).with_suffix('')
SUCCESS = b'0changed1alphaabc8xy6alpha9changedchanged86'


def execute(executable, checked):
    if not checked:
        assert run([executable]) == SUCCESS
        return
    for args in ([], ['missing']):
        failure = subprocess.run([executable, *args], capture_output=True, timeout=15)
        assert (failure.returncode, failure.stdout, failure.stderr) == (
            1, b'finally|1|false|7|', b'buffer_index_out_of_range\n'), failure


def missing_key_provider(detached, pin):
    bad = detached.parent / 'bad-generation'
    shutil.copytree(detached, bad)
    path = bad / pin / 'interface.json'
    contract = json.loads(path.read_bytes())
    record = contract['records']['Dict']
    assert (record['version'], record['abi'], record['storage']) == (4, 'tagged-i64', 'compact32')
    assert list(record['binders'].items()) == [('V', 'Element'), ('K', 'HashKey')]
    assert list(record['fields'].items()) == [('keys', 'K'), ('values', 'V')]
    providers = record['methods']['find']['projection']['providers']
    assert providers.pop('eq1') == [1, 'equality']
    changed = json.dumps(contract).encode()
    changed_pin = hashlib.sha256(changed).hexdigest()
    path.write_bytes(changed)
    path.parent.rename(bad / changed_pin)
    module = bad / 'module.json'
    module.write_text(json.dumps(json.loads(module.read_bytes()) | {'publication': changed_pin}))
    return bad.name


def verify(sdk, work):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    provider = work / 'lib'
    provider.mkdir()
    shutil.copyfile(PREVIEW / 'records.inc', provider / 'ops.phs')
    write_manifest(provider, 'boxes', 'ops.phs', {}, library=True)
    entry = extract_source((PREVIEW / 'records.sh').read_text(), 'app/main.phs')
    # The source matrix's two checked failures have their own trace below.
    success = '\n'.join(line for line in entry.splitlines() if not line.startswith(
        ('try {echo $m["missing"];', 'try {$m->fail_after_key('))) + '\n'
    apps = [(work / 'app', success, False),
            (work / 'checked', (LOCAL / 'checked.phs').read_text(), True)]
    modes = [('debug', []), ('release', ['--release'])]
    for app, source, checked in apps:
        app.mkdir()
        (app / 'main.phs').write_text(source)
        write_manifest(app, app.name, 'main.phs', {'boxes': 'lib'})
        for _, flags in modes:
            execute(Path(run([launcher, 'build', app, *flags]).decode().strip()), checked)

    detached = work / 'detached'
    pin, archives, _ = publish(launcher, provider, detached)
    assert archives
    provider.rename(work / 'original-provider')
    bad = missing_key_provider(detached, pin)

    for app, _, checked in apps:
        for mode, flags in modes:
            cmd = [launcher, 'build', app, *flags]
            write_manifest(app, app.name, 'main.phs', {'boxes': 'detached'})
            executable = Path(run(cmd).decode().strip())
            execute(executable, checked)
            manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
            receipt = json.loads(manifest.read_bytes())
            assert archives <= set(map(Path, receipt['link_inputs'])), receipt
            assert not any(name.startswith('boxes/') for name in receipt['sources']), receipt
            assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
            assert not any(receipt['adapters'].values()), receipt
            assert 'libc++' not in run(['readelf', '-d', executable]).decode()

            prior = snapshot(executable, manifest)
            write_manifest(app, app.name, 'main.phs', {'boxes': bad})
            rejected = subprocess.run(cmd, capture_output=True, timeout=15)
            assert rejected.returncode == 1 and b'Unsupported Runtime 2 member projection: Dict::find' in rejected.stderr, rejected
            assert snapshot(executable, manifest) == prior
            write_manifest(app, app.name, 'main.phs', {'boxes': 'detached'})
            assert Path(run(cmd).decode().strip()) == executable
            execute(executable, checked)
    print(f'Source and detached keyed success, installed checked rollback, and metadata recovery passed for {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
