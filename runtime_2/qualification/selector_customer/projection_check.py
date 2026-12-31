"""Publish and verify the closed Customer projection through ordinary manifest generation."""

import argparse
import copy
import hashlib
import json
from pathlib import Path
import shutil
import struct
import subprocess

from check import HERE, manifest, run
from manifest_check import archive_state, generator_fixture


NAMES = {
    '': 'CustomerProjection', 'Address': 'CustomerAddressProjection',
    'Address.City': 'CustomerCityProjection', 'Towns': 'CustomerTownProjection',
}
WIRE = r'{"Id":3,"Active":true,"Address":{"City":{"Name":"heap-backed city with counted \u0000 text"}},"Codes":[5,8,19],"Towns":[{"Name":"heap-backed town with counted \u0000 text"},{"Name":"another heap-backed town name"},{"Name":"and the third heap-backed town name"},{"Name":"the fourth heap-backed town"},{"Name":"the fifth heap-backed town"}]}'
BROKEN = r'{"Id":5,"Address":{"City":{"Name":"failed candidate heap-backed city"}},"Codes":[8],"Towns":[{"Name":"failed candidate heap-backed town"},{"Name":6}]}'
PRIOR = b'9:prior heap-backed location:false:7:prior heap-backed town'
PUBLISHED = b'3:heap-backed city with counted \0 text:true:5:heap-backed town with counted \0 text'
REPORT = struct.Struct('@NNN')
MODES = (('debug', ()), ('release', ('--release',)))
EXPORT = 'typed_customer_projection'


def command(*args, env=None, timeout=30):
    return subprocess.run(args, capture_output=True, timeout=timeout, env=env)


