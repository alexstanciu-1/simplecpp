"""Check explicit boxed SDK publication through the ordinary installed launcher."""
import argparse
import hashlib
import json
from pathlib import Path
import shutil

import append_check
import check
from public_check import app, denies, install_profile, package_at


PROVIDER = r'''
export function library_mixed(): result<mixed> {
    $value mixed=[0=>"a heap-backed library value"];
    return $value;
}
export function library_dynamic(): result<dynamic> {
    $value dynamic=[0=>"a heap-backed library value"];
    return $value;
}
export function library_failure(): result<mixed> {
    return new Exception("ordinary failure");
}
'''

APPLICATION = r'''
$path string="folder/item.txt";
echo fs_basename($path),"|",implode("/",explode(":","a:b")),"|";
$decoded mixed = json_decode_mixed('["first"]');
$copy=$decoded;
$copy[]="second";
echo json_encode($decoded),"|",json_encode($copy),"|";
$query mixed=["word"=>"x y"];
$edited=$query;
$edited["word"]="q+r";
echo http_build_query($query),"|",http_build_query($edited),"|";
$parsed mixed=[];
parse_str("word=x+y&tail=%2B", $parsed);
echo (string)$parsed["word"],"|",(string)$parsed["tail"],"|";
$input string='{"label":"decoded nominal value"}';
$row Row=read_row($input);
echo $row->label,"|",$row->note;
'''

SCHEMA = r'''
data struct Row { public readonly string $label; public string $note="default note"; }
function read_row(const string &$input): result<Row> { return json_decode_as<Row>($input); }
'''

CONSUMER = r'''
$first mixed=library_mixed();
$copy=$first;
$copy[]="more";
$second dynamic=library_dynamic();
$alias=$second;
$alias[]="shared";
$error Exception;
$ok=true;
take($first,$error,$ok)=library_failure();
if ($ok) return 7;
echo json_encode($first),"|",json_encode($copy),"|",json_encode($second),"|",$error->get_message();
'''

EXPECTED = (b'item.txt|a/b|["first"]|["first","second"]|word=x+y|word=q%2Br|x y|+|'
            b'decoded nominal value|default note',
            b'["a heap-backed library value"]|["a heap-backed library value","more"]|'
            b'["a heap-backed library value","shared"]|ordinary failure')


def run_modes(sdk, projects):
    for options, profile in (([], 'debug'), (['--release'], 'release')):
        for (project, archives), expected in zip(projects, EXPECTED, strict=True):
            result = check.run([sdk/'scpp', 'run', project, *options])
            assert (result.stdout, result.stderr) == (expected, b''), result
            generated = project/f'.scpp/{profile}/compiler/generated'
            links = json.loads((generated/'llvm-manifest.json').read_text())['link_inputs']
            assert set(map(str, archives)) <= set(links), links
            assert not list(generated.rglob('*.cpp')), generated
            binary = project/f'build/{profile}'/project.name
            linked = check.run(['readelf', '-d', binary]).stdout
            assert b'libstdc++' not in linked and b'libc++' not in linked, linked


