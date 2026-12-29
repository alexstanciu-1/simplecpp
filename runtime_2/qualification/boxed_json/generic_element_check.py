"""Qualify detached ordinary Element generics with the packed-history SDK."""

import argparse
import hashlib
import json
from pathlib import Path
import struct
import tempfile

import check
from boxed_string_keys import app, publish
from public_check import install_profile, package_at
from removal_check import PROFILE


LEAF = r'''
namespace BoxElement;
export function borrow<T>(const T &$input):T { return $input; }
export function keep<T>(T $input):T { return $input; }
export function copy_through<T>(T $input):T {
    $backing T=$input;
    return keep<T>($backing);
}
'''

RELAY = r'''
namespace BoxElementForward;
export function relay<T>(const T &$input):T { return \BoxElement\borrow<T>($input); }
'''

DIRECT_CLIENT = r'''
$m mixed=["id"=>7,"text"=>"stored text along with a mixed value"];
$d dynamic=["id"=>11,"text"=>"stored text along with a dynamic value"];
$old_m=$m;
$old_d=$d;
$saved_m=BoxElement\copy_through<mixed>($m);
$saved_d=BoxElement\borrow<dynamic>($d);
$m=null;
$d=null;
$saved_m["id"]=9;
$saved_d["id"]=13;
echo (int)$old_m["id"],":",(int)$saved_m["id"],":",(int)$old_d["id"],":",(int)$saved_d["id"];
$old_d=null;
$old_m=null;
echo "|",(string)$saved_m["text"],"|",(string)$saved_d["text"];
'''

RELAY_CLIENT = r'''
function fail_after_return(mixed $value):mixed {
    throw new Exception("consumer failed after detached return");
}
$m mixed=["id"=>7,"text"=>"stored text along with a mixed value"];
$d dynamic=["id"=>11,"text"=>"stored text along with a dynamic value"];
$save_m=BoxElementForward\relay<mixed>($m);
$save_d=BoxElementForward\relay<dynamic>($d);
$save_m["id"]=9;
$save_d["id"]=13;
echo (int)$m["id"],":",(int)$save_m["id"],":",(int)$d["id"],":",(int)$save_d["id"],"|";
if (count(cli_args())>1) {
    try {
        $save_m=fail_after_return(BoxElementForward\relay<mixed>($m));
    } finally {
        echo (int)$save_m["id"],":",(int)$m["id"],"|",(string)$save_m["text"];
    }
}
'''

DIRECT_OUTPUT = b'7:9:13:13|stored text along with a mixed value|stored text along with a dynamic value'
RELAY_OUTPUT = b'7:9:13:13|'
FAILURE = (1, RELAY_OUTPUT + b'9:7|stored text along with a mixed value',
           b'consumer failed after detached return\n')


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def verify_package(archive, interface):
    pin = archive.parent.name
    assert digest(archive.parent/'interface.json') == pin
    archives = [archive.parent/(listed + '.a') for listed in interface['archives']]
    assert archives[0] == archive
    assert all(digest(artifact) == artifact.stem for artifact in archives)
    assert {file.suffix for file in archive.parent.parent.rglob('*') if file.is_file()} == {'.a', '.json'}
    for function in interface['functions'].values():
        assert function['generic']['binders'] == [{'name': 'T', 'constraint': 'Element'}]
        abi = function['abi']
        assert abi['version'] == 2 and abi['return'] == 'tagged-i64'
        assert abi['destination'] == 'fresh-trailing-pointer' and abi['projections'] == [[0, 'element']]
    return pin, archives


def run_modes(sdk, project, archives, expected, *, failure=False):
    _, _, fields = package_at(sdk/'runtime_2/fields')
    for mode, flags in (('debug', []), ('release', ['--release'])):
        executable = Path(check.run([sdk/'scpp', 'build', project, *flags]).stdout.decode().strip())
        generated = project/f'.scpp/{mode}/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
        assert [Path(path) for path in manifest['link_inputs']] == [fields, *archives]
        assert not any(manifest[key] for key in ('native_sources', 'helper_calls', 'support_sources', 'bindings'))
        assert not any(manifest['adapters'].values())
        ir = ''.join(path.read_text() for path in generated.glob('llvm-*.ll'))
        assert 'define i64 @fn_g.' not in ir and 'call i64 @fn_g.' in ir
        for family in ('mixed', 'dynamic'):
            assert f'@physical.{family} = private constant %physical {{i64 24, i64 8,' in ir
        dependencies = check.run(['readelf', '-d', executable]).stdout
        assert b'[libc.so.6]' in dependencies and b'libc++' not in dependencies and b'libstdc++' not in dependencies
        result = check.run([executable])
        assert (result.stdout, result.stderr) == (expected, b''), result
        if failure:
            result = check.run([executable, 'fail'], check=False)
            assert (result.returncode, result.stdout, result.stderr) == FAILURE, result


