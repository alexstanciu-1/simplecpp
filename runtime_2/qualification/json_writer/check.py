"""Qualify installed field-derived JSON encoding against native preview."""
import argparse
import json
from pathlib import Path
import shutil
import subprocess as sp
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from rollback import compile_probe, run as inject


def run(*arguments):
    result = sp.run(arguments, capture_output=True, timeout=20)
    assert result.returncode == 0 and not result.stderr, (arguments, result)
    return result.stdout


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='disposable staged SDK with scalar JSON installed')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path)
parser.add_argument('--sanitize', action='store_true')
args = parser.parse_args()
stage, work, native = (getattr(args, name).resolve() for name in ('stage', 'work', 'native'))
work.mkdir()
app = work/'records'
shutil.copytree(HERE/'record_encode', app)
manifest = app/'module.json'
manifest.write_text(json.dumps({
    'name': 'record_encode', 'general_api': True, 'sources': ['main.phs', 'records.phs'],
    'dependencies': {'runtime': {'modules': ['json']}},
}))
expected = run(native)
report, chain, cycle, overflow, absent = expected.splitlines()
fields = json.loads(report)
assert fields['left'] == fields['right'] and fields['missing'] is None
assert fields['points'][0]['name'] == 'a\0b\x1b' and fields['bits'] == [False, True]
assert json.loads(chain)['next']['next'] is None
assert cycle == b'json_encode: circular record reference' and overflow == b'json_encode: non-finite float is not supported'
assert absent == b'null'

package = stage/'runtime_2/json'
pin = json.loads((package/'module.json').read_bytes())['publication']
interface = json.loads((package/pin/'interface.json').read_bytes())
archive = str(package/pin/(interface['archives'][0]+'.a'))
expected_links = {archive}
catalog = stage/'runtime_2'
for name in json.loads((catalog/'module.json').read_bytes()).get('defaults', []):
    dependency = catalog/name
    selection = json.loads((dependency/'module.json').read_bytes())['publication']
    generation = dependency/selection
    info = json.loads((generation/'interface.json').read_bytes())
    expected_links.update(str(generation/(digest+'.a')) for digest in info['archives'])
source = stage/'json'
detached = work/'publisher source'
source.rename(detached)
try:
    for mode in ('debug', 'release'):
        options = ('--release',) if mode == 'release' else ()
        program = Path(run(stage/'scpp', 'build', *options, app).decode().strip())
        assert run(program) == expected
        generated = app/'.scpp'/mode/'compiler/generated'
        data = json.loads((generated/'llvm-manifest.json').read_bytes())
        assert data['format'] == 'scpp-llvm-text-v1' and set(data['link_inputs']) == expected_links
        assert not any(data.get(key) for key in ('native_sources', 'support_sources', 'helper_calls', 'bindings'))
        ir = '\n'.join((generated/name).read_text() for name in data['sources'].values())
        assert 'define internal i64 @fn_Q_json_encode_' in ir
        assert b'[libc.so.6]' in run('readelf', '-d', program)
        linked = run('readelf', '-d', program)
        assert b'libc++' not in linked and b'libstdc++' not in linked

    producer = work/'encoder-producer'
    producer.mkdir()
    (producer/'module.json').write_text(json.dumps({
        'name': 'encoder-producer', 'kind': 'library', 'sources': ['encode.phs'],
        'dependencies': {'runtime': {'modules': ['json']}},
    }))
    (producer/'encode.phs').write_text('''
data struct Encoded { public readonly int $value; }
export function encode_library_row(int $value): result<string> {
    $row Encoded = {value: $value};
    return json_encode($row);
}
''')
    publication = Path(run(stage/'scpp', 'build', producer).decode().strip())
    artifact = work/'detached encoder'
    shutil.copytree(publication, artifact)
    shutil.rmtree(producer)
    consumer = work/'encoder-consumer'
    consumer.mkdir()
    (consumer/'module.json').write_text(json.dumps({
        'name': 'encoder-consumer', 'general_api': True, 'sources': ['main.phs'],
        'dependencies': {'runtime': {'modules': ['json']}, 'encoder-producer': {'path': str(artifact)}},
    }))
    (consumer/'main.phs').write_text('echo encode_library_row(-45);')
    for options in ((), ('--release',)):
        assert run(stage/'scpp', 'run', consumer, *options) == b'{"value":-45}'
finally:
    detached.rename(source)

peer = app/'records.phs'
saved = peer.read_text()
try:
    peer.write_text(saved.replace('public readonly int $id;', 'public readonly int $number;', 1))
    main = app/'main.phs'
    original = main.read_text()
    try:
        main.write_text(original.replace('{id: 23,', '{number: 23,', 1))
        output = run(stage/'scpp', 'run', app)
        assert output == expected.replace(b'"id":23', b'"number":23')
    finally:
        main.write_text(original)
finally:
    peer.write_text(saved)
assert run(stage/'scpp', 'run', app) == expected

if args.sanitize:
    shutil.copytree(app/'.scpp/debug/compiler/generated', app/'gen')
    probe = work/'probe'
    probe.mkdir()
    providers = sorted((stage/'json-build/library-llvm').glob('*.ll'))
    exe = compile_probe(app, probe, True, providers)
    calls, output = inject(exe, 0)
    assert output == expected and calls > 0
    for ordinal in range(1, calls + 1):
        _, output = inject(exe, ordinal)
        assert expected.startswith(output), (ordinal, output)
    print(f'{calls} allocation denials left zero live blocks')
print('Installed structural JSON encoding verified with scalar publisher', pin)
