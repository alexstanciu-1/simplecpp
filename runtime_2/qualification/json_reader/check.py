"""Qualify installed JSON reader cursor operations and document composition."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess as sp
import sys

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='disposable staged SDK with scalar JSON only')
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--prior-stage', type=Path, help='staged SDK holding prior reader and document selections')
parser.add_argument('--sanitize', action='store_true')
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launcher = stage/'scpp'


def run(*command, code=0, diagnostic=b''):
    seen = sp.run(command, cwd=work, capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert diagnostic in seen.stderr if diagnostic else not seen.stderr, (command, seen)
    return seen.stdout


def project(name, files):
    app = work/name
    app.mkdir()
    for target, source in files.items():
        shutil.copyfile(here/source, app/target)
    (app/'module.json').write_text(json.dumps({
        'name': name.replace('-', '_'), 'general_api': True, 'sources': list(files),
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    return app


def install(alias, *options):
    pin = run('php8.5', stage/'publish_json_document.php', *options).decode().strip()
    package = stage/'runtime_2'/alias
    interface = package/pin/'interface.json'
    assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
    meta = json.loads(interface.read_bytes())
    assert len(meta['archives']) == 1
    return pin, meta, package/pin/(meta['archives'][0] + '.a')


def build(app, mode, packages):
    options = ['--release'] if mode == 'release' else []
    exe = Path(run(launcher, 'build', *options, app).decode().strip())
    generated = app/'.scpp'/mode/'compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest.get(k) for k in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    assert len(manifest['link_inputs']) == 1 + len(packages) and all(str(p) in manifest['link_inputs'] for p in packages), manifest
    ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
    assert '%r_json_pull_reader = type { ptr }' in ir
    linked = run('readelf', '-d', exe)
    assert b'[libc.so.6]' in linked and b'libc++' not in linked and b'libstdc++' not in linked, linked
    assert run(exe) == b'verified'
    return generated, manifest


units = ['main.phs', 'producer.phs', 'consumer.js', 'consumer.py', 'consumer.cpp']
reader = project('reader', dict(zip(units, units)))
catalog = stage/'runtime_2/module.json'
original = json.loads(catalog.read_bytes())
assert 'json' in original['modules'] and not {'json-document', 'json-reader'} & original['modules'].keys()
run(launcher, 'check', reader, code=1, diagnostic=b'json_pull_reader')
pin, meta, archive = install('json-reader', '--pull-reader')
assert set(meta['records']) == {'json_pull_reader'} and len(meta['functions']) == 15, meta
assert json.loads(catalog.read_bytes())['modules'] == original['modules'] | {'json-reader': 'json-reader'}
if args.native:
    assert run(args.native.resolve()) == b'verified'

detached = work/'detached-reader'
source = stage/'json-reader-build/source'
source.rename(detached)
try:
    for mode in ('debug', 'release'):
        generated, manifest = build(reader, mode, [archive])
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert all('@' + role['symbol'] in ir for role in meta['functions'].values())
    (reader/'main.phs').write_text('$reader = json_pull_reader_create();\njson_reader_kind($reader);\n')
    run(launcher, 'check', reader, code=1, diagnostic=b'Unknown function: json_reader_kind')
    shutil.copyfile(here/'main.phs', reader/'main.phs')
finally:
    detached.rename(source)

document_pin, _, document_archive = install('json-document')
combined = project('both', {'main.phs': 'composition.phs'})
sources = [stage/'json-document-build/source', source, stage/'json']
moved = [work/f'detached-{index}' for index, _ in enumerate(sources)]
try:
    for initial, destination in zip(sources, moved):
        initial.rename(destination)
    for mode in ('debug', 'release'):
        build(combined, mode, [archive, document_archive])
finally:
    for initial, destination in zip(sources, moved):
        if destination.exists():
            destination.rename(initial)

if args.prior_stage:
    previous = args.prior_stage.resolve()/'runtime_2'
    originals = {}
    archives = []
    try:
        for alias in ('json-reader', 'json-document'):
            local = stage/'runtime_2'/alias
            selection = local/'module.json'
            originals[selection] = selection.read_bytes()
            prior_selection = (previous/alias/'module.json').read_bytes()
            prior_pin = json.loads(prior_selection)['publication']
            generation = previous/alias/prior_pin
            shutil.copytree(generation, local/prior_pin, dirs_exist_ok=True)
            prior_meta = json.loads((generation/'interface.json').read_bytes())
            archives.append(local/prior_pin/(prior_meta['archives'][0] + '.a'))
            selection.write_bytes(prior_selection)
        for mode in ('debug', 'release'):
            build(combined, mode, archives)
    finally:
        for selection, contents in originals.items():
            selection.write_bytes(contents)
    for mode in ('debug', 'release'):
        build(combined, mode, [archive, document_archive])

if args.sanitize:
    sys.path.insert(0, str(here.parent))
    from rollback import compile_probe, run as inject

    shutil.copytree(reader/'.scpp/debug/compiler/generated', reader/'gen')
    probe = reader/'probe'
    probe.mkdir()
    providers = sorted((stage/'json-reader-build/library-llvm').glob('*.ll'))
    exe = compile_probe(reader, probe, True, providers)
    calls, output = inject(exe, 0)
    assert output == b'verified' and calls > 0
    for nth in range(1, calls + 1):
        _, output = inject(exe, nth)
        assert not output, (nth, output)
    print(f'{calls} allocation denials, zero live allocations')

print('JSON pull reader verified', pin, archive.stem, 'with document publication', document_pin)
