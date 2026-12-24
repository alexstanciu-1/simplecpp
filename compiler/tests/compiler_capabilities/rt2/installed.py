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
from run import ENV, run, execute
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

    report, links = verify(source)
    nm = run('nm', '-C', '--defined-only', out / 'bin/program').stdout
    assert not re.search(r'\b[TtW] [^()\n]*fn_Q_\w*SparseProbe', nm)
    if sanitized:
        instrument(client, out, links, sanitized, provider, mode=client.base.name)
    if variant in ('both', 'composition'):
        cached = build(client, app, out, client.target)
        assert not cached['rebuilt'] and not cached['native'].get('linked')
        failure = folder / 'failure'
        program.write_text((HERE / 'exercise.inc').read_text() + '\nreturn exercise(-1);\n')
        build(client, app, failure, client.target)
        execute(failure / 'bin/program', 'hash_missing_key', failure=True)
        program.write_text(source)
        edited = source.replace('echo "verified"', 'echo "edited"')
        verify(edited, expected='edited')
        verify(edited, folder / 'fresh', 'edited')
        program.write_text('$bad sparse_buffer<int>;')
        build(client, app, out, client.target, 'sparse_buffer')
        verify(source)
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
