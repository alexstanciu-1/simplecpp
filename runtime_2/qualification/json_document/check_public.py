"""Qualify the installed document and node API in a disposable JSON SDK stage."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess as sp
import sys

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--native-casts', type=Path)
parser.add_argument('--native-reference', type=Path)
parser.add_argument('--native-standard', type=Path)
parser.add_argument('--native-inline-default', type=Path)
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


def project(name, units):
    app = work/name
    app.mkdir()
    for target, source in units.items():
        shutil.copyfile(here/source, app/target)
    (app/'module.json').write_text(json.dumps({
        'name':name, 'general_api':True, 'sources':list(units),
        'dependencies':{'runtime':{'modules':['json']}},
    }))
    return app


app = project('json_document_check', {'main.phs':'document_public_main.phs', 'owner.phs':'document_public_owner.phs'})
casts = project('json_document_casts', {'main.phs':'document_casts.phs'})
elements = project('json_document_elements', {'main.phs':'document_elements.phs'})
reference = project('json_document_reference', {
    'main.phs':'document_reference_main.phs', 'helpers.phs':'document_reference_helpers.phs',
})
standard = project('json_documents_standard', {
    'main.phs': here.parents[2]/'compiler/tests/compiler_capabilities/standard_collections/json_documents.phs',
})
inline_default = project('json_node_inline_default', {'main.phs':'document_inline_default.phs'})
catalog = stage/'runtime_2/module.json'
original = json.loads(catalog.read_bytes())
assert 'json' in original['modules'] and 'json-document' not in original['modules']
run(launcher, 'check', app, code=1, diagnostic=b'json_node')
pin = run('php8.5', stage/'publish_json_document.php').decode().strip()
assert json.loads(catalog.read_bytes()) == original | {'modules': original['modules'] | {'json-document': 'json-document'}}
package = stage/'runtime_2/json-document'
interface = package/pin/'interface.json'
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
meta = json.loads(interface.read_bytes())
assert len(meta['functions']) == 13 and set(meta['records']) == {'json_document', 'json_node', 'json_parse_error'}
assert len(meta['archives']) == 1
archive = package/pin/(meta['archives'][0] + '.a')
if args.native:
    assert run(args.native.resolve()) == b'verified'


def check_casts(exe):
    assert run(exe) == b'73|1'
    for mode, stdout in (('node', b'73|73|2'), ('document', b'73|73|1|duplicate_key')):
        seen = sp.run([exe, mode], cwd=work, capture_output=True, timeout=15)
        assert (seen.returncode, seen.stdout, seen.stderr) == (1, stdout, b'carrier_no_value\n'), seen


if args.native_casts:
    check_casts(args.native_casts.resolve())
reference_output = b'73|duplicate_key|8'
if args.native_reference:
    assert run(args.native_reference.resolve()) == reference_output


def check_standard(exe):
    assert run(exe) == b'42|duplicate_key'
    assert run(exe, 'valid') == b'42'


if args.native_standard:
    check_standard(args.native_standard.resolve())
if args.native_inline_default:
    assert run(args.native_inline_default.resolve()) == b'47'


def build(mode, project=app):
    options = ['--release'] if mode == 'release' else []
    exe = Path(run(launcher, 'build', *options, project).decode().strip())
    generated = project/'.scpp'/mode/'compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['format'] == 'scpp-llvm-text-v1', manifest
    assert not any(manifest.get(k) for k in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    assert str(archive) in manifest['link_inputs'] and len(manifest['link_inputs']) == 2, manifest
    ir = '\n'.join((generated/name).read_text() for name in manifest['sources'].values())
    assert '%r_json_document = type { ptr }' in ir and '%r_json_node = type { ptr, i64 }' in ir
    assert '%r_json_parse_error = type { [3 x i64], i64, [3 x i64] }' in ir
    if project == app:
        assert all('@' + role['symbol'] in ir for role in meta['functions'].values())
    linked = run('readelf', '-d', exe)
    assert b'[libc.so.6]' in linked and b'libc++' not in linked and b'libstdc++' not in linked
    return exe


sources = [stage/'json', stage/'json-document-build/source']
detached = work/'detached'
detached.mkdir()
try:
    for source in sources:
        source.rename(detached/source.name)
    for mode in ('debug', 'release'):
        assert run(build(mode)) == b'verified'
        check_casts(build(mode, casts))
        assert run(build(mode, elements)) == b'73|41|2|0'
        assert run(build(mode, reference)) == reference_output
        check_standard(build(mode, standard))
        assert run(build(mode, inline_default)) == b'47'
    saved = archive.read_bytes()
    try:
        archive.write_bytes(b'damaged archive')
        run(launcher, 'build', app, code=1, diagnostic=b'runtime-json-document')
    finally:
        archive.write_bytes(saved)
    assert run(build('debug')) == b'verified'
finally:
    for source in sources:
        moved = detached/source.name
        if moved.exists():
            moved.rename(source)

lookalike = work/'lookalike'
lookalike.mkdir()
(lookalike/'module.json').write_bytes((reference/'module.json').read_bytes())
(lookalike/'main.phs').write_text('''namespace Other;
data struct json_parse_error {
    public readonly string $category;
    public readonly int $byte_offset;
    public readonly string $message;
}
function clear(?json_parse_error &$value): void { $value = null; }
''')
(lookalike/'helpers.phs').write_text('function ignore(): void {}')
run(launcher, 'check', lookalike, code=1, diagnostic=b'Nullable records require a synchronous by-value parameter')

if args.sanitize:
    sys.path.insert(0, str(here.parent))
    from rollback import compile_probe, run as inject

    subject = work/'rollback'
    subject.mkdir()
    shutil.copyfile(here/'document_public_rollback.phs', subject/'main.phs')
    (subject/'module.json').write_text(json.dumps({
        'name': 'json_document_rollback', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    run(launcher, 'build', subject)
    shutil.copytree(subject/'.scpp/debug/compiler/generated', subject/'gen')
    probe = subject/'probe'
    probe.mkdir()
    providers = sorted((stage/'json-document-build/library-llvm').glob('*.ll'))
    exe = compile_probe(subject, probe, True, providers)
    calls, success = inject(exe, 0)
    assert success == b'1|a long replacement key', success
    preserved = 0
    for nth in range(1, calls + 1):
        _, output = inject(exe, nth)
        assert output in (b'', b'1|retained heap-backed member name'), (nth, output)
        preserved += bool(output)
    assert 0 < preserved < calls
    print(f'{calls} denials, {preserved} preserved the prior document, zero live allocations')

print(f'JSON documents verified, publication {pin}, archive {archive.stem}')
