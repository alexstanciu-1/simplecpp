"""Qualify ordinary nested bracket writes through staged boxed local bindings."""
import argparse
import json
from pathlib import Path
import tempfile

import check
from positional_check import attach
from public_check import app, denies, install_profile, observe, package_at
from removal_check import EARLIER, PROFILE, native_program


ROOT = Path(__file__).resolve().parents[3]
FIXTURE = Path(__file__).with_name('indexed_locals')
MAIN = (FIXTURE/'main.phs').read_text()
SUCCESS = b'KLR|137|other|KLR|177|other|KR137|KR177'


def client(work, name):
    project = app(work, name, MAIN, {}, general=True)
    for name in ('peer.cpp','peer.js'):
        attach(project, name, (FIXTURE/name).read_text())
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
function swap_mixed(mixed &$root, mixed $next):int { echo "rhs|"; $root=$next; return 7; }
$name="a heap-backed key selected before the root changes";
$before mixed=["group"=>["inside"=>["a heap-backed key selected before the root changes"=>1]]];
$next mixed=["group"=>["inside"=>["a heap-backed key selected before the root changes"=>2]]];
$root=$before;
$ok=false;
echo "begin|";
try { $root["group"]["inside"][$name]=swap_mixed($root,$next); $ok=true; }
finally {
    if (!$ok) echo (int)$root["group"]["inside"][$name],(int)$next["group"]["inside"][$name],
        (int)$before["group"]["inside"][$name];
}
echo (int)$root["group"]["inside"][$name],(int)$next["group"]["inside"][$name],
    (int)$before["group"]["inside"][$name];
'''
    dynamic = r'''
function swap_dynamic(dynamic &$root, dynamic $next):int { echo "rhs|"; $root=$next; return 7; }
$old_child dynamic=["retained"=>1];
$new_child dynamic=["retained"=>2];
$before dynamic=["group"=>$old_child];
$next dynamic=["group"=>$new_child];
$root=$before;
$name="a heap-backed key for growth in the replacement owner";
$ok=false;
echo "begin|";
try { $root["group"][$name]=swap_dynamic($root,$next); $ok=true; }
finally {
    if (!$ok) echo (int)$root["group"]["retained"],count($new_child),count($old_child),
        is_null($root["group"][$name]);
}
echo (int)$root["group"][$name],(int)$new_child[$name],count($old_child);
'''
    mixed_outcomes = audit(sdk,work,'mixed-rebound-rollback',mixed,b'begin|rhs|721',sanitize)
    dynamic_outcomes = audit(sdk,work,'dynamic-rebound-rollback',dynamic,b'begin|rhs|771',sanitize)
    assert mixed_outcomes[-6:] == [b'begin|rhs|221']*6, mixed_outcomes
    assert dynamic_outcomes[-2:] == [b'begin|rhs|211true']*2, dynamic_outcomes
    assert all(value in (b'',b'begin|121',b'begin|rhs|221') for value in mixed_outcomes), mixed_outcomes
    assert all(value in (b'',b'begin|111true',b'begin|rhs|211true') for value in dynamic_outcomes), dynamic_outcomes
    print(f'{len(mixed_outcomes)} mixed and {len(dynamic_outcomes)} dynamic allocation denials leave zero live blocks. '
          'Recovered bindings include RHS rebind effects and preserve both previous owners.', flush=True)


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
    project = client(work, 'indexed-local-client')
    oracle = native_program(preview, project, work)
    expected = [(0,SUCCESS,b''), (1,b'groupfieldR|19',b'boxed_missing_key\n'),
                (1,b'groupfieldR|19',b'boxed_expected_container\n'), (1,b'groupfieldF|19',b'boxed_scalar_kind\n')]
    for count, triple in enumerate(expected):
        args = ['x']*count
        native = check.run([oracle,*args], check=False)
        assert (native.returncode,native.stdout,native.stderr) == triple, native
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp','run',project,*options,'--',*args], check=False)
            assert (result.returncode,result.stdout,result.stderr) == triple, (count,options,result)
    for mode in ('debug','release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','helper_calls','support_sources','bindings')), bundle
    print('Four native traces match detached installed Debug and Release across PHP, C++ and JS.', flush=True)

    prior = app(work, 'earlier-nested-local', '$root mixed=[]; $root["group"]=[]; $root["group"]["leaf"]=7;', {})
    denies(previous, prior, b'Private boxed table writes require')
    denied = app(work, 'compound-local-denied', '$root mixed=["group"=>["leaf"=>1]]; $root["group"]["leaf"]+=1;', {})
    denies(sdk, denied, b'Private boxed table writes require simple indexed assignment')
    peer = project/'peer.cpp'
    original = peer.read_text()
    peer.write_text(original.replace('return 7;', 'return 8;'))
    observe(sdk, project, SUCCESS.replace(b'KR137',b'KR138'))
    peer.unlink()
    denies(sdk, project, b'peer.cpp')
    peer.write_text(original)
    observe(sdk, project, SUCCESS)
    observe(sdk, client(work,'fresh-indexed-local-client'), SUCCESS)
    print('Warm recovery, prior publication pins and compound rejection verified.', flush=True)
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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-indexed-local-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