def qualify(work):
    work.mkdir()
    stage = work/'staging'
    command = ['bash', check.REPO/'runtime_2/stage.sh']
    check.run([*command, stage, '--boxed-sdk'])
    denied = check.run([*command, stage, '--boxed-sdk'], check=False)
    assert denied.returncode and b'Expected a new SDK directory' in denied.stderr, denied

    sdk = work/'relocated sdk'
    stage.rename(sdk)
    catalog = sdk/'runtime_2'
    modules = json.loads((catalog/'module.json').read_text())
    assert modules['modules'] == {'numeric': 'numeric.module.json', 'query': 'query', 'form': 'form',
                                  'json': 'json', 'json-structural': 'json-structural',
                                  'filesystem': 'filesystem', 'fields': 'fields', 'sparse-cursor': 'sparse-cursor'}
    assert modules['defaults'] == ['query', 'form', 'fields']
    trusted = {}
    value_abis = set()
    for name in ('query', 'form', 'json', 'json-structural', 'filesystem', 'fields'):
        manifest, info, archive = package_at(catalog/name)
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
        assert hashlib.sha256((archive.parent/'interface.json').read_bytes()).hexdigest() == manifest['publication']
        trusted[name] = archive
        value_abis.add(info['value_abis']['scalar'])
        print(f'{name} {manifest["publication"]}', flush=True)
    assert len(value_abis) == 1, value_abis

    for name in ('string', 'query', 'query-build', 'form', 'form-build', 'json', 'json-build',
                 'json-structural-build', 'filesystem', 'filesystem-build', 'fields', 'fields-build'):
        shutil.rmtree(sdk/name)
    for publisher in sdk.glob('publish_*.php'):
        publisher.unlink()
    assert not (sdk/'compiler/05_backend/emit_cpp').exists()

    project = app(work, 'multi-module', APPLICATION, {'runtime': {'modules': ['json', 'filesystem']}}, general=True)
    (project/'row.phs').write_text(SCHEMA)
    manifest_file = project/'module.json'
    manifest = json.loads(manifest_file.read_text())
    manifest_file.write_text(json.dumps({**manifest, 'sources': ['main.phs', 'row.phs']}))
    package, archive, interface, _ = check.boxed_string_keys.publish(sdk, work, 'boxed-sdk-library', PROVIDER)
    assert 'boxed-table-archive-v1' in interface['services'] and interface['value_abis']['scalar'] in value_abis
    consumer = app(work, 'detached-library-consumer', CONSUMER, {
        'runtime': {'modules': ['json']}, 'boxed-sdk-library': {'path': str(package)},
    }, general=True)
    archives = [archive.parent/(digest+'.a') for digest in interface['archives']]
    projects = [(project, list(trusted.values())), (consumer, [*archives, trusted['json']])]
    run_modes(sdk, projects)
    print(f'ordinary boxed library {archive.parent.name}', flush=True)

    for name, profile in [('stock', None), ('v4', 'private-boxed-json-proof-v1'),
                          ('v5', 'private-boxed-materialized-proof-v1')]:
        prior = work/name
        check.run([*command, prior])
        install_profile(prior, profile)
        manifest, interface, _ = package_at(prior/'runtime_2/json')
        assert interface['value_abis']['scalar'] not in value_abis
        denied = check.run([prior/'scpp', 'build', consumer], check=False)
        assert denied.returncode and b'Incompatible canonical value ABI' in denied.stderr, denied
        source = 'echo json_encode("earlier");'
        expected = b'"earlier"'
        if profile is not None:
            source = r'''$value mixed=json_decode_mixed('["earlier"]'); echo json_encode($value);'''
            expected = b'["earlier"]'
        control = app(work, name+'-control', source, general=True)
        assert check.run([prior/'scpp', 'run', control]).stdout == expected
        print(f'{name} json {manifest["publication"]}', flush=True)

    denies(sdk, app(work, 'no-runtime-json', 'json_decode_mixed("null");', {}, general=True),
           b'Unknown function: json_decode_mixed')
    denies(sdk, app(work, 'no-runtime-filesystem', 'fs_basename("file");', {}, general=True),
           b'Unknown function: fs_basename')
    json_manifest = catalog/'json/module.json'
    original = json_manifest.read_bytes()
    try:
        json_manifest.write_text(json.dumps({**json.loads(original), 'publication': '0'*64}))
        denies(sdk, project, b'Stale library interface')
    finally:
        json_manifest.write_bytes(original)
    run_modes(sdk, projects)
    print('Detached source and ordinary library consumers pass Debug and Release, including warm recovery.', flush=True)

    append = append_check.client(work, 'installed-append')
    for options in ([], ['--release']):
        for count, expected in enumerate(append_check.TRACES):
            result = check.run([sdk/'scpp', 'run', append, *options, '--', *(['x']*count)], check=False)
            assert (result.returncode, result.stdout, result.stderr) == expected, result
    print('All six recorded native append traces match the installed packed-history SDK in both modes.', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('work', type=Path)
    qualify(parser.parse_args().work.resolve())
