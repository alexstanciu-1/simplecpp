"""Check an ordinary tagged IndexReplaceable record through the installed launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess

from installed_generic_exports import publish, run, write_manifest


FIXTURE = Path(__file__).with_suffix('')
TRACE = (b'1|replacement heap text longer than the inline limit'
         b'|original heap text longer than the inline limit')


def execute(executable):
    assert run([executable]) == TRACE
    failed = subprocess.run([executable, 'bounds'], capture_output=True, timeout=15)
    assert (failed.returncode, failed.stdout, failed.stderr) == (
        1, b'bounds|' + TRACE, b'buffer_index_out_of_range\n'), failed


def snapshot(*paths):
    return [(path.read_bytes(), path.stat().st_mtime_ns) for path in paths]


def verify(sdk, work):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    provider = work / 'lib'
    app = work / 'app'
    for folder, source in ((provider, 'ops.phs'), (app, 'main.phs')):
        folder.mkdir()
        shutil.copyfile(FIXTURE / source, folder / source)
    write_manifest(provider, 'boxes', 'ops.phs', {}, library=True)
    write_manifest(app, 'app', 'main.phs', {'boxes': 'lib'})
    modes = [('debug', []), ('release', ['--release'])]
    for _, flags in modes:
        execute(Path(run([launcher, 'build', app, *flags]).decode().strip()))

    detached = work / 'detached'
    pin, archives, _ = publish(launcher, provider, detached)
    assert archives
    provider.rename(work / 'original-provider')
    replacement = {'boxes': 'detached'}
    write_manifest(app, 'app', 'main.phs', replacement)

    broken = work / 'bad-generation'
    shutil.copytree(detached, broken)
    interface = broken / pin / 'interface.json'
    contract = json.loads(interface.read_bytes())
    record = contract['records']['Box']
    assert (record['version'], record['abi'], record['storage'], record['fields']) == (
        4, 'tagged-i64', 'compact32', {'items': 'T'})
    method = record['methods']['replace']
    assert method['uses'] == {'replace': True}
    assert method['projection']['providers'].pop('transfer0') == [0, 'transfer']
    changed = json.dumps(contract).encode()
    changed_pin = hashlib.sha256(changed).hexdigest()
    interface.write_bytes(changed)
    interface.parent.rename(broken / changed_pin)
    module = broken / 'module.json'
    module.write_text(json.dumps(json.loads(module.read_bytes()) | {'publication': changed_pin}))

    for mode, flags in modes:
        cmd = [launcher, 'build', app, *flags]
        executable = Path(run(cmd).decode().strip())
        execute(executable)
        generated = app / '.scpp' / mode / 'compiler/generated'
        manifest = generated / 'llvm-manifest.json'
        receipt = json.loads(manifest.read_bytes())
        assert archives <= set(map(Path, receipt['link_inputs'])), receipt
        assert not any(name.startswith('boxes/') for name in receipt['sources']), receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        assert 'libc++' not in run(['readelf', '-d', executable]).decode()

        prior = snapshot(executable, manifest)
        write_manifest(app, 'app', 'main.phs', {'boxes': 'bad-generation'})
        rejection = subprocess.run(cmd, capture_output=True, timeout=15)
        assert rejection.returncode == 1 and b'Unsupported Runtime 2 member projection: Box::replace' in rejection.stderr, rejection
        assert snapshot(executable, manifest) == prior
        write_manifest(app, 'app', 'main.phs', replacement)
        assert Path(run(cmd).decode().strip()) == executable
        execute(executable)
    print(f'Source and detached record replacement, bounds rollback, and re-pinned metadata rejection/recovery passed for {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
