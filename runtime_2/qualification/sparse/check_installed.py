"""Verify the explicit sparse provider through a fresh installed Runtime 2 launcher."""
from contextlib import contextmanager
import hashlib
import json
from pathlib import Path
import sys

from check import HERE, invoke
from check_cursor import EXPECTED, verify_ir


@contextmanager
def replaced(path, contents):
    original = path.read_bytes()
    path.write_bytes(contents)
    try:
        yield
    finally:
        path.write_bytes(original)


def published(stage, app):
    path = stage / 'runtime_2/sparse-cursor/module.json'
    assert not path.exists(), 'Expected a stage without the sparse provider'
    launcher = stage / 'scpp'

    def reject(expected):
        run = invoke(launcher, 'build', app)
        assert run.returncode == 1 and expected in run.stderr, run

    reject(b'Unknown submodule: runtime::sparse-cursor')
    publish = invoke('php', stage / 'publish_sparse_cursor.php')
    assert publish.returncode == 0, publish.stderr
    pin = publish.stdout.decode().strip()
    assert json.loads(path.read_bytes())['publication'] == pin
    return path, pin


def validate(stage, app, pin, release=False):
    build = invoke(stage / 'scpp', 'build', app, *(['--release'] if release else []))
    assert build.returncode == 0, build.stderr
    program = Path(build.stdout.decode().strip())
    profile = 'release' if release else 'debug'
    generated = app / '.scpp' / profile / 'compiler/generated'
    path = generated / 'llvm-manifest.json'
    data = json.loads(path.read_bytes())
    assert data['private_sparse_cursor_pin'] == pin, data
    assert not any(data[key] for key in ('support_sources', 'native_sources', 'bindings', 'link_inputs')), data
    sources = {key: (generated / filename).read_bytes() for key, filename in data['sources'].items()}
    for key, source in sources.items():
        assert hashlib.sha256(source).hexdigest() == data['artifacts'][data['sources'][key]], key
    verify_ir(sources['sparse_cursor/cursor_producer.phs'].decode(),
              sources[f'runtime-sparse-cursor/{pin}/table.phs'].decode())
    for count, expected in enumerate(EXPECTED):
        run = invoke(program, *(['case'] * count))
        assert (run.returncode, run.stdout, run.stderr) == expected, run
    libraries = invoke('readelf', '-d', program)
    assert libraries.returncode == 0
    assert libraries.stdout.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries.stdout
    return path, program


def verify(stage, work):
    app = work / 'app'
    app.mkdir(parents=True)
    for name in ('cursor_client.phs', 'cursor_producer.phs'):
        (app / name).write_bytes((HERE / name).read_bytes())
    manifest = app / 'module.json'
    launch = {
        'name': 'sparse_cursor', 'general_api': True, 'entry': 'cursor_client.phs',
        'sources': ['cursor_client.phs', 'cursor_producer.phs'],
        'dependencies': {'runtime': {'modules': ['sparse-cursor']}},
    }
    manifest.write_text(json.dumps(launch))
    provider, pin = published(stage, app)
    path, program = validate(stage, app, pin)
    validate(stage, app, pin, release=True)
    publication = path.read_bytes()

    def reject(expected):
        run = invoke(stage / 'scpp', 'build', app)
        assert run.returncode == 1 and expected in run.stderr, run
        assert path.read_bytes() == publication
        previous = invoke(program)
        assert (previous.returncode, previous.stdout, previous.stderr) == EXPECTED[0], previous

    producer = app / 'cursor_producer.phs'
    with replaced(producer, producer.read_bytes().replace(b'SparseProbe<int,int> $table):', b'SparseProbe<bool,int> $table):')):
        reject(b'Sparse cursor provider requires integer key and value')
    with replaced(manifest, json.dumps(dict(launch, dependencies={'runtime': {'modules': ['numeric']}})).encode()):
        reject(b'Type does not accept arguments: SparseProbe')
    other = work / 'other'
    other.mkdir()
    (other / 'module.json').write_text(json.dumps({
        'name': 'other', 'kind': 'library', 'sources': ['entry.phs'], 'dependencies': launch['dependencies'],
    }))
    (other / 'entry.phs').write_text('export function ordinary():int {return 1;}\n')
    with replaced(manifest, json.dumps(dict(launch, dependencies={'other': {'path': '../other'}})).encode()):
        reject(b'Expected an application and the installed Runtime 2 sparse cursor provider')
    client = app / 'cursor_client.phs'
    with replaced(client, b'$forged sparse_buffer<int>;\n' + client.read_bytes()):
        reject(b'sparse_buffer')
    source = provider.parent / pin / 'table.phs'
    with replaced(source, source.read_bytes() + b' '):
        reject(b'Damaged Runtime 2 sparse cursor source')
    interface = source.with_name('interface.json')
    with replaced(interface, interface.read_bytes() + b' '):
        reject(b'Damaged Runtime 2 sparse cursor interface')
    source.rename(source.with_suffix('.missing'))
    try:
        reject(b'Missing or damaged Runtime 2 sparse cursor publication')
    finally:
        source.with_suffix('.missing').rename(source)

    unsupported = json.loads(interface.read_bytes())
    del unsupported['service']
    receipt = json.dumps(unsupported).encode()
    invalid_pin = hashlib.sha256(receipt).hexdigest()
    invalid = provider.parent / invalid_pin
    invalid.mkdir()
    (invalid / 'interface.json').write_bytes(receipt)
    (invalid / 'table.phs').write_bytes(source.read_bytes())
    with replaced(provider, json.dumps({'name': 'runtime-sparse-cursor', 'publication': invalid_pin}).encode()):
        reject(b'Incompatible Runtime 2 sparse cursor interface')

    path, _ = validate(stage, app, pin)
    assert json.loads(path.read_bytes())['artifacts'] == json.loads(publication)['artifacts']
    seed = stage / 'sparse-cursor-source.phs'
    with replaced(seed, seed.read_bytes() + b'\n'):
        rotated = invoke('php', stage / 'publish_sparse_cursor.php')
        assert rotated.returncode == 0, rotated.stderr
        generation = rotated.stdout.decode().strip()
        assert generation != pin
        validate(stage, app, generation)
    restored = invoke('php', stage / 'publish_sparse_cursor.php')
    assert restored.returncode == 0 and restored.stdout.decode().strip() == pin, restored
    path, _ = validate(stage, app, pin)
    assert json.loads(path.read_bytes())['artifacts'] == json.loads(publication)['artifacts']
    print('Installed sparse cursors passed both profiles and provider publication controls')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
