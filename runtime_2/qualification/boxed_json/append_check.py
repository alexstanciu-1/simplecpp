"""Qualify staged boxed append through locals and retained instance fields."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, JSON, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('append')
MAIN = (FIXTURE/'main.phs').read_text()
SUCCESS = (
    b'[1,2]|KR|916011|R|6011|KR|2:17:2:other|55:56|78|{"text":3,"4":4,"5":5}|18|'
    b'[2,3]|{"4":9,"5":10}|P145|78|D2D1'
)
TRACES = [
    (0,SUCCESS,b''),
    (1,b'KR|true|',b'packed_append_key_limit\n'),
    (1,b'R|true|',b'dynamic_requires_container\n'),
    (1,b'R|true|',b'boxed_missing_key\n'),
    (1,b'R|true|',b'boxed_expected_container\n'),
    (1,b'R|true|',b'boxed_expected_container\n'),
]


def client(work, name):
    project = app(work,name,MAIN,JSON,general=True)
    for filename in ('peer.phs','peer.cpp','peer.js'):
        attach(project, filename, (FIXTURE/filename).read_text())
    return project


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
    mixed = r'''
function payload(mixed &$row,mixed $next):string {
    echo "R";
    $row=$next;
    return "a heap-backed value waiting for mixed appending";
}
$old mixed=["group"=>["inside"=>[7=>91]]];
$next mixed=["group"=>["inside"=>[11=>92]]];
$row=$old;
$ok=false;
echo "begin|";
try { $row["group"]["inside"][]=payload($row,$next); $ok=true; }
finally {
    if (!$ok) echo "|",(int)$old["group"]["inside"][7],count($row["group"]["inside"]),
        is_null($row["group"]["inside"][12]),is_null($next["group"]["inside"][12]);
}
echo "|",(int)$old["group"]["inside"][7],count($row["group"]["inside"]),
    is_string($row["group"]["inside"][12]),is_null($next["group"]["inside"][12]);
'''
    dynamic = r'''
function payload():string { echo "R"; return "shared owned appended text value"; }
$leaf dynamic=[7=>81];
$root dynamic=["group"=>$leaf];
$shared=$root;
$ok=false;
echo "begin|";
try { $root["group"][]=payload(); $ok=true; }
finally {
    if (!$ok) echo "|",count($leaf),count($shared["group"]),is_null($leaf[8]),(int)$leaf[7];
}
echo "|",count($leaf),count($shared["group"]),is_string($leaf[8]),(int)$leaf[7];
'''
    mixed_outcomes = audit(sdk,work,'mixed-append-rollback',mixed,b'begin|R|912truetrue',sanitize)
    dynamic_outcomes = audit(sdk,work,'dynamic-append-rollback',dynamic,b'begin|R|22true81',sanitize)
    assert mixed_outcomes[-6:] == [b'begin|R|911truetrue']*6, mixed_outcomes
    assert dynamic_outcomes[-1] == b'begin|R|11true81', dynamic_outcomes
    print(f'{len(mixed_outcomes)} mixed and {len(dynamic_outcomes)} dynamic denials leave zero live blocks. '
          'Mixed detachment preserves both versions. Dynamic growth preserves the shared row count.', flush=True)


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
    project = client(work,'boxed-append-client')
    oracle = native_program(preview, project, work)
    for count, triple in enumerate(TRACES):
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
    print('Six native traces match detached installed Debug and Release in PHP, C++ and JS.', flush=True)

    prior = app(work,'prior-append','$row mixed=[]; $row[]=1;',{})
    denies(previous,prior,b'Private boxed table append requires')
    computed = app(work,'computed-append','$row dynamic=["group"=>1]; $row->{"group"}[]=2;',{})
    denies(sdk,computed,b'Computed member read requires a dynamic receiver')
    peer = project/'peer.cpp'
    original = peer.read_text()
    peer.write_text(original.replace('=55;', '=57;'))
    observe(sdk,project,SUCCESS.replace(b'55:56',b'57:56'))
    peer.unlink()
    denies(sdk,project,b'peer.cpp')
    peer.write_text(original)
    observe(sdk,project,SUCCESS)
    observe(sdk,client(work,'fresh-append-client'),SUCCESS)
    print('Warm recovery, prior pins and computed append boundary verified.', flush=True)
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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-append-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