def audit(project, work, provider_ir, sanitize):
    (work/'gen').symlink_to(project/'.scpp/debug/compiler/generated')
    probe = work/'allocations'
    probe.mkdir()
    implementation = [unit for unit in provider_ir if 'define i64 @fn_g.' in unit.read_text()]
    assert len(implementation) == 2, implementation
    test = check.rollback.compile_probe(work, probe, sanitize, implementation)
    count, output = check.rollback.run(test, 0)
    assert count > 0 and output == RELAY_OUTPUT
    for ordinal in range(1, count + 1):
        check.rollback.run(test, ordinal)

    probe = work/'unwinding'
    probe.mkdir()
    test = check.rollback.compile_probe(work, probe, sanitize, implementation, subject_argument='fail')
    result = check.run([test], check=False, env={'ASAN_OPTIONS': 'halt_on_error=1:detect_leaks=1'})
    assert (result.returncode, result.stdout, result.stderr[:-16]) == FAILURE, result
    calls, live = struct.unpack('<qq', result.stderr[-16:])
    assert calls > 0 and live == 0, (calls, live)
    print(f'{count} allocation denials and the post-return throw retire all allocations.', flush=True)


def warm_recovery(sdk, work, project, retained_archive):
    executable = project/f'build/debug/{project.name}'
    initial = digest(executable)
    original = retained_archive.read_bytes()
    try:
        retained_archive.write_bytes(b'damaged embedded leaf archive')
        denied = check.run([sdk/'scpp', 'build', project], check=False)
        assert denied.returncode and b'Missing or stale archive for forward_box' in denied.stderr
        assert retained_archive.name.encode() in denied.stderr and digest(executable) == initial
    finally:
        retained_archive.write_bytes(original)
    assert check.run([sdk/'scpp', 'run', project]).stdout == RELAY_OUTPUT
    assert digest(executable) == initial

    alternate = work/'alternate'
    alternate.mkdir()
    package, _, _, _ = publish(sdk, alternate, 'box_element', LEAF + 'export function revision():int { return 2; }')
    manifest = project/'module.json'
    original = manifest.read_bytes()
    try:
        metadata = json.loads(original)
        metadata['dependencies']['box_element'] = {'path': str(package)}
        manifest.write_text(json.dumps(metadata))
        denied = check.run([sdk/'scpp', 'build', project], check=False)
        assert denied.returncode and b'Conflicting library generation: box_element' in denied.stderr
        assert digest(executable) == initial
    finally:
        manifest.write_bytes(original)
    assert check.run([sdk/'scpp', 'run', project]).stdout == RELAY_OUTPUT
    assert digest(executable) == initial


def qualify(work, sanitize):
    stage, sdk = work/'stage', work/'relocated sdk'
    stage_command = ['bash', check.REPO/'runtime_2/stage.sh']
    check.run([*stage_command, stage, '--boxed-sdk'])
    stage.rename(sdk)
    leaf, leaf_archive, meta, leaf_ir = publish(sdk, work, 'box_element', LEAF)
    leaf_pin, leaf_archives = verify_package(leaf_archive, meta)
    direct = app(work, 'direct', DIRECT_CLIENT, (leaf, 'box_element'))
    run_modes(sdk, direct, leaf_archives, DIRECT_OUTPUT)

    relay, relay_archive, meta, relay_ir = publish(sdk, work, 'forward_box', RELAY,
        dependencies={'box_element': {'path': str(leaf)}})
    relay_pin, relay_archives = verify_package(relay_archive, meta)
    assert meta['requires']['box_element'] == leaf_pin
    retained = relay_archive.parent/leaf_archive.name
    assert retained in relay_archives and digest(retained) == leaf_archive.stem
    client = app(work, 'relay', RELAY_CLIENT, (relay, 'forward_box'))
    detached = work/'hidden original leaf package'
    leaf.rename(detached)
    try:
        run_modes(sdk, client, relay_archives, RELAY_OUTPUT, failure=True)
        warm_recovery(sdk, work, client, retained)
        audit(client, work, [*leaf_ir, *relay_ir], sanitize)
    finally:
        detached.rename(leaf)

    old = work/'materialized-v5'
    check.run([*stage_command, old])
    install_profile(old, PROFILE)
    denied = check.run([old/'scpp', 'build', direct], check=False)
    assert denied.returncode and b'Incompatible canonical value ABI: box_element' in denied.stderr
    print('Detached boxed Element leaf', leaf_pin, leaf_archive.stem, flush=True)
    print('Detached boxed Element relay', relay_pin, relay_archive.stem, flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--work', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        qualify(args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-generic-element-') as name:
            qualify(Path(name), args.sanitize)
