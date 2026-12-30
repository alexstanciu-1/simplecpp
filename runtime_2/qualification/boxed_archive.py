"""Qualify detached ordinary Runtime 2 archives with boxed table transport."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

import rollback


PROVIDER = """export function apply_mixed(mixed &$value, mixed $child): mixed {
    $value[129]=$child;
    return $value;
}
export function apply_dynamic(dynamic $value, dynamic $child): dynamic {
    $value[129]=$child;
    return $value;
}
export function echo_mixed(mixed $value): mixed {return $value;}
export function echo_dynamic(dynamic $value): dynamic {return $value;}
"""


def source(family):
    return f"""
$base {family}=[];
$base[7]=19; $base[2]=31; $base[900]=47; $base[0]=53;
$copy {family}=$base;
$observer {family}=$base;
$child {family}=[]; $child[11]=22;
$returned {family}=77;
$completed=false;
try {{
    $returned=apply_{family}(child:$child,value:$copy);
    $completed=true;
}} finally {{
    if (!$completed) {{
        echo "prior:", (int)$returned, "|";
        foreach ($base as $key => $word) {{echo (int)$key,":",(int)$word,",";}}
        echo "|";
        foreach ($copy as $key => $word) {{echo (int)$key,":",(int)$word,",";}}
        echo "|";
        foreach ($observer as $key => $word) {{echo (int)$key,":",(int)$word,",";}}
    }}
}}
foreach ($base as $key => $word) {{echo (int)$key,",";}}
echo "|";
foreach ($copy as $key => $word) {{echo (int)$key,",";}}
echo "|";
foreach ($returned as $key => $word) {{echo (int)$key,",";}}
echo "|";
$item=$returned[129];echo (int)$item[11],"|",(int)$base[2],"|",(int)$observer[2],"|";
echo (int)echo_{family}(61);
"""


KEYS = b'7,2,900,0,'
EXPECTED = {
    'mixed': KEYS + b'|' + KEYS + b'129,|' + KEYS + b'129,|22|31|31|61',
    'dynamic': b'|'.join([KEYS + b'129,'] * 3) + b'|22|31|31|61',
}
PRIOR = b'prior:77|' + b'|'.join([b'7:19,2:31,900:47,0:53,'] * 3)


def run(args, *, check=True):
    result = subprocess.run(args, capture_output=True, timeout=15, env={**os.environ, 'XDEBUG_MODE': 'off'})
    if check and result.returncode:
        raise RuntimeError(f'{args} failed: {result.stderr.decode()}')
    return result


def catalog(stage, destination, profile=None):
    target = Path(shutil.copytree(stage, destination, symlinks=True))
    args = ['php8.5', target/'compiler/metadata/publish.php', target/'compiler/generated']
    if profile is not None:
        args.append(f'--profile={profile}')
    run(args)
    run(['php8.5', target/'publish_text.php'])
    return target


def check(stage, work, sanitized):
    table = catalog(stage, work/'installed', 'private-boxed-table-v1')
    bare = catalog(stage, work/'bare')
    scalar = catalog(stage, work/'scalar', 'inline-boxed-scalars-v1')
    scalars = work/'scalar-consumer'
    scalars.mkdir()
    (scalars/'module.json').write_text(json.dumps(dict(name='scalars', entry='main.phs')))
    (scalars/'main.phs').write_text('$m mixed=3; $d dynamic=4; echo (int)$m,":",(int)$d;')
    actual = run(['php8.5', scalar/'scpp', 'run', scalars])
    assert (actual.stdout, actual.stderr) == (b'3:4', b''), actual
    denied = run(['php8.5', bare/'scpp', 'run', scalars], check=False)
    assert denied.returncode and b'Unknown or unsupported type: mixed' in denied.stderr, denied
    provider = work/'source-library'
    provider.mkdir()
    (provider/'module.json').write_text(json.dumps(dict(name='box_api', kind='library', sources=['ops.phs'])))
    (provider/'ops.phs').write_text(PROVIDER)
    published = Path(run(['php8.5', table/'scpp', 'build', provider]).stdout.decode().strip())
    package = Path(shutil.copytree(published, work/'detached archive'))
    generation = json.loads((package/'module.json').read_text())['publication']
    interface_file = package/generation/'interface.json'
    assert hashlib.sha256(interface_file.read_bytes()).hexdigest() == generation
    interface = json.loads(interface_file.read_text())
    assert 'boxed-table-archive-v1' in interface['services'] and len(interface['archives']) == 1
    assert {name: row['abi'] for name, row in interface['functions'].items()} == {
        name: 'ordinary-v2' for name in ('apply_mixed', 'apply_dynamic', 'echo_mixed', 'echo_dynamic')}
    archive = package/generation/(interface['archives'][0]+'.a')
    members = run(['ar', 't', archive]).stdout.decode().splitlines()
    provider_ir = work/'provider-ir'
    provider_ir.mkdir()
    for member in members:
        shutil.copyfile(provider/'.scpp/debug/compiler/generated/library-llvm'/(Path(member).stem+'.ll'),
                        provider_ir/(Path(member).stem+'.ll'))
    shutil.rmtree(provider)

    for family, expected in EXPECTED.items():
        app = work/family
        app.mkdir()
        (app/'module.json').write_text(json.dumps(dict(name=family, entry='main.phs',
            dependencies={'box_api': {'path': '../detached archive'}})))
        (app/'main.phs').write_text(source(family))
        launch = ['php8.5', table/'scpp', 'run', app]
        for _ in range(2):
            normal = run(launch)
            assert (normal.stdout, normal.stderr) == (expected, b''), normal
        generated = app/'.scpp/debug/compiler/generated'
        manifest = json.loads((generated/'llvm-manifest.json').read_text())
        assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
        assert manifest['link_inputs'] == [str(archive)]
        product = app/'.scpp/debug/compiler/native/program'
        previous = hashlib.sha256(product.read_bytes()).digest()
        libraries = run(['readelf', '-d', product]).stdout
        assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

        audit = work/(family+'-audit')
        audit.mkdir()
        (audit/'gen').symlink_to(generated)
        instrumented = rollback.compile_probe(audit, audit, sanitized, sorted(provider_ir.glob('*.ll')))
        env = {**os.environ, 'ASAN_OPTIONS': os.environ.get('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')}
        total, result = rollback.run(instrumented, 0, env)
        assert result == expected, (family, result)
        preserved = 0
        for failure in range(1, total+1):
            _, trace = rollback.run(instrumented, failure, env)
            if trace:
                assert trace == PRIOR, (family, failure, trace)
                preserved += 1
        assert preserved == (2 if family == 'mixed' else 1), (family, total, preserved)
        print(f'{family}: detached result and aliases, {total} counted failures, {preserved} preserved both input and output',
              flush=True)

        for other in (bare, scalar):
            rejected = run(['php8.5', other/'scpp', 'run', app], check=False)
            assert rejected.returncode and not rejected.stdout and b'Unavailable Runtime 2 boxed archive values' in rejected.stderr, rejected
            assert hashlib.sha256(product.read_bytes()).digest() == previous
        assert run(launch).stdout == expected

    bad_interface = dict(interface, services=[role for role in interface['services'] if role != 'boxed-table-archive-v1'])
    bad_bytes = json.dumps(bad_interface).encode()
    unsupported = hashlib.sha256(bad_bytes).hexdigest()
    incomplete = package/unsupported
    incomplete.mkdir()
    (incomplete/'interface.json').write_bytes(bad_bytes)
    (incomplete/archive.name).hardlink_to(archive)
    module = package/'module.json'
    original = module.read_bytes()
    module.write_text(json.dumps(dict(json.loads(original), publication=unsupported)))
    rejected = run(launch, check=False)
    assert rejected.returncode and b'Missing boxed archive requirement' in rejected.stderr, rejected
    module.write_bytes(original)

    saved = archive.rename(work/'removed.a')
    rejected = run(launch, check=False)
    assert rejected.returncode and not rejected.stdout and b'Missing or stale archive' in rejected.stderr, rejected
    saved.rename(archive)
    assert run(launch).stdout == EXPECTED['dynamic']
    print('incompatible profiles, missing service and missing archive rejected, table profile recovered', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    args = parser.parse_args()
    with tempfile.TemporaryDirectory(prefix='scpp-boxed-archive-') as name:
        check(args.stage.resolve(), Path(name), args.sanitize)