def receipt(pkg):
    pin = json.loads((pkg / 'module.json').read_bytes())['publication']
    interface = (pkg / pin / 'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    meta = json.loads(interface)
    paths = [pkg / pin / (digest + '.a') for digest in meta['archives']]
    assert all(hashlib.sha256(path.read_bytes()).hexdigest() == path.stem for path in paths)
    return meta, paths


def publish(launch, provider, env, *, timeout=30):
    result = command(launch, 'build', provider, env=env, timeout=timeout)
    assert (result.returncode, result.stderr) == (0, b''), result
    return Path(result.stdout.decode().strip())


def verify_layout(meta):
    rows = meta['records']
    assert set(rows) == set(NAMES.values()), rows
    sizes = {name: (row['size'], row['alignment']) for name, row in rows.items()}
    assert sizes == {name: (72 if not path else 24, 8) for path, name in NAMES.items()}, sizes
    root = rows[NAMES['']]
    assert [(field['name'], field['offset']) for field in root['fields']] == [
        ('Id', 0), ('Address', 8), ('Active', 32), ('Codes', 40), ('Towns', 56),
    ]
    assert [row['identity'] for row in rows.values()] == [[meta['module'], name] for name in rows]
    assert all(row['collections'] == meta['requires']['collections'] for row in rows.values())
    assert root['fields'][-1]['type'] == {'vector': {'record': NAMES['Towns']}, 'owner': 'compact32',
                                        'element_size': 24, 'element_alignment': 8, 'element_stride': 24}
    assert meta['functions'][EXPORT]['result'] == 'result<CustomerProjection>'
    assert meta['functions']['project_customer']['result'] == 'result<mixed>'
    assert meta['functions']['project_customer']['abi'] == 'ordinary-v2'


def consumer(work, artifact):
    app = work / 'consumer'
    manifest(app, name='projection_consumer', entry='main.phs', general_api=True,
             sources=['main.phs'], dependencies={'customer_manifest': {'path': str(artifact)}})
    shutil.copyfile(HERE / 'projection_consumer.phs', app / 'main.phs')
    return app


def audit_build(launch, app, mode, flags, archives):
    binary = Path(run(launch, 'build', app, *flags).decode().strip())
    generated = app / '.scpp' / mode / 'compiler/generated'
    manifest_path = generated / 'llvm-manifest.json'
    data = json.loads(manifest_path.read_bytes())
    assert data['format'] == 'scpp-llvm-text-v1' and set(map(str, archives)) <= set(data['link_inputs'])
    assert not any(data[key] for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
    assert not any(data['adapters'].values()) and not list(generated.rglob('*.cpp'))
    refs = run('readelf', '-d', binary)
    assert b'[libc.so.6]' in refs and b'libc++' not in refs and b'libstdc++' not in refs
    return binary, manifest_path


def count_allocations(binary, interpose):
    def measure(wire, ordinal):
        env = {'LD_PRELOAD': str(interpose), 'SCPP_PROJECTION_ALLOC_AT': str(ordinal)}
        result = command(binary, wire, env=env)
        count, denied, live = REPORT.unpack(result.stderr[-REPORT.size:])
        assert live == 0 and denied == bool(ordinal), result
        return count, result.returncode, result.stdout, result.stderr[:-REPORT.size]

    count, status, stdout, stderr = measure(WIRE, 0)
    assert count > 0 and (status, stdout, stderr) == (0, b'ARM|GOT|new|FIN|' + PUBLISHED, b'')
    failure_count, status, stdout, stderr = measure(BROKEN, 0)
    assert failure_count and status == 0 and not stderr
    assert stdout.startswith(b'ARM|GOT|checked|') and stdout.endswith(b'|FIN|' + PRIOR)
    for wire, total in ((WIRE, count), (BROKEN, failure_count)):
        for ordinal in range(1, total + 1):
            _, status, stdout, stderr = measure(wire, ordinal)
            assert (status, stdout, stderr) == (1, b'ARM|FIN|' + PRIOR, b'allocation_failed\n'), (ordinal, status, stdout, stderr)
    print(f'{count} success-path and {failure_count} late checked-error allocation denials preserve the prior row and free all allocations.')


def rebind(meta):
    # Recompute the public function binding exactly as a conforming producer would.
    row = meta['functions'][EXPORT]
    records = {name: meta['records'][name] for name in sorted(meta['records'])}
    inputs = ['inline-readonly-projection-v1', meta['module'], EXPORT, row['result'], meta['requires']['collections'], records]
    digest = hashlib.sha256(json.dumps(inputs, separators=(',', ':')).encode()).hexdigest()
    row['symbol'] = f'fn_Q_export_{meta["module"].encode().hex()}_{EXPORT.encode().hex()}_projection_{digest}'


def verify_warm(launch, app, artifact, warm):
    selection = artifact / 'module.json'
    original = selection.read_bytes()
    base, archives = receipt(artifact)
    sym = base['functions'][EXPORT]['symbol']
    rebind(base)
    assert base['functions'][EXPORT]['symbol'] == sym
    for mode in ('rename', 'order', 'geometry', 'collections'):
        meta = copy.deepcopy(base)
        root = meta['records'][NAMES['']]
        if mode == 'rename':
            meta['records'][NAMES['Towns']]['fields'][0]['name'] = 'Display'
        elif mode == 'order':
            root['fields'][0], root['fields'][2] = root['fields'][2], root['fields'][0]
            root['fields'][0]['offset'], root['fields'][2]['offset'] = 0, 32
        elif mode == 'geometry':
            root['fields'][-1]['type']['element_stride'] *= 2
        else:
            meta['requires']['collections'] = '1' * 64
            for record in meta['records'].values():
                record['collections'] = '1' * 64
        rebind(meta)
        altered = json.dumps(meta, indent=2).encode()
        pin = hashlib.sha256(altered).hexdigest()
        generation = artifact / pin
        generation.mkdir()
        (generation / 'interface.json').write_bytes(altered)
        for archive in archives:
            (generation / archive.name).hardlink_to(archive)
        selection.write_text(json.dumps(dict(json.loads(original), publication=pin)))
        try:
            for _, flags in MODES:
                result = command(launch, 'build', app, *flags)
                assert result.returncode == 1 and not result.stdout
                assert b'Invalid Runtime 2 readonly projection: typed_customer_projection archive binding' in result.stderr, result
            assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())
        finally:
            selection.write_bytes(original)
        for _, flags in MODES:
            executable = Path(run(launch, 'build', app, *flags).decode().strip())
            assert run(executable, WIRE) == b'ARM|GOT|new|FIN|' + PUBLISHED
        assert all(hashlib.sha256(path.read_bytes()).digest() == digest for path, digest in warm.items())


def ambiguity_and_privacy(launch, work, app):
    original = (app / 'main.phs').read_text()
    (app / 'main.phs').write_text('function see_model(const Customer &$model):int {return 1;}\n' + original)
    exposed = command(launch, 'check', app)
    assert exposed.returncode == 1 and b'Unknown or unsupported parameter type: Customer' in exposed.stderr, exposed
    (app / 'main.phs').write_text(original)

    other = work / 'other-provider'
    manifest(other, name='other_projection', kind='library', sources=['main.phs'], general_api=True)
    (other / 'main.phs').write_text("""
export data struct CustomerTownProjection { public readonly string $Name; }
export data struct OtherProjection { public readonly vector<CustomerTownProjection> $Rows; }
export function other_projection(const string &$name):result<OtherProjection> {
    $row CustomerTownProjection = {Name: $name};
    $rows vector<CustomerTownProjection> = [];
    $rows[] = $row;
    $value OtherProjection = {Rows: move($rows)};
    return $value;
}
""")
    other_archive = Path(run(launch, 'build', other).decode().strip())
    config = app / 'module.json'
    original_config = config.read_bytes()
    imports = json.loads(original_config)
    imports['dependencies']['other_projection'] = {'path': str(other_archive)}
    config.write_text(json.dumps(imports))
    try:
        conflict = command(launch, 'build', app)
        assert conflict.returncode == 1 and b'Conflicting library record: CustomerTownProjection' in conflict.stderr, conflict
    finally:
        config.write_bytes(original_config)


def qualify(sdk, work, oracle, native_plan):
    provider, selector, original, _, env = generator_fixture(work, NAMES)
    launch = sdk / 'scpp'
    archive = publish(launch, provider, env)
    original_state = archive_state(archive)
    meta, _ = receipt(archive)
    verify_layout(meta)
    generated = provider / 'generated'
    original_generation = generated.resolve()
    assert (generated / 'plan.json').read_bytes() == native_plan.read_bytes()
    assert publish(launch, provider, env) == archive and generated.resolve() == original_generation
    assert archive_state(archive) == original_state

    model = provider / 'model/main.phs'
    original_model = model.read_bytes()
    model.write_bytes(original_model.replace(b'return 0;\n', b'function unrelated_customer_helper():int {return 1;}\nreturn 0;\n'))
    assert publish(launch, provider, env) == archive and generated.resolve() != original_generation
    unrelated, _ = receipt(archive)
    assert unrelated['records'] == meta['records'] and unrelated['functions'][EXPORT] == meta['functions'][EXPORT]
    assert (generated / 'plan.json').read_bytes() == native_plan.read_bytes()

    model.write_bytes(original_model)
    selector.write_bytes(original.replace(b'Active, ', b''))
    assert publish(launch, provider, env) == archive
    changed, _ = receipt(archive)
    assert archive_state(archive) != original_state
    assert changed['functions'][EXPORT]['symbol'] != meta['functions'][EXPORT]['symbol']
    assert set(changed['records']) == set(meta['records'])
    assert 'Active' not in [field['name'] for field in changed['records'][NAMES['']]['fields']]

    selector.write_bytes(original)
    assert publish(launch, provider, env) == archive and archive_state(archive) == original_state
    artifact = work / 'detached projection'
    shutil.copytree(archive, artifact)
    shutil.rmtree(provider)
    assert all(file.suffix in ('.a', '.json') for file in artifact.rglob('*') if file.is_file())
    _, archives = receipt(artifact)
    app = consumer(work, artifact)
    interpose = work / 'allocation.so'
    run('clang', '-shared', '-fPIC', '-std=c17', '-Wall', '-Wextra', '-Werror',
        HERE / 'projection_alloc.c', '-o', interpose)
    native = json.loads(run(oracle, 'encode', WIRE))
    selected = (str(native['Id']), native['Address']['City']['Name'], str(native['Active']).lower(),
                str(native['Codes'][0]), native['Towns'][0]['Name'])
    assert ':'.join(selected).encode() == PUBLISHED
    warm = {}
    for mode, flags in MODES:
        executable, manifest_file = audit_build(launch, app, mode, flags, archives)
        for path in (executable, manifest_file):
            warm[path] = hashlib.sha256(path.read_bytes()).digest()
        count_allocations(executable, interpose)
        print(f'{mode} detached {archives[0].parent.name}, primary archive {archives[0].stem}', flush=True)
    verify_warm(launch, app, artifact, warm)
    controls = work / 'admission-controls'
    controls.mkdir()
    negative_app = consumer(controls, artifact)
    ambiguity_and_privacy(launch, controls, negative_app)
    print('Same-layout rename, field order, stride and collection re-pins deny before linking and preserve both warm products.')
    print('Private Customer and conflicting nested public projection names deny in preparation.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    for name in ('sdk', 'work', 'oracle', 'native_plan'):
        parser.add_argument(name, type=Path)
    args = parser.parse_args()
    qualify(*(path.resolve() for path in (args.sdk, args.work, args.oracle, args.native_plan)))
