"""Qualify staged boxed bracket compounds and checked rollback."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('indexed_compounds')
SUCCESS = b'6:ab\0cd:3.5|KLR|107:replacement:other|QH|13:2|88|leftright|xyz|D2D1'
EAGER = [
    (0,SUCCESS,b''),
    (1,b'K|false:5',b'boxed_missing_key\n'),
    (1,b'KR|true:null',b'boxed_scalar_kind\n'),
    (1,b'K|true:null',b'boxed_missing_key\n'),
    (1,b'KR|true:null',b'boxed_missing_key\n'),
    (1,b'KF|false:5',b'boxed_scalar_kind\n'),
    (1,b'KZ|false:5',b'division_by_zero\n'),
    (1,b'|false:5',b'shift_count_out_of_range\n'),
    (1,b'|false:5',b'power_negative_exponent\n'),
    (1,b'|false:5',b'modulo_by_zero\n'),
    (1,b'|false:5',b'power_overflow\n'),
    (1,b'|false:b',b'boxed_scalar_kind\n'),
]
COALESCE = [
    (0,b'KFK|7|KR|83true|KKS|64true|D2D1',b''),
    (1,b'K|true',b'boxed_expected_container\n'),
    (1,b'K|9',b'boxed_missing_key\n'),
]


def client(work, name, main, peers):
    project = app(work,name,(FIXTURE/main).read_text(),{},general=True)
    for filename in peers:
        attach(project, filename, (FIXTURE/filename).read_text())
    return project


def compare(sdk, preview, project, oracle, traces):
    oracle.mkdir()
    native = native_program(preview, project, oracle)
    for count, triple in enumerate(traces):
        args = ['x']*count
        result = check.run([native,*args], check=False)
        assert (result.returncode,result.stdout,result.stderr) == triple, result
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle


def audit(sdk, work, name, source, expected, sanitize):
    project = app(work, name, source, {})
    observe(sdk, project, expected)
    probe = work/('audit-'+name)
    probe.mkdir()
    (probe/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    test = check.rollback.compile_probe(probe, probe, sanitize)
    count, output = check.rollback.run(test, 0)
    assert output == expected
    return [check.rollback.run(test, ordinal)[1] for ordinal in range(1, count+1)]


def allocations(sdk, work, sanitize):
    eager = r'''
function suffix():string { echo "R"; return " and a heap-backed suffix"; }
$prior mixed=["group"=>["inside"=>["leaf"=>"the original heap-backed text"]]];
$row=$prior;
$ok=false;
echo "begin|";
try { $row["group"]["inside"]["leaf"].=suffix(); $ok=true; }
finally {
    if (!$ok) echo "|",(string)$row["group"]["inside"]["leaf"],"|",(string)$prior["group"]["inside"]["leaf"];
}
echo "|committed|",(string)$row["group"]["inside"]["leaf"],"|",(string)$prior["group"]["inside"]["leaf"];
'''
    fallback = r'''
function right():string { echo "F"; return "a heap-backed value for a new key"; }
$leaf dynamic=["existing"=>7];
$root dynamic=["group"=>$leaf];
$ok=false;
echo "begin|";
try { $root["group"]["a heap-backed missing key"] ??= right(); $ok=true; }
finally { if (!$ok) echo "|",count($leaf),count($root["group"]),(int)$leaf["existing"]; }
echo "|committed|",count($leaf),count($root["group"]),is_string($leaf["a heap-backed missing key"]);
'''
    words = b'the original heap-backed text'
    preserved = b'begin|R|'+words+b'|'+words
    compounds = audit(sdk,work,'mixed-compound-rollback',eager,
                      b'begin|R|committed|'+words+b' and a heap-backed suffix|'+words,sanitize)
    fallbacks = audit(sdk,work,'dynamic-fallback-rollback',fallback,b'begin|F|committed|22true',sanitize)
    # Copying the success trace for echo is separate and can fail after commit.
    assert compounds.count(preserved)>=6, compounds
    assert fallbacks[-3:] == [b'begin|F|117', b'begin|F|117', b'begin|F|committed|22'], fallbacks
    print(f'{len(compounds)} eager and {len(fallbacks)} fallback allocation denials leave zero live blocks. '
          f'{compounds.count(preserved)} reached eager failures preserve the old text and its alias.', flush=True)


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
    peers = ('peer.phs','peer.cpp','peer.js')
    eager = client(work,'eager-compounds','main.phs',peers)
    coalesce = client(work,'conditional-compounds','coalesce.phs',('peer.phs',))
    compare(sdk,preview,eager,work/'eager-native',EAGER)
    compare(sdk,preview,coalesce,work/'conditional-native',COALESCE)
    print('Fifteen preview traces match detached installed Debug and Release.', flush=True)

    prior = app(work,'prior-compound','$row mixed=[]; $row["leaf"]=1; $row["leaf"]+=1;',{})
    denies(previous,prior,b'Private boxed table compounds require')
    denied = app(work,'append-denial','$row mixed=["group"=>["leaf"=>1]]; $row["group"][]=2;',{})
    denies(sdk,denied,b'Private boxed table append requires a separate provider')
    peer = eager/'peer.cpp'
    original = peer.read_text()
    peer.write_text(original.replace('"right"','"edited"'))
    observe(sdk,eager,SUCCESS.replace(b'leftright',b'leftedited'))
    peer.unlink()
    denies(sdk,eager,b'peer.cpp')
    peer.write_text(original)
    observe(sdk,eager,SUCCESS)
    observe(sdk,client(work,'fresh-eager-compounds','main.phs',peers),SUCCESS)
    print('Warm recovery, prior pins and append denial verified.', flush=True)
    allocations(sdk,work,sanitize)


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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-indexed-compound-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
