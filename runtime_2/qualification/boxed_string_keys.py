"""Qualify Runtime 2 boxed string keys through ordinary detached archives."""
import argparse
import json
import os
from pathlib import Path
import shutil
import tempfile

import boxed_archive
import rollback


PROVIDER = """export function replace_mixed(mixed &$value, const string &$key): mixed {
    $value[$key]=71;
    return $value;
}
export function replace_dynamic(dynamic $value, const string &$key): dynamic {
    $value[$key]=71;
    return $value;
}
"""
PRIOR = b'vk|224456|prior:77|2,4,5,6,|2,4,5,6,|2,4,5,6,'
MIXED = b'vk|224456|2,4,5,6,|2,4,5,6,71,|2,4,5,6,71,|71:6:31:6'
DYNAMIC = b'vk|224456|2,4,5,6,71,|2,4,5,6,71,|2,4,5,6,71,|71:6:31:31'


def program(family):
    return r'''
function key(): string {echo "k";return "0";}
function rhs(): int {echo "v";return 2;}
$base FAMILY=[];
$base[0]=1;
$base[key()]=rhs();
$base[2147483647]=3; $base["2147483647"]=4;
$base["4294967296"]=5; $base["00"]=6;
echo "|",(int)$base["0"],(int)$base[0],(int)$base[2147483647],(int)$base["2147483647"],(int)$base["4294967296"],(int)$base["00"],"|";
$copy FAMILY=$base;
$observer FAMILY=$base;
$returned FAMILY=77;
$target="a long binary\0key that outlives the producer argument";
$completed=false;
try {
    $returned=replace_FAMILY(value:$copy,key:$target);
    $completed=true;
} finally {
    if (!$completed) {
        echo "prior:",(int)$returned,"|";
        foreach ($base as $value) {echo (int)$value,",";} echo "|";
        foreach ($copy as $value) {echo (int)$value,",";} echo "|";
        foreach ($observer as $value) {echo (int)$value,",";}
    }
}
foreach ($base as $value) {echo (int)$value,",";} echo "|";
foreach ($copy as $value) {echo (int)$value,",";} echo "|";
foreach ($returned as $value) {echo (int)$value,",";} echo "|";
$target="released";
echo (int)$returned["a long binary\0key that outlives the producer argument"],":",(int)$observer["00"],":";
$returned["00"]=31;
echo (int)$returned["00"],":";
echo (int)$base["00"];
'''.replace('FAMILY', family)


def publish(sdk, work, name, source, *, dependencies=None):
    provider = work/(name+'-provider')
    provider.mkdir()
    manifest = dict(name=name, kind='library', sources=['ops.phs'])
    if dependencies:
        manifest['dependencies'] = dependencies
    (provider/'module.json').write_text(json.dumps(manifest))
    (provider/'ops.phs').write_text(source)
    published = Path(boxed_archive.run(['php8.5', sdk/'scpp', 'build', provider]).stdout.decode().strip())
    package = Path(shutil.copytree(published, work/(name+'-relocated package')))
    generation = json.loads((package/'module.json').read_text())['publication']
    interface = json.loads((package/generation/'interface.json').read_text())
    archive = package/generation/(interface['archives'][0]+'.a')
    ir = work/(name+'-provider-ir')
    ir.mkdir()
    for member in boxed_archive.run(['ar', 't', archive]).stdout.decode().splitlines():
        name = Path(member).stem+'.ll'
        shutil.copyfile(provider/'.scpp/debug/compiler/generated/library-llvm'/name, ir/name)
    shutil.rmtree(provider)
    return package, archive, interface, sorted(ir.glob('*.ll'))


def app(work, name, source, dependency=None):
    project = work/name
    project.mkdir()
    metadata = dict(name=name, entry='main.phs')
    if dependency:
        package, module = dependency
        metadata['dependencies'] = {module: {'path': str(package)}}
    (project/'module.json').write_text(json.dumps(metadata))
    (project/'main.phs').write_text(source)
    return project


def run(sdk, project, check=True):
    return boxed_archive.run(['php8.5', sdk/'scpp', 'run', project], check=check)


def acquisitions(sdk, work, name, source, expected, sanitize):
    project = app(work, name, source)
    assert run(sdk, project).stdout == expected
    audit = work/(name+'-audit')
    audit.mkdir()
    (audit/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize)
    count, output = rollback.run(probe, 0)
    assert output == expected
    return count


