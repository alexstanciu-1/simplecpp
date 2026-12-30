"""On-demand R04 SDK publication and installed recovery check on dev002.

    cmake --build --preset default --target scpp_standard_sdk
    python3 -B compiler/tests/compiler_capabilities/release/sdk.py WORK

Use a fresh scratch path. Keep both publications and the disposable installation
for comparing their payloads after a failure.
"""
from hashlib import sha256
import json
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from r01 import install
from run import FLAGS, RUNTIME, execute, run


def inventory(root):
    return {str(p.relative_to(root)): sha256(p.read_bytes()).hexdigest()
            for p in root.rglob('*') if p.is_file()}


def publications(work):
    metadata = RUNTIME / 'provider.json'

    def publish(root, provider, status=0):
        return run('php', RUNTIME / 'package.php', 'publish-collections', root, 'llvm',
                   RUNTIME / 'src', provider, '--standard', status=status)

    def pointers(root):
        return [(root / name).read_bytes() for name in ('selection.json', 'current')]

    first = work / 'first'
    second = work / 'independent-output'
    for root in (first, second):
        generation = Path(publish(root, metadata).stdout.strip())
        selection, current = pointers(root)
        assert generation == root / json.loads(selection)['sha256'] == root / current.decode()
        print('Published', generation, flush=True)
    pin = json.loads(pointers(first)[0])['sha256']
    before = inventory(first / pin)
    other = inventory(generation)
    assert before == other, sorted(k for k in before.keys() | other.keys() if before.get(k) != other.get(k))
    assert pointers(first) == pointers(second)

    # A rejected provider must not advance either pointer or damage the last good generation.
    invalid = work / 'invalid.json'
    invalid.write_text(json.dumps(dict(json.loads(metadata.read_text()), size=0)))
    failure = publish(first, invalid, status=1)
    assert 'Invalid SDK string binding: size' in failure.stderr and str(invalid) in failure.stderr, failure
    assert 'Fatal error' not in failure.stderr and 'Warning:' not in failure.stderr, failure
    assert pointers(first) == pointers(second) and inventory(first / pin) == before
    assert Path(run('php', RUNTIME / 'package.php', 'check', first).stdout.strip()) == first / pin
    print('Identical publication and failed producer rollback passed', flush=True)


def recovery(work):
    consumer = work / 'installed'
    sdk = install(consumer)
    config = work / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', flags=FLAGS, cache=str(work / 'cache'))))
    facts = consumer / 'build/clang/native-layout/facts.json'
    library = work / 'support'
    library.mkdir()
    (library / 'module.json').write_text('{"name":"support","kind":"library","sources":["ops.phs"]}')
    source = library / 'ops.phs'
    source.write_text('export function plusone(int $x):int {return $x+1;}')
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'],
                                                     dependencies=dict(support=dict(path='../provider/bin')))))
    (app / 'main.phs').write_text('$items vector<int>=[41]; echo plusone($items[0]); return 0;')
    provider = work / 'provider'
    out = work / 'client'
    program = out / 'bin/program'

    def build(project=app, dest=out, error=None):
        if error:
            good = stamp()
        result = run('php', 'compiler/main.php', 'build', project, facts, dest / 'gen', dest / 'bin',
                     config, cwd=consumer, status=1 if error else 0)
        if error:
            assert all(text in result.stderr for text in error), result
            assert 'Fatal error' not in result.stderr and 'Warning:' not in result.stderr, result
            assert stamp() == good
            return
        if project == app:
            execute(dest / 'bin/program', '42')
        return json.loads(result.stdout)

    def stamp():
        return program.stat().st_mtime_ns, sha256(program.read_bytes()).digest()

    build(library, provider)
    manifest = provider / 'bin/module.json'
    package = manifest.parent / json.loads(manifest.read_text())['publication']
    report = build()
    links = [Path(p).resolve() for p in json.loads(Path(report['manifest']).read_text())['link_inputs']]
    assert any(p.is_relative_to(package) for p in links) and any(p.is_relative_to(sdk) for p in links)
    previous = inventory(manifest.parent)
    source.write_text('export function plusone(int $x):int {return absent($x);}')
    build(library, provider, ['Unknown function', 'absent'])
    assert inventory(manifest.parent) == previous
    shutil.rmtree(library)
    build()

    for folder, archive, recovery_hint in (
            (sdk, 'independent.a', 'Reinstall the pinned SDK'),
            (package, json.loads((package / 'interface.json').read_text())['archives'][0] + '.a',
             'Reinstall support')):
        for name in ('interface.json', archive):
            path = folder / name
            saved = path.read_bytes()
            for damage in (None, saved + b'!'):
                try:
                    if damage is None:
                        path.unlink()
                    else:
                        path.write_bytes(damage)
                    build(error=[name, folder.name, recovery_hint])
                finally:
                    path.write_bytes(saved)
                build()

        # A complete, independently pinned package must still match the consumer target.
        pointer = sdk.parent / 'selection.json' if folder == sdk else manifest
        original = pointer.read_bytes()
        api = json.loads((folder / 'interface.json').read_text())
        data = json.dumps(dict(api, target='wrong-target')).encode()
        digest = sha256(data).hexdigest()
        incompatible = folder.parent / digest
        shutil.copytree(folder, incompatible)
        (incompatible / 'interface.json').write_bytes(data)
        selection = json.loads(original)
        selection['sha256' if folder == sdk else 'publication'] = digest
        try:
            pointer.write_text(json.dumps(selection))
            build(error=['Incompatible', 'target', digest, recovery_hint])
        finally:
            pointer.write_bytes(original)
        build()
        print(folder.name, 'missing, corrupt and incompatible recovery passed', flush=True)
    cached = build()
    assert not cached['rebuilt'] and not cached['native'].get('linked'), cached
    build(dest=work / 'fresh')
    print('Last good library, executable, restored cache and fresh execution passed', flush=True)


if __name__ == '__main__':
    if not __debug__:
        sys.exit('Run with Python assertions enabled')
    scratch = Path(sys.argv[1]).resolve()
    scratch.mkdir(parents=True)
    publications(scratch)
    recovery(scratch)
