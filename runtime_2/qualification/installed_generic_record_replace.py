"""Check ordinary tagged generic record methods through the installed launcher."""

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
    assert run([executable]) == (TRACE + b'|discard|D1|held|2|D2|'
                                 b'clear|D5|D4|0|3|1|D6|0|D3|')
    for args, stdout in ((['bounds'], b'bounds|' + TRACE),
                         (['get', 'empty'], TRACE + b'|empty|1|D1|')):
        failed = subprocess.run([executable, *args], capture_output=True, timeout=15)
        assert (failed.returncode, failed.stdout, failed.stderr) == (
            1, stdout, b'buffer_index_out_of_range\n'), failed


def snapshot(*paths):
    return [(path.read_bytes(), path.stat().st_mtime_ns) for path in paths]


def damage_projection(detached, pin, name, uses, provider, evidence):
    broken = detached.parent / ('bad-' + name)
    shutil.copytree(detached, broken)
    interface = broken / pin / 'interface.json'
    contract = json.loads(interface.read_bytes())
    record = contract['records']['Box']
    assert (record['version'], record['abi'], record['storage'], record['fields']) == (
        4, 'tagged-i64', 'compact32', {'items': 'T'})
    method = record['methods'][name]
    assert method['uses'] == uses
    assert method['projection']['providers'].pop(provider) == evidence
    changed = json.dumps(contract).encode()
    changed_pin = hashlib.sha256(changed).hexdigest()
    interface.write_bytes(changed)
    interface.parent.rename(broken / changed_pin)
    module = broken / 'module.json'
    module.write_text(json.dumps(json.loads(module.read_bytes()) | {'publication': changed_pin}))
    return broken.name


def verify(sdk, work):
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    provider = work / 'lib'
    app = work / 'app'
    sources = ['main.phs', 'returned.phs']
    for folder, files in ((provider, ['ops.phs']), (app, sources)):
        folder.mkdir()
        for source in files:
            shutil.copyfile(FIXTURE / source, folder / source)
    write_manifest(provider, 'boxes', 'ops.phs', {}, library=True)
    write_manifest(app, 'app', sources, {'boxes': 'lib'})
    modes = [('debug', []), ('release', ['--release'])]
    for _, flags in modes:
        execute(Path(run([launcher, 'build', app, *flags]).decode().strip()))

    detached = work / 'detached'
    pin, archives, _ = publish(launcher, provider, detached)
    assert archives
    provider.rename(work / 'original-provider')
    replacement = {'boxes': 'detached'}
    write_manifest(app, 'app', sources, replacement)

    damaged = {
        'replace': damage_projection(detached, pin, 'replace', {'replace': True}, 'transfer0', [0, 'transfer']),
        'get': damage_projection(detached, pin, 'get', [], 'd0', [0, 'element']),
        'clear': damage_projection(detached, pin, 'clear', [], 'layout0', [0, 'buffer']),
    }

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
        for name, package in damaged.items():
            write_manifest(app, 'app', sources, {'boxes': package})
            rejection = subprocess.run(cmd, capture_output=True, timeout=15)
            diagnostic = f'Unsupported Runtime 2 member projection: Box::{name}'.encode()
            assert rejection.returncode == 1 and diagnostic in rejection.stderr, rejection
            assert snapshot(executable, manifest) == prior
        write_manifest(app, 'app', sources, replacement)
        assert Path(run(cmd).decode().strip()) == executable
        execute(executable)
    print(f'Source and detached record read/replacement/clear, cleanup, rollback, and re-pinned metadata rejection/recovery passed for {pin}.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
