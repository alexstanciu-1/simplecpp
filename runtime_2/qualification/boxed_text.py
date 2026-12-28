"""Qualify owned boxed text and typed key traversal through detached Runtime 2 archives."""
import argparse
import json
import os
from pathlib import Path
import tempfile

import boxed_archive
import boxed_string_keys
import rollback


PROVIDER = r'''
export function put_mixed(mixed &$row, const string &$value): mixed {
    $key="new\0an archive-owned key";
    $row[$key]=$value;
    return $row[$key];
}
export function put_dynamic(dynamic $row, const string &$value): dynamic {
    $key="new\0an archive-owned key";
    $row[$key]=$value;
    return $row[$key];
}
export function snapshot_mixed(mixed $row): mixed {
    foreach ($row as $key=>$value) {if (is_string($key) && (string)$key !== "00") return $key;}
    return null;
}
export function snapshot_dynamic(dynamic $row): mixed {
    foreach ($row as $key=>$value) {if (is_string($key) && (string)$key !== "00") return $key;}
    return null;
}
'''
BINARY_KEY = b'key\0a long binary key'
ORIGINAL = b'alpha\0a long original string'
INSERTED = b'beta\0a long archive string'
PRIOR = b'prior:prior|' + ORIGINAL + b':' + ORIGINAL + b':absent'
ROWS = b'I:0=zero;S:00=;S:' + BINARY_KEY + b'=' + ORIGINAL + b';S:-1=signed;'
NEW_ROW = b'S:new\0an archive-owned key=' + INSERTED + b';'
TAIL = b'|' + BINARY_KEY + b'|' + INSERTED + b'|X' + INSERTED[1:]
EXPECTED = {'mixed': ROWS + b'|' + ROWS + NEW_ROW + TAIL,
            'dynamic': ROWS + NEW_ROW + b'|' + ROWS + NEW_ROW + TAIL}


def source(family):
    return r'''
$base FAMILY=[];
$base["0"]="initial";
$base[0]="zero";
$base["00"]="";
$base["key\0a long binary key"]="alpha\0a long original string";
$base["-1"]="signed";
$copy FAMILY=$base;
$key_box=snapshot_FAMILY($base);
$incoming="beta\0a long archive string";
$returned FAMILY="prior";
$finished=false;
try {
    $returned=put_FAMILY(value:$incoming,row:$copy);
    $finished=true;
} finally {
    if (!$finished) {
        echo "prior:",(string)$returned,"|",(string)$base["key\0a long binary key"],":",(string)$copy["key\0a long binary key"];
        if (!is_string($copy["new\0an archive-owned key"])) echo ":absent";
    }
}
foreach ($base as $key=>$value) {
    if (is_int($key)) {echo "I:";} elseif (is_string($key)) {echo "S:";} else {echo "unexpected:";}
    echo (string)$key,"=",(string)$value,";";
}
echo "|";
foreach ($copy as $key=>$value) {
    if (is_int($key)) {echo "I:";} elseif (is_string($key)) {echo "S:";} else {echo "unexpected:";}
    echo (string)$key,"=",(string)$value,";";
}
$base=[];
$copy=[];
$incoming="changed";
$cast=(string)$returned;
$cast[0]=(byte)88;
echo "|",(string)$key_box,"|",(string)$returned,"|",$cast;
'''.replace('FAMILY',family)


def check(stage, work, sanitize):
    sdk = boxed_archive.catalog(stage, work/'installed-v3', 'private-boxed-text-v3')
    prior = boxed_archive.catalog(stage, work/'installed-v2', 'private-boxed-string-keys-v2')
    package, archive, interface, provider_ir = boxed_string_keys.publish(sdk, work, 'text_boxes', PROVIDER)
    assert {row['abi'] for row in interface['functions'].values()} == {'ordinary-v2'}
    assert 'boxed-table-archive-v1' in interface['services']
    env = {**os.environ, 'ASAN_OPTIONS': os.environ.get('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')}
    run = boxed_string_keys.run
    app = boxed_string_keys.app
    for family, expected in EXPECTED.items():
        project = app(work, family, source(family), (package, 'text_boxes'))
        normal = run(sdk, project)
        assert (normal.stdout, normal.stderr) == (expected, b''), normal
        rejected = run(prior, project, check=False)
        assert rejected.returncode and b'canonical value ABI' in rejected.stderr, rejected
        assert run(sdk, project).stdout == expected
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
        total, result = rollback.run(instrumented, 0, env)
        assert result == expected, (family, result)
        preserved = 0
        for failure in range(1, total+1):
            _, trace = rollback.run(instrumented, failure, env)
            if trace == PRIOR:
                preserved += 1
        assert preserved == (7 if family == 'mixed' else 6), (family, total, preserved)
        print(f'{family}: {total} counted failures, {preserved} preserve prior archive result and aliases', flush=True)

    old_package, _, old_interface, _ = boxed_string_keys.publish(prior, work, 'prior_boxes',
        'export function first(mixed $row): int {return (int)$row["k"]; }')
    assert interface['value_abis'] != old_interface['value_abis']
    old = app(work, 'old', '$box mixed=[]; $box["k"]=7; echo first($box);', (old_package, 'prior_boxes'))
    assert run(prior, old).stdout == b'7'
    rejected = run(sdk, old, check=False)
    assert rejected.returncode and b'canonical value ABI' in rejected.stderr, rejected
    assert run(prior, old).stdout == b'7'

    initial = r'''
$box mixed=[]; $box["long\0key that outlives the table"]="owner data"; $box[0]="number key";
'''
    plain = boxed_string_keys.acquisitions(sdk, work, 'ready', initial+'echo "!";', b'!', sanitize)
    observed = boxed_string_keys.acquisitions(sdk, work, 'key_snapshot', initial+'''
$saved mixed=null;
foreach ($box as $key=>$value) {
    if (is_string($key)) $saved=$key;
}
$box=null;
if (is_string($saved)) echo "!";
''', b'!', sanitize)
    assert plain == observed and plain > 0, (plain, observed)
    extraction = app(work, 'extraction', r'''
$source mixed="a long boxed string to copy into an existing string destination";
$destination="prior";
$ready=false;
try {$destination=(string)$source; $ready=true;}
finally {if (!$ready) echo $destination;}
echo $destination;
''')
    wanted = b'a long boxed string to copy into an existing string destination'
    assert run(sdk, extraction).stdout == wanted
    audit = work/'extraction-audit'
    audit.mkdir()
    (audit/'gen').symlink_to(extraction/'.scpp/debug/compiler/generated')
    probe = rollback.compile_probe(audit, audit, sanitize)
    count, output = rollback.run(probe, 0, env)
    assert output == wanted
    assert [rollback.run(probe, index, env)[1] for index in range(1, count+1)].count(b'prior') == 1
    print(f'checked string extraction: {count} counted failures, 1 preserves the destination', flush=True)

    for name, operation, error in [
            ('wrong_cast', 'echo (int)$box;', b'boxed_scalar_kind'),
            ('wrong_index', 'echo (string)$box["key"];', b'boxed_expected_container')]:
        misuse = app(work, name, '$box mixed="owned text"; try {' + operation + '} finally {echo "finally";}')
        denied = run(sdk, misuse, check=False)
        assert (denied.returncode, denied.stdout, denied.stderr) == (1, b'finally', error+b'\n'), denied
    print('key traversal retains the existing owner without allocation; incompatible box uses remain checked', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-boxed-text-') as name:
        check(args.stage.resolve(), Path(name), args.sanitize)
