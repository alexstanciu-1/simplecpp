"""Installed sparse archive gate. Run from a built checkout on dev002.

python3 -B compiler/tests/compiler_capabilities/rt2/installed.py WORK
Use fields.py's sdk-cpp and sdk-llvm layout, optionally instrumented with --sanitize.
"""
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys
import tempfile

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent / 'standard_collections'))
from fields import clients
from run import run, execute
from library_clients import build


def publish(work, sdk, mode, variant):
    root = work / (variant + '-' + mode)
    result = run('php', HERE / 'publish.php', root, mode, sdk, variant)
    interface = Path(result.stdout.strip())
    records = json.loads(interface.read_text())['records']
    methods = records['SparseProbe']['methods']
    assert len(methods) == (15 if variant in ('owned', 'borrowed') else 13)
    symbols = run('nm', '-g', '--defined-only', *interface.parent.glob('*.a')).stdout
    defined = re.findall(r'\bT (scpp_g_\w+)$', symbols, re.M)
    assert all(defined.count(item['symbol']) == 1 for item in methods.values())
    print(mode, variant, 'shared methods', len(methods), 'total bodies', len(defined), flush=True)
    return root / 'pkg'


def instrument(client, out, links, sanitized, provider, mode):
    units = provider.parent / 'work' / ('library-' + mode)
    files = list(units.glob('*.ll' if mode == 'llvm' else '*.cpp'))
    assert files
    paths = [p for p in links if p.is_relative_to(client.pkg)]
    if mode == 'llvm':
        paths.append(client.pkg / 'libscpp_llvm_support.a')
    program = client.instrument(out, paths, sanitized,
                                extra_units=files if mode == 'llvm' else (),
                                extra_sources=files if mode == 'cpp' else ())
    execute(program, 'verified')


def reject_projection(client, package, app, out):
    manifest = package / 'module.json'
    original = manifest.read_bytes()
    info = json.loads(original)
    directory = package / info['publication']
    api = json.loads((directory / 'interface.json').read_bytes())
    projection = api['records']['SparseProbe']['methods']['position']['projection']
    assert projection.pop('sparse')
    data = json.dumps(api).encode()
    digest = hashlib.sha256(data).hexdigest()
    generation = package / digest
    generation.mkdir()
    try:
        (generation / 'interface.json').write_bytes(data)
        for archive in directory.glob('*.a'):
            (generation / archive.name).hardlink_to(archive)
        manifest.write_text(json.dumps(dict(info, publication=digest)))
        build(client, app, out, client.target, 'Invalid member contract')
        execute(out / 'bin/program', 'verified')
    finally:
        manifest.write_bytes(original)
        shutil.rmtree(generation)


def exercise(client, trial, provider, variant, sanitized):
    folder = trial / client.name / variant
    package = folder / 'sparse_lib'
    shutil.copytree(provider, package)
    assert not list(package.rglob('*.phs'))
    app = folder / 'app'
    app.mkdir()
    program = app / 'main.phs'
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True,
        sources=['main.phs'], dependencies=dict(sparse_lib=dict(path='../sparse_lib')))))
    source = (HERE / 'exercise.inc').read_text() + (HERE / 'client.inc').read_text()
    if variant in ('owned', 'borrowed'):
        source += (HERE / 'visit_client.inc').read_text()
    if variant == 'composition':
        source += (HERE / 'frontend/client.phs').read_text()
    source += '\necho "verified"; return 0;\n'
    out = folder / 'out'

    def verify(text, dest=out, expected='verified'):
        program.write_text(text)
        report = build(client, app, dest, client.target)
        execute(dest / 'bin/program', expected)
        if client.target == 'llvm':
            assert list((dest / 'gen').glob('*.ll')) and not list((dest / 'gen').rglob('*.cpp'))
        links = [Path(p).resolve() for p in json.loads(Path(report['manifest']).read_text())['link_inputs']]
        assert any(p.is_relative_to(package) for p in links)
        assert all(p.is_relative_to(client.pkg) or p.is_relative_to(package) for p in links)
        return report, links

    def emitted(dest):
        return {p.relative_to(dest / 'gen'): hashlib.sha256(p.read_bytes()).digest()
                for p in (dest / 'gen').rglob('*') if p.suffix in ('.cpp', '.ll', '.hpp')}

    report, links = verify(source)
    initial = emitted(out)
    assert initial
    nm = run('nm', '-C', '--defined-only', out / 'bin/program').stdout
    assert not re.search(r'\b[TtW] [^()\n]*fn_Q_\w*SparseProbe', nm)
    if sanitized:
        instrument(client, out, links, sanitized, provider, mode=client.base.name)
    if variant in ('both', 'composition'):
        cached = build(client, app, out, client.target)
        assert not cached['rebuilt'] and not cached['native'].get('linked')
        reject_projection(client, package, app, out)
        failure = folder / 'failure'
        program.write_text((HERE / 'exercise.inc').read_text() + '\nreturn exercise(-1);\n')
        build(client, app, failure, client.target)
        execute(failure / 'bin/program', 'hash_missing_key', failure=True)
        program.write_text(source)
        edited = source.replace('echo "verified"', 'echo "edited"')
        verify(edited, expected='edited')
        verify(edited, folder / 'fresh', 'edited')
        assert emitted(out) == emitted(folder / 'fresh') and emitted(out) != initial
        program.write_text('$bad sparse_buffer<int>;')
        build(client, app, out, client.target, 'sparse_buffer')
        verify(source)
        assert emitted(out) == initial
    print(client.name, variant, 'passed', flush=True)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='rt2-', dir=work))
    print(trial, flush=True)
    variants = [v for v in sys.argv[2:] if not v.startswith('--')] or ['both', 'composition', 'owned', 'borrowed']
    for client, san in clients(work, trial):
        mode = client.base.name
        for variant in variants:
            if client.target == 'cpp':
                publish(trial, client.pkg, mode, variant)
            exercise(client, trial, trial / (variant + '-' + mode) / 'pkg', variant, san)


if __name__ == '__main__':
    main()
