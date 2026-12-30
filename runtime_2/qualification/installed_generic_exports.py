"""Replay the published generic provider and relay through the installed launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess


def run(command, code=0):
    result = subprocess.run(command, capture_output=True, timeout=30)
    assert (result.returncode, result.stderr) == (code, b''), (command, result)
    return result.stdout


def write_manifest(project, name, source, dependencies, *, library=False):
    sources = [source] if isinstance(source, str) else source
    data = {'name': name, 'sources': sources,
            'dependencies': {key: {'path': '../' + value} for key, value in dependencies.items()}}
    data.update({'kind': 'library'} if library else {'general_api': True})
    (project / 'module.json').write_text(json.dumps(data))


def extract_source(script, path):
    _, body = script.split(f"cat >{path} <<'PHS'\n", 1)
    source, _ = body.split('\nPHS\n', 1)
    return source + '\n'


def publish(launcher, project, detached):
    package = Path(run([launcher, 'build', project]).decode().strip())
    shutil.copytree(package, detached)
    assert not list(detached.rglob('*.phs')), detached
    pin = json.loads((detached / 'module.json').read_text())['publication']
    interface = (detached / pin / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    contract = json.loads(interface)
    for key, export in (contract['functions'] or {}).items():
        abi = export['abi']
        assert (abi['version'], abi['return'], abi['destination']) == (2, 'tagged-i64', 'fresh-trailing-pointer'), key
    archives = {detached / pin / (digest + '.a') for digest in contract['archives']}
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem, archive
    return pin, archives, set(contract['functions'])


def replay(launcher, app, archives):
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        executable = Path(run([launcher, 'build', app, *flags]).decode().strip())
        assert run([executable], code=42) == b''
        generated = app / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_text())
        assert receipt['format'] == 'scpp-llvm-text-v1', receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        assert not any(receipt['adapters'].values()), receipt
        if archives:
            assert archives <= set(map(Path, receipt['link_inputs'])), receipt
            assert not any(name.startswith(('pick/', 'relay/')) for name in receipt['sources']), receipt
        linked = run(['readelf', '-d', executable])
        assert b'[libc.so.6]' in linked and b'libc++' not in linked and b'libstdc++' not in linked, linked


def check_nullable_exception(launcher, work, archives):
    fixture = Path(__file__).with_name('installed_generic_exception')
    project = work / 'nullable-exception'
    shutil.copytree(fixture, project)
    write_manifest(project, 'nullable_exception_roundtrip', ['main.phs', 'relay.phs'], {'pick': 'detached-pick'})
    expected = (
        b'arg|incoming diagnostic longer than inline text',
        b'arg|destination empty',
        b'arg|replacement diagnostic from finally|previous diagnostic longer than inline text',
        b'arg|later argument failed|previous diagnostic longer than inline text',
    )
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        executable = Path(run([launcher, 'build', project, *flags]).decode().strip())
        for argc, output in enumerate(expected):
            assert run([executable, *(['mode'] * argc)]) == output, (mode, argc)
        generated = project / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_text())
        assert archives <= set(map(Path, receipt['link_inputs'])), receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        ir = '\n'.join(unit.read_text() for unit in generated.glob('llvm-*.ll'))
        assert '@physical.shared = private constant %physical {i64 8, i64 8,' in ir
    print('Nullable Exception uses the 8-byte owner descriptor across the detached generic call.')


def check_nullable_hash(launcher, work, archives):
    fixture = Path(__file__).with_name('installed_generic_nullable_hash')
    project = work / 'nullable-hash'
    range_project = work / 'nullable-hash-range'
    project.mkdir()
    range_project.mkdir()
    for name in ('main.phs', 'relay.phs'):
        shutil.copyfile(fixture / name, project / name)
    shutil.copyfile(fixture / 'range.phs', range_project / 'main.phs')
    write_manifest(project, 'nullable_hash_generic', ['main.phs', 'relay.phs'], {'pick': 'detached-pick'})
    write_manifest(range_project, 'nullable_hash_range', 'main.phs', {})
    copied = (b'copy|count:2|first long key beyond inline storage=first long value beyond inline storage|'
              b'second=other long value beyond inline storage|')
    expected = (copied, b'copy|count:0|', b'copy|absent', copied)
    for mode, flags in (('debug', ()), ('release', ('--release',))):
        executable = Path(run([launcher, 'build', project, *flags]).decode().strip())
        for argc, output in enumerate(expected):
            assert run([executable, *(['mode'] * argc)]) == output, (mode, argc)
        generated = project / '.scpp' / mode / 'compiler/generated'
        receipt = json.loads((generated / 'llvm-manifest.json').read_text())
        assert archives <= set(map(Path, receipt['link_inputs'])), receipt
        assert not any(receipt[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), receipt
        unit = '\n'.join(path.read_text() for path in generated.glob('llvm-*.ll'))
        assert any(' = private constant %physical {i64 64, i64 8,' in line and line.startswith('@physical.ir_optional_record_') and '.acquire, ptr @element.' in line
                   for line in unit.splitlines()), mode
        executable = Path(run([launcher, 'build', range_project, *flags]).decode().strip())
        assert run([executable]) == b'12|true|true|0|some long value beyond inline storage', mode
    print('Nullable text hash copies use the existing reserved owner layout for detached generics and vector elements.')


def verify(sdk, work):
    # The released SDK omits producer-side test fixtures.
    fixture = Path(__file__).resolve().parents[2] / 'compiler/tests/compiler_capabilities/libraries/generics.sh'
    script = fixture.read_text()
    launcher = sdk / 'scpp'
    work.mkdir(parents=True)
    provider, relay, app = (work / name for name in ('lib', 'relay', 'app'))
    for target, path in ((provider, 'lib/ops.phs'), (relay, 'relay/ops.phs'), (app, 'app/main.phs')):
        target.mkdir()
        (target / Path(path).name).write_text(extract_source(script, path))
    write_manifest(provider, 'pick', 'ops.phs', {}, library=True)
    write_manifest(relay, 'relay', 'ops.phs', {'pick': 'lib'}, library=True)
    write_manifest(app, 'app', 'main.phs', {'pick': 'lib', 'relay': 'relay'})
    replay(launcher, app, set())

    pin, base_archives, exports = publish(launcher, provider, work / 'detached-pick')
    assert exports == {r'Values\add_ten', r'Values\borrowed', r'Values\identity', r'Values\pick'}, exports
    provider.rename(work / 'original-provider')
    write_manifest(relay, 'relay', 'ops.phs', {'pick': 'detached-pick'}, library=True)
    relay_pin, relay_archives, exports = publish(launcher, relay, work / 'detached-relay')
    assert exports == {r'Values\relay'}, exports
    relay.rename(work / 'original-relay')
    dependencies = {'pick': 'detached-pick', 'relay': 'detached-relay'}
    write_manifest(app, 'app', 'main.phs', dependencies)
    replay(launcher, app, base_archives | relay_archives)

    main_source = app / 'main.phs'
    original = main_source.read_bytes()
    main_source.write_text('return Values\\add_ten<string>("wrong");\n')
    try:
        rejected = subprocess.run([launcher, 'build', app], capture_output=True, timeout=15)
        assert rejected.returncode == 1 and b'must satisfy Integer' in rejected.stderr, rejected
        assert run([app / 'build/debug/app'], code=42) == b''
    finally:
        main_source.write_bytes(original)

    updated = work / 'edited-provider'
    updated.mkdir()
    write_manifest(updated, 'pick', 'ops.phs', {}, library=True)
    updated_source = extract_source(script, 'lib/ops.phs').replace('export function pick<A,B>', 'export function select<A,B>')
    (updated / 'ops.phs').write_text(updated_source)
    changed_pin, _, changed_exports = publish(launcher, updated, work / 'changed-pick')
    assert changed_pin != pin and r'Values\select' in changed_exports
    write_manifest(app, 'app', 'main.phs', dependencies | {'pick': 'changed-pick'})
    try:
        rejected = subprocess.run([launcher, 'build', app], capture_output=True, timeout=15)
        assert rejected.returncode == 1 and b'Conflicting library generation: pick' in rejected.stderr, rejected
        assert run([app / 'build/debug/app'], code=42) == b''
    finally:
        write_manifest(app, 'app', 'main.phs', dependencies)
    executable = Path(run([launcher, 'build', app]).decode().strip())
    assert run([executable], code=42) == b''
    print(f'Source and detached Debug/Release, checked Integer admission, and warm recovery passed for {pin} and {relay_pin}.')
    check_nullable_exception(launcher, work, base_archives)
    check_nullable_hash(launcher, work, base_archives)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
