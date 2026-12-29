"""Qualify installed plain bracket writes through materialized boxed fields."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('indexed_fields')
PEER = (FIXTURE/'peer.phs').read_text()
MAIN = (FIXTURE/'main.phs').read_text()
EXPECTED = [
    (0,b'RK|2|7|22|other|D2D1',b''),
    (0,b'KR|2|772|22|other|D2D1',b''),
    (0,b'KR|2|717|22|other|D2D1',b''),
    (0,b'KIVD4|2|D2D1',b''),
    (1,b'GIV|1true|D2D1',b'boxed_missing_key\n'),
    (1,b'GIV|1true|D2D1',b'boxed_expected_container\n'),
    (1,b'GIV|1true|D2D1',b'boxed_expected_container\n'),
    (1,b'NIV|17|D2D1',b'boxed_expected_container\n'),
    (1,b'GIF|1true|D2D1',b'boxed_scalar_kind\n'),
    (0,b'IVIV|118|88|D2D1',b''),
]


def client(work, name, source=MAIN):
    project = app(work, name, source, {})
    attach(project,'peer.phs',PEER)
    return project


def audit(sdk, work, name, source, expected, sanitize):
    project = client(work, name, source)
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
function payload():string { echo "rhs|"; return "heap-backed replacement value at the selected leaf"; }
$initial mixed=["group"=>["inside"=>["a heap-backed key to save on both paths"=>7]]];
$holder=new Boxes($initial,null,1);
$key="a heap-backed key to save on both paths";
$ok=false;
echo "begin|";
try {
    $holder->values["group"]["inside"][$key]=payload();
    $ok=true;
} finally {
    if (!$ok) echo (int)$holder->values["group"]["inside"][$key],(int)$initial["group"]["inside"][$key],"|";
}
echo is_string($holder->values["group"]["inside"][$key]),(int)$initial["group"]["inside"][$key],"|";
'''
    dynamic = r'''
$leaf dynamic=["existing"=>7];
$initial dynamic=["group"=>$leaf];
$holder=new Boxes(null,$initial,1);
$key="a heap-backed new string key for the shared leaf";
$ok=false;
echo "begin|";
try {
    $holder->shared["group"][$key]=value();
    $ok=true;
} finally {
    if (!$ok) echo count($leaf),count($holder->shared["group"]),(int)$leaf["existing"],"|";
}
echo count($leaf),count($holder->shared["group"]),(int)$leaf[$key],"|";
'''
    mixed_outcomes = audit(sdk, work, 'mixed-reserve', mixed,b'begin|rhs|true7|D1',sanitize)
    dynamic_outcomes = audit(sdk, work, 'dynamic-reserve', dynamic,b'begin|V228|D1',sanitize)
    late_mixed = b'begin|rhs|77|D1'
    late_dynamic = b'begin|V117|D1'
    assert mixed_outcomes[-6:] == [late_mixed]*6, mixed_outcomes
    assert dynamic_outcomes[-2:] == [late_dynamic]*2, dynamic_outcomes
    assert not any(b'begin|' in output and output not in (b'begin|77|D1',late_mixed) for output in mixed_outcomes), mixed_outcomes
    assert not any(b'begin|' in output and output not in (b'begin|117|D1',late_dynamic) for output in dynamic_outcomes), dynamic_outcomes
    print(f'{len(mixed_outcomes)} mixed and {len(dynamic_outcomes)} dynamic injected denials leave zero live blocks. '
          'Nested mixed detach and failed dynamic key insertion preserve the original fields and aliases.', flush=True)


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
    project = client(work, 'indexed-box-client')
    oracle = native_program(preview, project, work)
    for count, triple in enumerate(EXPECTED):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == triple, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle
    print('Ten native traces match detached installed Debug and Release.', flush=True)

    denies(previous, project, b'Unsupported instance field type: mixed')
    denied = app(work, 'compound-local-denied', '$m mixed=["group"=>["index"=>1]]; $m["group"]["index"]+=2;', {})
    denies(sdk, denied, b'Private boxed table writes require simple indexed assignment')
    peer = project/'peer.phs'
    peer.write_text(PEER.replace('return 7;', 'return 70;'))
    observe(sdk, project, b'RK|2|70|22|other|D2D1')
    peer.unlink()
    denies(sdk, project, b'peer.phs')
    peer.write_text(PEER)
    observe(sdk, project, EXPECTED[0][1])
    observe(sdk, client(work,'fresh-indexed-box-client'), EXPECTED[0][1])
    print('Warm recovery, compound-local boundary and prior pins verified.', flush=True)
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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-indexed-field-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
