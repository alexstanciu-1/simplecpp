"""Qualify installed JSON reader cursor operations and document composition."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess as sp
import sys

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='disposable staged SDK with scalar JSON only')
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--native-record', type=Path)
parser.add_argument('--native-tree', type=Path)
parser.add_argument('--native-owner', type=Path)
parser.add_argument('--native-recursive', type=Path)
parser.add_argument('--native-child-cleanup', type=Path)
parser.add_argument('--native-inline-cleanup', type=Path)
parser.add_argument('--native-inline-defaults', type=Path)
parser.add_argument('--native-inline-cursor', type=Path)
parser.add_argument('--prior-stage', type=Path, help='staged SDK holding prior reader and document selections')
parser.add_argument('--prior-flat-stage', type=Path, help='staged SDK holding the earlier flat decoder')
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


def check_record_modes(exe):
    previous = b'previous heap-backed record field|-7'
    for mode, diagnostic in (
        ('field', b'bad.json: byte 55 at $["numbers"][1]: expected signed 64-bit integer spelling\n'),
        ('trailing', b'trailing.json: byte 37 at $: trailing non-whitespace after JSON value\n'),
        ('missing', b'missing.json: byte 25 at $: missing required field: words\n'),
    ):
        seen = sp.run([exe, mode], cwd=work, capture_output=True, timeout=15)
        assert (seen.returncode, seen.stdout, seen.stderr) == (1, previous, diagnostic), (mode, seen)
    assert run(exe, 'replace') == b'replaced'


def check_tree_modes(exe):
    previous = b'previous heap-backed record field|previous entry|-7'
    for mode, diagnostic in (
        ('field', b'bad.json: byte 114 at $["entries"][1]["label"]: expected string\n'),
        ('missing', b'missing.json: byte 11 at $["first"]: missing required field: label\n'),
        ('unknown', b'unknown.json: byte 35 at $["first"]["extra"]: unknown field\n'),
        ('duplicate', b'duplicate.json: byte 27 at $["first"]["label"]: duplicate object key "label"\n'),
        ('trailing', b'trailing.json: byte 55 at $: trailing non-whitespace after JSON value\n'),
    ):
        seen = sp.run([exe, mode], cwd=work, capture_output=True, timeout=15)
        assert (seen.returncode, seen.stdout, seen.stderr) == (1, previous, diagnostic), (mode, seen)


def check_recursive_modes(exe):
    previous = b'root managed text beyond inline storage|'
    assert run(exe, 'deep') == b'depth 32'
    field_error = b'recursive.json: byte 68 at $["branch"]["tail"]["next"]["label"]: expected string\n'
    assert run(exe, 'field', code=1, diagnostic=field_error) == previous
    limit_error = b'recursive.json: byte 3200 at $' + b'["next"]' * 128 + b': nesting limit exceeded\n'
    assert run(exe, 'limit', code=1, diagnostic=limit_error) == previous


def project(name, files, modules=('json',)):
    app = work/name
    app.mkdir()
    for target, source in files.items():
        shutil.copyfile(here/source, app/target)
    (app/'module.json').write_text(json.dumps({
        'name': name.replace('-', '_'), 'general_api': True, 'sources': list(files),
        'dependencies': {'runtime': {'modules': list(modules)}},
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


def build(app, mode, packages, output=b'verified'):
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
    assert run(exe) == output
    return exe, generated, manifest


units = ['main.phs', 'producer.phs', 'consumer.js', 'consumer.py', 'consumer.cpp']
reader = project('reader', dict(zip(units, units)))
catalog = stage/'runtime_2/module.json'
original = json.loads(catalog.read_bytes())
assert 'json' in original['modules'] and not {'json-document', 'json-reader'} & original['modules'].keys()
run(launcher, 'check', reader, code=1, diagnostic=b'json_pull_reader')
pin, meta, archive = install('json-reader', '--pull-reader')
assert set(meta['records']) == {'json_pull_reader', 'scpp_json_cursor_sequence_stage'}
assert len(meta['functions']) == 23, meta
record_steps = ('json_reader_record_open', 'json_reader_record_begin', 'json_reader_record_next', 'json_reader_record_take_null')
step_symbols = [meta['functions'][name]['symbol'] for name in record_steps]
owner_marker = meta['functions']['json_reader_tree_accepts_owners']['symbol']
decode_export, tree_export, text_tree_export = (
    meta['functions'][name]['symbol'] for name in
    ('json_reader_decode_fields', 'json_reader_decode_tree', 'json_reader_decode_text_tree')
)
decoder = project('record-decoder', {'main.phs': 'record_decode/main.phs', 'packet.phs': 'record_decode/packet.phs'})
tree = project('tree-decoder', {'main.phs': 'tree_decode/main.phs', 'records.phs': 'tree_decode/records.phs'})
owners = project('owner-decoder', {'main.phs': 'owner_decode/main.phs', 'records.phs': 'owner_decode/records.phs'})
owner_vectors = project('owner-vector-decoder', {
    'main.phs': 'owner_vector_decode/main.phs', 'records.phs': 'owner_vector_decode/records.phs',
})
recursive = project('recursive-decoder', {
    'main.phs': 'recursive_decode/main.phs', 'records.phs': 'recursive_decode/records.phs',
})
recursive_vector = project('recursive-vector-decoder', {'main.phs': 'recursive_decode/vector.phs'})
recursive_delivery = project('recursive-delivery-decoder', {'main.phs': 'recursive_decode/delivery.phs'})
if args.native_recursive:
    exe = args.native_recursive.resolve()
    assert run(exe) == b'verified'
    check_recursive_modes(exe)
owner_success = b'verified|drop:cursor|drop:prior|'
owner_previous = b'prior heap-backed child|drop:cursor|drop:prior|'
owner_failure = b'bad.json: byte 67 at $["secondary"]["label"]: expected string\n'
owner_vector_failure = b'bad.json: byte 105 at $["children"][1]: expected object\n'
if args.native_owner:
    assert run(args.native_owner.resolve()) == owner_success
    assert run(args.native_owner.resolve(), 'field', code=1, diagnostic=owner_failure) == owner_previous
child_cleanup = project('child-cleanup', {
    'main.phs': 'child_cleanup/main.phs', 'records.phs': 'child_cleanup/records.phs',
})
child_success = (b'drop:written first|drop:written second|prior:8|'
                 b': byte 78 at $["tail"]: expected number|drop:prior second|drop:prior first|')
child_previous = b'drop:one completed child|prior:8|drop:prior second|drop:prior first|'
child_failure = b'late.json: byte 59 at $["second"]["label"]: expected string\n'
child_vector = project('child-vector-cleanup', {'main.phs': 'child_cleanup/vector.phs'})
child_vector_success = b'verified|row:retained|row:saved|'
child_vector_previous = b'row:second|row:first|prior:saved|row:retained|row:saved|'
child_vector_failure = b'rows.json: byte 80 at $["items"][2]["label"]: expected string\n'
if args.native_child_cleanup:
    exe = args.native_child_cleanup.resolve()
    assert run(exe) == child_success
    assert run(exe, 'cursor', code=1, diagnostic=child_failure) == child_previous
inline_cleanup = project('inline-cleanup', {
    'main.phs': 'inline_cleanup/main.phs', 'records.phs': 'inline_cleanup/records.phs',
})
inline_defaults = project('inline-defaults', {
    'main.phs': 'inline_cleanup/defaults.phs', 'records.phs': 'inline_cleanup/defaults_records.phs',
})
inline_cursor = project('inline-cursor', {'main.phs': 'inline_cleanup/cursor.phs'})
inline_committed = (b'kept:9|drop:incoming second heap-backed|drop:incoming first heap-backed|'
                    b'drop:prior second|drop:prior first|')
inline_denied = (b'drop:incoming second heap-backed|drop:incoming first heap-backed|kept:8|'
                 b'drop:prior second|drop:prior first|')
inline_default_output = (b'default:default inline child with heap-backed text|defaults|'
                         b'default:default inline child with heap-backed text|')
inline_cursor_output = b'live:inline-root|drop:inline-root|'


def check_inline_modes(exe):
    seen = sp.run([exe, 'cursor'], cwd=work, capture_output=True, timeout=15)
    assert (seen.returncode, seen.stdout, seen.stderr) == (1, child_previous, child_failure), seen
    assert run(exe, 'commit') == inline_committed


if args.native_inline_cleanup:
    exe = args.native_inline_cleanup.resolve()
    assert run(exe) == child_success
    check_inline_modes(exe)
if args.native_inline_defaults:
    assert run(args.native_inline_defaults.resolve()) == inline_default_output
if args.native_inline_cursor:
    assert run(args.native_inline_cursor.resolve()) == inline_cursor_output
assert json.loads(catalog.read_bytes())['modules'] == original['modules'] | {'json-reader': 'json-reader'}
if args.native:
    assert run(args.native.resolve()) == b'verified'
if args.native_record:
    assert run(args.native_record.resolve()) == b'verified'
    check_record_modes(args.native_record.resolve())
if args.native_tree:
    assert run(args.native_tree.resolve()) == b'verified'
    check_tree_modes(args.native_tree.resolve())

detached = work/'detached-reader'
source = stage/'json-reader-build/source'
source.rename(detached)
try:
    for mode in ('debug', 'release'):
        _, generated, manifest = build(reader, mode, [archive])
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert all('@' + role['symbol'] in ir for role in meta['functions'].values() if role['symbol'] not in (decode_export, tree_export, text_tree_export, owner_marker, *step_symbols))
        exe, generated, manifest = build(decoder, mode, [archive])
        check_record_modes(exe)
        assert any('@' + decode_export + '(' in (generated/name).read_text() for name in manifest['sources'].values())
        exe, generated, manifest = build(tree, mode, [archive])
        check_tree_modes(exe)
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert all('@' + symbol + '(' in ir for symbol in (tree_export, text_tree_export))
        for subject, diagnostic in ((owners, owner_failure), (owner_vectors, owner_vector_failure)):
            exe, _, _ = build(subject, mode, [archive], owner_success)
            assert run(exe, 'field', code=1, diagnostic=diagnostic) == owner_previous
        exe, generated, manifest = build(recursive, mode, [archive])
        check_recursive_modes(exe)
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert ir.count('define internal i64 @fn_Q_json_tree_') >= 2
        build(recursive_vector, mode, [archive])
        build(recursive_delivery, mode, [archive])
        exe, generated, manifest = build(child_cleanup, mode, [archive], child_success)
        assert run(exe, 'cursor', code=1, diagnostic=child_failure) == child_previous
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert all('@' + symbol + '(' in ir for symbol in step_symbols[:3])
        exe, generated, manifest = build(inline_cleanup, mode, [archive], child_success)
        check_inline_modes(exe)
        ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
        assert all('@' + symbol + '(' in ir for symbol in step_symbols[:3])
        build(inline_defaults, mode, [archive], inline_default_output)
        build(inline_cursor, mode, [archive], inline_cursor_output)
        exe, _, _ = build(child_vector, mode, [archive], child_vector_success)
        assert run(exe, 'cursor', code=1, diagnostic=child_vector_failure) == child_vector_previous
    for private in ('json_reader_kind', 'json_reader_decode_fields', 'json_reader_decode_tree',
                    'json_reader_decode_text_tree', 'json_reader_tree_accepts_owners', *record_steps):
        (reader/'main.phs').write_text(f'$reader = json_pull_reader_create();\n{private}($reader);\n')
        run(launcher, 'check', reader, code=1, diagnostic=f'Unknown function: {private}'.encode())
    shutil.copyfile(here/'main.phs', reader/'main.phs')
finally:
    detached.rename(source)

inline_vector_source = child_vector/'main.phs'
saved = inline_vector_source.read_text()
try:
    inline_vector_source.write_text(saved.replace('data class TrackedRow', 'data struct TrackedRow')
                                    .replace('data class Rows {', 'data struct Rows { public function __destruct() {}'))
    run(launcher, 'check', child_vector, code=1, diagnostic=b'JSON tree decoding cannot defer authored child cleanup')
finally:
    inline_vector_source.write_text(saved)

recursive_source = recursive/'records.phs'
saved = recursive_source.read_text()
try:
    recursive_source.write_text(
        'data struct InlineChild { public string $value; public function __destruct() {} }\n'
        + saved.replace('public ?Link $next = null;', 'public ?Link $next = null; public readonly InlineChild $child;')
    )
    run(launcher, 'check', recursive, code=1, diagnostic=b'recursive JSON decoding does not support inline authored child cleanup')
finally:
    recursive_source.write_text(saved)

schema = decoder/'packet.phs'
saved = schema.read_text()
try:
    schema.write_text(saved.replace('int $limit = 17', 'int $limit = 23'))
    exe = Path(run(launcher, 'build', decoder).decode().strip())
    run(exe, code=1)
    schema.write_text(saved.replace('int $limit = 17', 'float $limit = 23.0'))
    run(launcher, 'check', decoder, code=1, diagnostic=b'No JSON decoder for Packet::$limit (float64)')
finally:
    schema.write_text(saved)
build(decoder, 'debug', [archive])

schema = tree/'records.phs'
saved = schema.read_text()
try:
    schema.write_text(saved.replace('int $value = -17', 'int $value = 23'))
    exe = Path(run(launcher, 'build', tree).decode().strip())
    run(exe, code=1)
finally:
    schema.write_text(saved)
build(tree, 'debug', [archive])


build(owners, 'debug', [archive], owner_success)

schema = recursive/'records.phs'
saved = schema.read_text()
try:
    schema.write_text(saved.replace('int $direction = 17', 'int $direction = 22'))
    exe = Path(run(launcher, 'build', recursive).decode().strip())
    run(exe, code=2)
finally:
    schema.write_text(saved)
build(recursive, 'debug', [archive])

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

if 'json-structural' in original['modules']:
    text_cursor = project('checked-text-and-cursor', {'main.phs': 'record_decode/coexist.phs'}, ('json', 'json-structural'))
    for mode in ('debug', 'release'):
        options = ['--release'] if mode == 'release' else []
        exe = Path(run(launcher, 'build', *options, text_cursor).decode().strip())
        generated = text_cursor/'.scpp'/mode/'compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
        assert not any(manifest.get(k) for k in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
        assert str(archive) in manifest['link_inputs'] and any('/json-structural/' in path for path in manifest['link_inputs'])
        assert run(exe) == b'verified'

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
        run(launcher, 'check', decoder, code=1, diagnostic=b'Packet::decode')
    finally:
        for selection, contents in originals.items():
            selection.write_bytes(contents)
    for mode in ('debug', 'release'):
        build(combined, mode, [archive, document_archive])

if args.prior_flat_stage:
    package = stage/'runtime_2/json-reader'
    previous = args.prior_flat_stage.resolve()/'runtime_2/json-reader'
    selection = package/'module.json'
    current = selection.read_bytes()
    prior = (previous/'module.json').read_bytes()
    prior_pin = json.loads(prior)['publication']
    shutil.copytree(previous/prior_pin, package/prior_pin, dirs_exist_ok=True)
    prior_meta = json.loads((package/prior_pin/'interface.json').read_bytes())
    prior_archive = package/prior_pin/(prior_meta['archives'][0] + '.a')
    try:
        selection.write_bytes(prior)
        for mode in ('debug', 'release'):
            exe, _, _ = build(decoder, mode, [prior_archive, document_archive])
            check_record_modes(exe)
        run(launcher, 'check', tree, code=1, diagnostic=b'Installed Runtime 2 JSON structural reading requires supported')
    finally:
        selection.write_bytes(current)
    build(tree, 'debug', [archive, document_archive])

if args.sanitize:
    sys.path.insert(0, str(here.parent))
    from rollback import compile_probe, run as inject

    providers = sorted((stage/'json-reader-build/library-llvm').glob('*.ll'))
    for subject in (reader, decoder, tree, owners, owner_vectors, recursive, recursive_vector, recursive_delivery, child_cleanup, child_vector):
        shutil.copytree(subject/'.scpp/debug/compiler/generated', subject/'gen')
        probe = subject/'probe'
        probe.mkdir()
        exe = compile_probe(subject, probe, True, providers)
        calls, output = inject(exe, 0)
        owner_subject = subject in (owners, owner_vectors)
        owned_output = {child_cleanup: child_success, child_vector: child_vector_success}
        expected = owned_output.get(subject, owner_success if owner_subject else b'verified')
        assert output == expected and calls > 0
        for nth in range(1, calls + 1):
            _, output = inject(exe, nth)
            if subject == child_cleanup:
                assert b'unexpected catch' not in output and output.count(b'drop:prior first|') <= 1, (nth, output)
            elif subject == child_vector:
                assert output in (b'', b'row:saved|', b'row:retained|row:saved|'), (nth, output)
            elif owner_subject:
                assert output in (b'', b'drop:prior|', b'drop:cursor|drop:prior|'), (nth, output)
            else:
                assert not output, (nth, output)
        print(f'{subject.name}: {calls} allocation denials, zero live allocations')

    shutil.copytree(inline_cleanup/'.scpp/debug/compiler/generated', inline_cleanup/'gen')
    probe = inline_cleanup/'probe-commit'
    probe.mkdir()
    exe = compile_probe(inline_cleanup, probe, True, providers, subject_argument='commit')
    calls, output = inject(exe, 0)
    assert output == inline_committed
    for nth in range(1, calls + 1):
        _, output = inject(exe, nth)
        assert b'unexpected catch' not in output and output.count(b'drop:prior first|') <= 1, (nth, output)
    assert inject(exe, calls) == (calls, inline_denied)
    print(f'{inline_cleanup.name}: {calls} allocation denials, previous parent kept, zero live allocations')

    for subject, mode, code, stdout, diagnostic in (
        (decoder, 'field', 1, b'previous heap-backed record field|-7',
         b'bad.json: byte 55 at $["numbers"][1]: expected signed 64-bit integer spelling\n'),
        (decoder, 'replace', 0, b'replaced', b''),
        (tree, 'field', 1, b'previous heap-backed record field|previous entry|-7',
         b'bad.json: byte 114 at $["entries"][1]["label"]: expected string\n'),
        (owners, 'field', 1, owner_previous, owner_failure),
        (owner_vectors, 'field', 1, owner_previous, owner_vector_failure),
        (child_cleanup, 'cursor', 1, child_previous, child_failure),
        (child_vector, 'cursor', 1, child_vector_previous, child_vector_failure),
    ):
        probe = subject/f'probe-{mode}'
        probe.mkdir()
        exe = compile_probe(subject, probe, True, providers, subject_argument=mode)
        env = dict(os.environ, ASAN_OPTIONS='halt_on_error=1:detect_leaks=1')
        seen = sp.run([exe], cwd=work, env=env, capture_output=True, timeout=15)
        assert (seen.returncode, seen.stdout, seen.stderr[:-16]) == (code, stdout, diagnostic), (mode, seen)
        calls, live = struct.unpack('<qq', seen.stderr[-16:])
        assert calls > 0 and live == 0, (mode, calls, live)
        if mode == 'field':
            assert inject(exe, calls) == (calls, stdout)
        print(f'{subject.name} {mode}: owned diagnostic retired after unwinding')

print('JSON pull reader verified', pin, archive.stem, 'with document publication', document_pin)
