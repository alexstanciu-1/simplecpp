"""Qualify PHP positional lists and typed vector exports in the packed-history SDK."""
import argparse
import json
from pathlib import Path
import shutil

from append_check import audit
import check
from public_check import app, denies, install_profile, observe, package_at
from removal_check import native_program


FIXTURE = Path(__file__).with_name('vector_lists')
GRANT = {'runtime': {'modules': ['json']}}
EXPECTED = (b'LR|2|1|3|[1,"a heap-backed item\\u0000ending",false,null,[1,2]]|LXcancel:3:5|'
            b'[-7,9223372036854775807]|["a heap-backed original value","changed through alias"]|changed in source|'
            b'[true,false]|[1.25,-2.5]|[]|V["returned heap-backed vector item","binary\\u0000leaf"]|'
            b'["returned heap-backed vector item","binary\\u0000leaf",7]|[91,9223372036854775807]')

ROLLBACK = r'''
$target mixed=37;
$ok=false;
echo "begin|";
try { $target=CANDIDATE; $ok=true; }
finally { if (!$ok) echo "prior:",(int)$target; }
echo count($target);
'''


def project(work, name):
    root = work/name
    shutil.copytree(FIXTURE, root)
    (root/'module.json').write_text(json.dumps(dict(name=name, entry='main.phs', general_api=True,
        sources=['main.phs', 'peer.phs', 'peer.cpp', 'peer.js'], dependencies=GRANT)))
    return root


def qualification(preview, work, sanitize):
    work.mkdir()
    stage = ['bash', check.REPO/'runtime_2/stage.sh']
    install = work/'staging'
    check.run([*stage, install, '--boxed-sdk'])
    sdk = work/'relocated sdk'
    install.rename(sdk)
    baseline = project(work, 'list-consumer')
    reference = check.run([native_program(preview, baseline, work)])
    assert (reference.stdout, reference.stderr) == (EXPECTED, b''), reference
    package = sdk/'runtime_2/json'
    archive = package_at(package)[2]
    for options, mode in (([], 'debug'), (['--release'], 'release')):
        result = check.run([sdk/'scpp', 'run', baseline, *options])
        assert (result.stdout, result.stderr) == (reference.stdout, reference.stderr), result
        bundle = json.loads((baseline/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert str(archive) in bundle['link_inputs'], bundle
        assert not any(bundle[k] for k in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), bundle

    for filename, old, updated, before, after in (
        ('peer.phs', 'returned heap-backed vector item', 'updated heap-backed vector item',
         b'returned heap-backed vector item', b'updated heap-backed vector item'),
        ('peer.cpp', 'return (mixed)values;', 'values[0]=29; return (mixed)values;', b'[91,', b'[29,'),
        ('peer.js', 'return (dynamic)values;', 'values[0]="changed in JS"; return (dynamic)values;',
         b'["a heap-backed original value","changed through alias"]', b'["changed in JS","changed through alias"]'),
    ):
        peer = baseline/filename
        original = peer.read_text()
        peer.write_text(original.replace(old, updated))
        observe(sdk, baseline, EXPECTED.replace(before, after))
        peer.unlink()
        denies(sdk, baseline, filename.encode())
        peer.write_text(original)
        observe(sdk, baseline, EXPECTED)
    observe(sdk, project(work, 'fresh-list-consumer'), EXPECTED)

    implicit = '$items vector<int>=[1]; $box mixed=$items;'
    denies(sdk, app(work, 'implicit-vector', implicit, {}), b'Unsupported boxing into mixed')
    bad = '$items vector<int16>=[]; $box mixed=(mixed)$items;'
    denies(sdk, app(work, 'narrow-vector', bad, {'runtime': {'modules': ['numeric']}}),
           b'Cannot export element type int16 to mixed')
    record_vector = app(work, 'record-vector', '''
data struct Item { public int $id; }
$item Item = {id: 17};
$items vector<Item> = [$item];
$box mixed = (mixed)$items;
$items->clear();
echo count($box), ":", (int)$box[0]["id"];
''', {})
    for options in ([], ['--release']):
        result = check.run([sdk/'scpp', 'run', record_vector, *options])
        assert (result.stdout, result.stderr) == (b'1:17', b''), result
    for name, profile in [('v4', 'private-boxed-json-proof-v1'), ('v5', 'private-boxed-materialized-proof-v1')]:
        prior = work/name
        check.run([*stage, prior])
        install_profile(prior, profile)
        print(f'{name} JSON {package_at(prior/"runtime_2/json")[0]["publication"]}', flush=True)
        denies(prior, app(work, name+'-literal', '$box mixed=[1];', {}), b'Private boxed table literals require')
        denies(prior, app(work, name+'-cast', '$items vector<int>=[1]; $box mixed=(mixed)$items;', {}),
               b'Unsupported boxing into mixed')

    vector = r'''
function effect(): vector<string> {
    echo "source|";
    $items vector<string>=["a heap-backed first vector item","a heap-backed second vector item", "last"];
    return $items;
}
'''
    literal = r'''
function item(string $label): string { echo $label,"|"; return "heap-backed temporary item ".$label; }
'''
    vector_outputs = audit(sdk, work, 'vector-rollback', vector+ROLLBACK.replace('CANDIDATE', '(mixed)effect()'),
                           b'begin|source|3', sanitize)
    dynamic_outputs = audit(sdk, work, 'dynamic-vector-rollback',
                            vector+ROLLBACK.replace('target mixed', 'target dynamic').replace('CANDIDATE', '(dynamic)effect()'),
                            b'begin|source|3', sanitize)
    literal_outputs = audit(sdk, work, 'literal-rollback', literal+ROLLBACK.replace('CANDIDATE', '[item("one"),item("two")]'),
                            b'begin|one|two|2', sanitize)
    assert vector_outputs and all(trace == b'begin|source|prior:37' for trace in vector_outputs), vector_outputs
    assert dynamic_outputs and all(trace == b'begin|source|prior:37' for trace in dynamic_outputs), dynamic_outputs
    assert literal_outputs and all(trace.endswith(b'|prior:37') for trace in literal_outputs), literal_outputs
    assert b'begin|one|prior:37' in literal_outputs and b'begin|one|two|prior:37' in literal_outputs, literal_outputs
    print('Native preview matches packed-history Debug/Release and warm/fresh recovery.', flush=True)
    print(f'{len(vector_outputs)} mixed vector, {len(dynamic_outputs)} dynamic vector and {len(literal_outputs)} literal allocation denials preserve the prior destination.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    qualification(args.preview.resolve(), args.work.resolve(), args.sanitize)
