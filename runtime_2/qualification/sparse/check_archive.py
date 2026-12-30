"""Publish, relocate and qualify the exact checked sparse archive through the installed launcher."""

import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil

from check import HERE, REPO, invoke
from check_cursor import EXPECTED as CURSOR_OUTCOMES, function
from check_detached import build
from check_installed import installed, replaced, verify_links
from check_synchronous import PROFILES, check_allocations, observe


def digest(contents):
    return hashlib.sha256(contents).hexdigest()


def publish(stage, work):
    source_manifest, source_pin = installed(stage)
    source = source_manifest.parent / source_pin / 'table.phs'
    sdk = work / 'preparation'
    shutil.copytree(stage, sdk)
    publisher = sdk / 'publish_sparse_cursor.php'
    seed = sdk / 'sparse-cursor-source.phs'
    # The release package contains the verified source provider. Only the private builder needs these inputs.
    shutil.copyfile(REPO / 'runtime_2/publish_sparse_cursor.php', publisher)
    shutil.copyfile(source, seed)
    built = invoke('php', publisher, '--archive')
    assert built.returncode == 0, built
    pin = built.stdout.decode().strip()
    provider = sdk / 'runtime_2/sparse-cursor'
    manifest = json.loads((provider / 'module.json').read_bytes())
    assert manifest == {'name': 'runtime-sparse-cursor', 'kind': 'archive', 'publication': pin}, manifest
    generation = provider / pin
    serialized = (generation / 'interface.json').read_bytes()
    assert digest(serialized) == pin
    interface = json.loads(serialized)
    [archive] = interface['archives']
    assert digest((generation / (archive + '.a')).read_bytes()) == archive
    contract = interface['sparse_cursor']
    expected = contract['traversal']
    exported = invoke('nm', '-g', '--defined-only', generation / (archive + '.a'))
    assert exported.returncode == 0 and all(symbol.encode() in exported.stdout for symbol in expected.values()), exported
    publications = sdk / 'sparse-archive-build'
    [unit] = (publications / 'library-llvm').glob('*.ll')
    ir = unit.read_text()
    for operation in ('key_at', 'value_at'):
        body = function(ir, '@' + re.escape(expected[operation]))
        assert body.index('icmp ult i64') < body.index('icmp ult i8') < body.index('getelementptr [2 x i64]'), operation
    provider_ir = work / 'qualified-provider.ll'
    provider_ir.write_text(ir)
    shutil.rmtree(publications)
    publisher.unlink()
    seed.unlink()
    for previous in provider.iterdir():
        if previous.is_dir() and previous != generation:
            shutil.rmtree(previous)
    assert not list(provider.rglob('*.phs'))
    relocated = work / 'relocated SDK'
    sdk.rename(relocated)
    return relocated, pin, interface, provider_ir


def project(path, sources):
    path.mkdir()
    for source in sources:
        shutil.copyfile(source, path / source.name)
    (path / 'module.json').write_text(json.dumps({
        'name': path.name, 'entry': sources[0].name, 'general_api': True,
        'sources': [source.name for source in sources],
        'dependencies': {'runtime': {'modules': ['numeric', 'sparse-cursor']}},
    }))


def check_artifacts(sdk, app, mode, pin, archive, entries):
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_bytes())
    assert manifest['private_sparse_cursor_pin'] == pin
    assert manifest['link_inputs'].count(str(archive)) == 1
    verify_links(sdk, dict(manifest, link_inputs=[path for path in manifest['link_inputs'] if Path(path) != archive]))
    assert all(not name.startswith('runtime-sparse-cursor/') for name in manifest['sources']), manifest
    [header] = [filename for name, filename in manifest['sources'].items() if name.startswith('interface_')]
    assert b'define ' not in (generated / header).read_bytes(), header
    for filename, sha in manifest['artifacts'].items():
        assert digest((generated / filename).read_bytes()) == sha, filename
    walk = (generated / manifest['sources'][f'{app.name}/walk.phs']).read_text()
    for name in ('print_snapshot', 'print_live', 'print_const', 'checked_live'):
        body = function(walk, '@fn_' + name)
        selected, rest = body.split('@' + entries['next_live'] + '(', 1)
        bounds = rest.split('@' + entries['value_at'] + '(', 1)[0]
        assert 'icmp slt i64' in selected and 'icmp sgt i64' in bounds and bounds.count('icmp sle i64') == 2, name
        assert '@' + entries['iteration_capacity'] + '(' in bounds, name
        assert ('@' + entries['key_at'] + '(' in bounds) == (name != 'checked_live'), name
    return generated


