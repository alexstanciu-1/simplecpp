"""Compare the ordinary launcher in stock and installer-selected worker SDKs."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil

from check import FIXTURE, run


SOURCE = FIXTURE.parents[2] / 'compiler/tests/compiler_capabilities/release/workers.phs'
MODES = (('debug', []), ('release', ['--release']))
WORKER_CASES = (
    (0, b'48|95|59|3', b''),
    (1, b'48|', b'Overlapping read and write segments\n'),
    (1, b'49|', b'Segment index\n'),
)


def consumer(work, name, source):
    app = work / name
    app.mkdir()
    (app / 'main.phs').write_bytes(source)
    (app / 'module.json').write_text('{"name":"consumer","entry":"main.phs","sources":["main.phs"]}')
    return app


def inventory(app, mode):
    path = app / '.scpp' / mode / 'compiler/generated/llvm-manifest.json'
    manifest = json.loads(path.read_bytes())
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    assert all(not parts for parts in manifest['adapters'].values()), manifest
    return path, manifest


def stock_proof(sdk, work):
    frozen = consumer(work, 'frozen-off', SOURCE.read_bytes())
    plain = consumer(work, 'plain-off', b'echo 42;')
    for mode, flags in MODES:
        refused = run([sdk / 'scpp', 'build', frozen, *flags], check=False)
        assert refused.returncode == 1 and not refused.stdout
        assert b'This runtime requires one job with one read-only vector segment' in refused.stderr
        assert not (frozen / 'build' / mode).exists()
        assert run([sdk / 'scpp', 'run', plain, *flags]).stdout == b'42'
        _, manifest = inventory(plain, mode)
        assert 'private_worker_pin' not in manifest
        assert all('/worker-probe/' not in target for target in manifest['link_inputs'])


def selected_proof(sdk, work):
    frozen = consumer(work, 'frozen', SOURCE.read_bytes())
    plain = consumer(work, 'plain', b'echo 42;')
    client = consumer(work, 'library-client', b'echo answer();')
    (client / 'module.json').write_text(json.dumps({
        'name': 'client', 'entry': 'main.phs', 'sources': ['main.phs'],
        'dependencies': {'provider': {'path': '../source provider'}},
    }))
    provider = work / 'source provider'
    provider.mkdir()
    (provider / 'module.json').write_text(json.dumps({
        'name': 'provider', 'kind': 'library', 'sources': ['ops.phs'],
        'dependencies': {'runtime': {'modules': ['numeric']}},
    }))
    (provider / 'ops.phs').write_text('export function answer():int {$value int16=42; return $value;}')
    package = sdk / 'runtime_2/worker-probe'
    pin = json.loads((package / 'module.json').read_bytes())['publication']
    interface_path = package / pin / 'interface.json'
    interface = interface_path.read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    [archive_hash] = json.loads(interface)['archives']
    archive = interface_path.with_name(archive_hash + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive_hash

    for mode, flags in MODES:
        args = [sdk / 'scpp', 'build', frozen, *flags]
        executable = Path(run(args).stdout.decode().strip())
        path, manifest = inventory(frozen, mode)
        assert manifest['private_worker_pin'] == pin
        assert manifest['link_inputs'].count(str(archive)) == 1
        for wait in ('active', 'sleep'):
            for argc, expected in enumerate(WORKER_CASES):
                result = run([executable, *(['mode'] * argc)], check=False, env={'SCPP_MT_WAIT': wait})
                assert (result.returncode, result.stdout, result.stderr) == expected, result
        ordinary = [sdk / 'scpp', 'run', plain, *flags]
        assert run(ordinary).stdout == b'42'
        _, manifest = inventory(plain, mode)
        assert 'private_worker_pin' not in manifest and str(archive) not in manifest['link_inputs']
        assert b'pthread_create' not in run(['objdump', '-T', plain / 'build' / mode / 'plain']).stdout
        assert b'pthread_create' in run(['objdump', '-T', executable]).stdout

        original = [(p.read_bytes(), p.stat().st_mtime_ns) for p in (path, executable)]
        saved = archive.rename(archive.with_suffix('.saved'))
        try:
            for damage in ('missing', 'corrupt'):
                if damage == 'corrupt':
                    archive.write_bytes(saved.read_bytes() + b'corrupt')
                cold = consumer(work, f'cold-{mode}-{damage}', SOURCE.read_bytes())
                for app in (frozen, cold):
                    denied = run([sdk / 'scpp', 'build', app, *flags], check=False)
                    assert denied.returncode == 1 and not denied.stdout, denied
                    assert b'Missing or stale archive for runtime-worker-probe' in denied.stderr, denied
                assert not (cold / 'build' / mode).exists()
                assert run(ordinary).stdout == b'42'
                assert run([sdk / 'scpp', 'run', client, *flags]).stdout == b'42'
                _, client_inventory = inventory(client, mode)
                assert 'private_worker_pin' not in client_inventory and str(archive) not in client_inventory['link_inputs']
                assert [(p.read_bytes(), p.stat().st_mtime_ns) for p in (path, executable)] == original
        finally:
            saved.rename(archive)
        assert run([sdk / 'scpp', 'run', frozen, *flags]).stdout == WORKER_CASES[0][1]
        assert executable.read_bytes() == original[1][0]
    print(f'Debug and Release passed active/sleep, demand, damage and recovery with {pin}.')


def qualify(stock, selected, work, manual=False):
    work.mkdir(parents=True)
    off = Path(shutil.copytree(stock, work / 'stock SDK', symlinks=True))
    on = Path(shutil.copytree(selected, work / 'selected SDK', symlinks=True))
    stock_proof(off, work)
    if manual:
        run(['php8.5', on / 'publish_worker_probe.php', '--activate'])
    (on / 'workers').rename(work / 'detached workers')
    assert ((on / 'worker-probe-build').exists()) == manual
    if manual:
        shutil.rmtree(on / 'worker-probe-build')
    selected_proof(on, work)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stock', type=Path)
    parser.add_argument('selected', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--manual', action='store_true', help='Activate the supplied stock SDK copy through the publisher')
    args = parser.parse_args()
    qualify(args.stock.resolve(), args.selected.resolve(), args.work.resolve(), args.manual)
