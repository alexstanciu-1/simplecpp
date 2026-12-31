"""Qualify installed opt-in PHP boxed keyed literals against native preview."""
import argparse
import json
from pathlib import Path
import shutil
import struct
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, JSON, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('keyed')
SUCCESS = (
    b'1234|{"late":1,"01":2,"0":3,"a\\u0000b":4}|slate:1;s01:2;i0:3;sa\0b:4;|{"1":2,"0":3}|[1,2]|'
    b'{"2147483647":4,"02147483648":5}|{"late":"text","early":{"nested":8}}|'
    b'{"first":true,"second":null,"nested":{"heap":"heap-backed keyed nested text"}}|'
    b'M{"snapshot":{"kept":"a heap-backed value captured by the first entry"},"trigger":7,"new":{"changed":6}}|[]|[]'
)
DUPLICATE = b'duplicate_initializer_key\n'
RANGE = b'packed_integer_key_limit\n'


def allocation_probe(sdk, work, name, source, expected, sanitize):
    project = app(work, name, source, {})
    if expected[0]==0:
        observe(sdk, project, expected[1])
    else:
        result = check.run([sdk/'scpp','run',project], check=False)
        assert (result.returncode,result.stdout,result.stderr) == expected, result
    probe = work/('audit-'+name)
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    return check.rollback.compile_probe(probe, probe, sanitize)


def allocations(sdk, work, sanitize):
    base = r'''
function number(int $value):int { echo $value; return $value; }
$prior mixed=9;
$ok=false;
echo "begin|";
try {
    $prior=["first heap-backed boxed key"=>"first heap-backed staged boxed value",
            SECOND=>number(2),"later heap-backed key"=>number(3)];
    $ok=true;
} finally { if (!$ok) echo "|",(int)$prior; }
echo "|",(int)$prior["second"];
'''
    inserted = allocation_probe(sdk, work, 'inserted', base.replace('SECOND','"second"'),
                                (0,b'begin|23|2',b''), sanitize)
    count, output = check.rollback.run(inserted, 0)
    assert count>2 and output==b'begin|23|2'
    denied = [check.rollback.run(inserted, ordinal)[1] for ordinal in range(1, count+1)]
    assert denied[0]==b'begin||9' and denied[-1]==b'begin|23|9'
    assert all(value in (b'begin||9', b'begin|23|9') for value in denied), denied
    duplicate = allocation_probe(sdk, work, 'duplicate', base.replace('SECOND','"first heap-backed boxed key"'),
                                 (1,b'begin|23|9',DUPLICATE), sanitize)
    result = check.run([duplicate], check=False)
    assert result.stderr[:-16] == DUPLICATE and result.returncode==1 and result.stdout==b'begin|23|9', result
    attempted, live = struct.unpack('<qq',result.stderr[-16:])
    assert attempted>2 and live==0, (attempted,live)
    for ordinal in range(1, attempted+1):
        _, output = check.rollback.run(duplicate, ordinal)
        assert output in (b'begin||9',b'begin|23|9'), output
    print(f'{count} success-path and {attempted} duplicate-path injected failures preserve the old value and leave zero live blocks. '
          'Ordinary duplicate rollback releases every staged owner.', flush=True)


def computed_keys(sdk, work):
    # The value replaces the source of the last key before the table is built.
    source = """
function integer_key():int { echo "I"; return 7; }
function string_key():string { echo "S"; return "q"; }
function value():int { echo "V"; return 3; }
$name="first";
$a mixed=[string_key()=>value(),integer_key()=>5,$name=>($name="other")];
echo (int)$a["q"],(int)$a[7],":",(string)$a["first"],":",$name;
"""
    project = app(work, 'computed-key', source, {})
    observe(sdk, project, b'SVI35:other:other')
    bad = app(work, 'invalid-key', 'function key():bool { return false; } $value mixed=[key()=>2];', {})
    denies(sdk, bad, b'Private boxed table indexing requires a PHP-flavor integer or string key')


def qualify(preview, work, sanitize):
    stage, previous = work/'stage', work/'prior-v4'
    for sdk, profile in ((stage, PROFILE), (previous, EARLIER)):
        check.run(['bash', ROOT/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    for sdk, pin in (
        (stage, 'e25ae53db7d2ac7f36809e8afe9ef3997fe0c5b39dd38dec9b14f91ace3e7aba'),
        (previous, '6f2b932688f39ccbc91439624c5c281e529a320a2b966e10fc8aa0028680d2fc'),
    ):
        manifest, _, archive = package_at(sdk/'runtime_2/json')
        assert manifest['publication'] == pin and archive.is_file(), manifest
    sdk = work/'relocated sdk'
    stage.rename(sdk)
    for source in ('json-build', 'json'):
        shutil.rmtree(sdk/source)

    main = (FIXTURE/'main.phs').read_text()
    peer = (FIXTURE/'peer.phs').read_text()
    project = app(work, 'keyed-box-client', main, JSON, general=True)
    attach(project, 'peer.phs', peer)
    oracle = native_program(preview, project, work)
    expected = [(0,SUCCESS,b''), (1,b'123|98',DUPLICATE), (1,b'123|98',DUPLICATE),
                (1,b'12|98',RANGE), (1,b'12|98',RANGE), (1,b'1F|98',b'boxed_scalar_kind\n'),
                (1,b'23|98',RANGE), (1,b'12|98',RANGE)]
    for count, triple in enumerate(expected):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == triple, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    archive = package_at(sdk/'runtime_2/json')[2]
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert bundle['link_inputs'] == [str(archive)], bundle
        assert not any(bundle[key] for key in ('native_sources','helper_calls','support_sources','bindings')), bundle
    print('Eight exact native traces match detached installed Debug and Release.', flush=True)

    denies(previous, project, b'Private boxed table literals require an empty PHP-flavor collection')
    computed_keys(sdk, work)
    cxx_js = app(work, 'positional-control', 'from_cpp(); from_js();', {})
    attach(cxx_js,'peer.cpp','void from_cpp() { mixed value=[1,2]; echo (int)value[1]; }')
    attach(cxx_js,'peer.js','function from_js():void { let value=[3,4]; echo (int)value[1]; }')
    observe(sdk, cxx_js, b'24')
    edit = project/'peer.phs'
    edit.write_text(peer.replace('"changed"=>6','"edited"=>6'))
    observe(sdk, project, SUCCESS.replace(b'"changed":6',b'"edited":6'))
    edit.unlink()
    denies(sdk, project, b'peer.phs')
    edit.write_text(peer)
    observe(sdk, project, SUCCESS)
    fresh = app(work, 'fresh-keyed-client', main, JSON, general=True)
    attach(fresh, 'peer.phs', peer)
    observe(sdk, fresh, SUCCESS)
    print('Warm recovery, prior pins and C++/JS positional controls verified.', flush=True)
    allocations(sdk, work, sanitize)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-keyed-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