def verify(stage, work, sanitize):
    work.mkdir()
    sdk, pin, interface, provider_ir = publish(stage, work)
    provider = sdk / 'runtime_2/sparse-cursor'
    catalog = provider / 'module.json'
    archive = provider / pin / (interface['archives'][0] + '.a')
    app = work / 'synchronous_sparse'
    project(app, [HERE / 'synchronous' / name for name in ('main.phs', 'walk.phs')])
    cursor = work / 'archive_cursor'
    project(cursor, [HERE / name for name in ('cursor_client.phs', 'cursor_producer.phs')])
    entries = interface['sparse_cursor']['traversal']
    saved = {}
    for mode, flags in PROFILES:
        program = build(sdk, app, flags)
        observe(program)
        generated = check_artifacts(sdk, app, mode, pin, archive, entries)
        library = invoke('readelf', '-d', program)
        assert library.returncode == 0 and library.stdout.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in library.stdout
        manifest = generated / 'llvm-manifest.json'
        saved[mode] = (program, program.read_bytes(), manifest, manifest.read_bytes())
        observe(build(sdk, cursor, flags), CURSOR_OUTCOMES)
        if sanitize:
            check_allocations(app, generated, work / mode, provider_units=(provider_ir,))
        print(f'{mode}: nine synchronous and four generator traces matched at {pin}', flush=True)

    def rejected(expected):
        for mode, flags in PROFILES:
            run = invoke(sdk / 'scpp', 'build', app, *flags)
            assert run.returncode == 1 and expected in run.stderr, run
            program, binary, manifest, receipt = saved[mode]
            assert program.read_bytes() == binary and manifest.read_bytes() == receipt, mode
            observe(program)

    def deny_publication(forged, expected):
        rejected_bytes = json.dumps(forged).encode()
        rejected_pin = digest(rejected_bytes)
        generation = provider / rejected_pin
        generation.mkdir()
        (generation / 'interface.json').write_bytes(rejected_bytes)
        shutil.copyfile(archive, generation / archive.name)
        with replaced(catalog, json.dumps(dict(name='runtime-sparse-cursor', kind='archive', publication=rejected_pin)).encode()):
            rejected(expected)

    for key, value in (('archive', '0' * 64), ('specialization', ['SparseProbe', 'bool', 'int']),
                       ('physical', {}), ('ownership', {}), ('traversal', {})):
        forged = dict(interface, sparse_cursor=dict(interface['sparse_cursor'], **{key: value}))
        deny_publication(forged, b'Incompatible Runtime 2 sparse archive receipt')
    without_receipt = dict(interface)
    del without_receipt['sparse_cursor']
    deny_publication(without_receipt, b'Invalid Runtime 2 record interface: SparseProbe')

    with replaced(archive, archive.read_bytes() + b'\n'):
        rejected(b'Damaged Runtime 2 sparse archive')

    app_manifest = app / 'module.json'
    ordinary = json.loads(app_manifest.read_bytes())
    ordinary['dependencies'] = {'runtime-sparse-cursor': {'path': str(provider)}}
    with replaced(app_manifest, json.dumps(ordinary).encode()):
        rejected(b'Expected an installed Runtime 2 sparse cursor provider')

    walk = app / 'walk.phs'
    original = walk.read_bytes()
    for statement in (b'$view->iteration_capacity();', b'$view->remove(0);'):
        with replaced(walk, original.replace(b'foreach ($view', statement + b'\n        foreach ($view')):
            rejected(b'Cannot write through read-only reference: view')
    for arguments in (b'bool,int', b'string,string', b'string,int'):
        specialization = b'const SparseProbe<' + arguments + b'> &$view'
        with replaced(walk, original.replace(b'const SparseProbe<int,int> &$view', specialization)):
            rejected(b'Sparse cursor provider requires integer key and value')

    for mode, flags in PROFILES:
        program, binary, manifest, receipt = saved[mode]
        assert build(sdk, app, flags) == program
        assert program.read_bytes() == binary, mode
        before, restored = json.loads(receipt), json.loads(manifest.read_bytes())
        for key in ('private_sparse_cursor_pin', 'sources', 'artifacts', 'link_inputs'):
            assert before[key] == restored[key], (mode, key)
        observe(program)
    print('Mismatched receipts, damaged archive and rejected source edits preserved both warm products. Exact pin restored.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.sanitize)
