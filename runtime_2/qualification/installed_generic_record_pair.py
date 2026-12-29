"""Replay the ordinary tagged two-field Element record on the installed SDK."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

from installed_generic_exports import extract_source, publish, run, write_manifest
from installed_generic_record_replace import snapshot


PREVIEW = Path(__file__).resolve().parents[2] / 'compiler/tests/compiler_capabilities/libraries'
LOCAL = Path(__file__).with_suffix('')
TRACE = (b'0changed1alpha|key|value|later value operand failed|1'
         b'|selected\0heap-backed key|selected\0heap-backed value')


def verify(sdk, work):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    provider = work / 'lib'
    app = work / 'app'
    provider.mkdir()
    app.mkdir()
    library = (PREVIEW / 'records.inc').read_bytes().split(b'export data struct Dict', 1)[0]
    entry = extract_source((PREVIEW / 'records.sh').read_text(), 'app/main.phs').split('$m Dict<int,string>;', 1)[0]
    (provider / 'ops.phs').write_bytes(library)
    (app / 'main.phs').write_text(entry + (LOCAL / 'cases.phs').read_text())
    write_manifest(provider, 'boxes', 'ops.phs', {}, library=True)
    write_manifest(app, 'app', 'main.phs', {'boxes': 'lib'})
    modes = [('debug', []), ('release', ['--release'])]
    for _, flags in modes:
        executable = Path(run([launcher, 'build', app, *flags]).decode().strip())
        assert run([executable]) == TRACE

    detached = work / 'detached'
    pin, archives, _ = publish(launcher, provider, detached)
    assert archives
    provider.rename(work / 'original-provider')

    bad = work / 'bad-generation'
    shutil.copytree(detached, bad)
    path = bad / pin / 'interface.json'
    contract = json.loads(path.read_bytes())
    pair = contract['records']['PairStore']
    assert (pair['version'], pair['abi'], pair['storage']) == (4, 'tagged-i64', 'compact32')
    assert list(pair['binders'].items()) == [('V', 'Element'), ('K', 'Element')]
    assert list(pair['fields'].items()) == [('keys', 'K'), ('values', 'V')]
    projection = pair['methods']['store']['projection']
    assert list(projection['vectors'].items()) == [('keys', 1), ('values', 0)]
    providers = projection['providers']
    assert providers.pop('transfer0') == [0, 'transfer']
    providers['transfer1'] = [1, 'transfer']
    changed = json.dumps(contract).encode()
    changed_pin = hashlib.sha256(changed).hexdigest()
    path.write_bytes(changed)
    path.parent.rename(bad / changed_pin)
    module = bad / 'module.json'
    module.write_text(json.dumps(json.loads(module.read_bytes()) | {'publication': changed_pin}))

    for mode, flags in modes:
        cmd = [launcher, 'build', app, *flags]
        write_manifest(app, 'app', 'main.phs', {'boxes': 'detached'})
        executable = Path(run(cmd).decode().strip())
        assert run([executable]) == TRACE
        manifest = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
        receipt = json.loads(manifest.read_bytes())
        assert archives <= set(map(Path, receipt['link_inputs'])), receipt
        assert not any(name.startswith('boxes/') for name in receipt['sources']), receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        assert 'libc++' not in run(['readelf', '-d', executable]).decode()

        prior = snapshot(executable, manifest)
        write_manifest(app, 'app', 'main.phs', {'boxes': 'bad-generation'})
        rejection = subprocess.run(cmd, capture_output=True, timeout=15)
        assert rejection.returncode == 1 and b'Unsupported Runtime 2 member projection: PairStore::store' in rejection.stderr, rejection
        assert snapshot(executable, manifest) == prior
        write_manifest(app, 'app', 'main.phs', {'boxes': 'detached'})
        assert Path(run(cmd).decode().strip()) == executable
        assert run([executable]) == TRACE
    print(f'Source and detached PairStore, checked operand failure, and re-pinned metadata recovery passed for {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