def check(stage, work, sanitize):
    keyed = boxed_archive.catalog(stage, work/'installed-v2', 'private-boxed-string-keys-v2')
    integer = boxed_archive.catalog(stage, work/'installed-v1', 'private-boxed-table-v1')
    package, archive, interface, provider_ir = publish(keyed, work, 'keyed_boxes', PROVIDER)
    legacy_package, _, legacy_interface, _ = publish(integer, work, 'integer_boxes',
        'export function first(mixed $row): int {return (int)$row[7];}')
    assert interface['value_abis'] != legacy_interface['value_abis']
    assert {'replace_mixed', 'replace_dynamic'} == interface['functions'].keys()
    assert {row['abi'] for row in interface['functions'].values()} == {'ordinary-v2'}

    for family, expected in [('mixed', MIXED), ('dynamic', DYNAMIC)]:
        project = app(work, family, program(family), (package, 'keyed_boxes'))
        normal = run(keyed, project)
        assert (normal.stdout, normal.stderr) == (expected, b''), normal
        old = run(integer, project, check=False)
        assert old.returncode and not old.stdout and b'ABI' in old.stderr, old
        assert run(keyed, project).stdout == expected
        generated = project/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        assert manifest['link_inputs'] == [str(archive)]
        product = project/'.scpp/debug/compiler/native/program'
        libraries = boxed_archive.run(['readelf', '-d', product]).stdout
        assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

        audit = work/(family+'-audit')
        audit.mkdir()
        (audit/'gen').symlink_to(generated)
        instrumented = rollback.compile_probe(audit, audit, sanitize, provider_ir)
        env = {**os.environ, 'ASAN_OPTIONS': os.environ.get('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')}
        total, result = rollback.run(instrumented, 0, env)
        assert result == expected, (family, result)
        preserved = 0
        for failure in range(1, total+1):
            _, trace = rollback.run(instrumented, failure, env)
            if trace == PRIOR:
                preserved += 1
        # Owned key, destination rows, plus the detached mixed owner.
        assert preserved == (3 if family == 'mixed' else 2), (family, total, preserved)
        print(f'{family}: detached result and aliases, {total} counted failures, {preserved} preserved aliases and output',
              flush=True)

    legacy = app(work, 'old', '$box mixed=[]; $box[7]=19; echo first($box);', (legacy_package, 'integer_boxes'))
    assert run(integer, legacy).stdout == b'19'
    unsupported = run(keyed, legacy, check=False)
    assert unsupported.returncode and not unsupported.stdout and b'ABI' in unsupported.stderr, unsupported
    assert run(integer, legacy).stdout == b'19'

    boundaries = app(work, 'boundaries', r'''
$box mixed=[]; $box[""]=1; $box["+1"]=2; $box["-1"]=3;
$box["4294967296"]=4; $box["0"]=5; $box["00"]=6; $box["1\0"]=7;
echo (int)$box[""],(int)$box["+1"],(int)$box["-1"],(int)$box["4294967296"],(int)$box[0],(int)$box["00"],(int)$box["1\0"];
$absent=$box["missing"]; echo $absent;
foreach ($box as $value) {echo (int)$value;}
''')
    assert run(keyed, boundaries).stdout == b'1234567null1234567'
    for name in ['2147483648', '4294967295']:
        bad = app(work, 'invalid'+name, f'''
function key(): string {{echo "k";return "{name}";}}
function rhs(): int {{echo "v";return 2;}}
$box mixed=[]; $box[0]=1;
try {{$box[key()]=rhs();}} catch(Exception $e) {{echo "caught";}}
finally {{echo "|",(int)$box[0];}}
''')
        rejected = run(keyed, bad, check=False)
        assert (rejected.returncode, rejected.stdout, rejected.stderr) == (1, b'vk|1', b'packed_integer_key_limit\n'), rejected
    keyed_loop = app(work, 'keyed_loop', '$m mixed=[]; $m["x"]=1; foreach ($m as $key=>$v) {echo (int)$v;}')
    denied = run(keyed, keyed_loop, check=False)
    assert denied.returncode and b'currently supports value-only traversal' in denied.stderr, denied
    initial = '''
$hit="a previously inserted, long owned key";
$miss="another long key which is never inserted";
$box mixed=[]; $box[$hit]=17;
'''
    plain = acquisitions(keyed, work, 'prepared_key', initial+'echo "!";', b'!', sanitize)
    probes = acquisitions(keyed, work, 'probe_only', initial+'''
$missing=$box[$miss];
$box[$hit]=19;
echo (int)$box[$hit],$missing;
''', b'19null', sanitize)
    assert plain == probes and plain > 0, (plain, probes)
    print('borrowed probes and replacement add zero acquisitions', flush=True)
    print('both generations recover, key boundaries and rejected keyed traversal verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-boxed-string-keys-') as name:
        check(args.stage.resolve(), Path(name), args.sanitize)
