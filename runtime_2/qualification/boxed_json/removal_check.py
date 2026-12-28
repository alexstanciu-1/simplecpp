"""Qualify installed ordinary boxed removal under the opt-in table-history profile."""
import argparse
import json
from pathlib import Path
import shutil
import tempfile

import check
from public_check import app, denies, install_profile, observe, package_at


PROFILE = 'private-boxed-materialized-proof-v1'
EARLIER = 'private-boxed-json-proof-v1'
FIXTURE = Path(__file__).parent / 'removal'
JSON = {'runtime': {'modules': ['json']}}
ROLLBACK = r'''
$left mixed=[];
$left[0]=10;
$left["a heap-backed key to remove"]="a heap-backed value to release";
$left["after"]=30;
$right=$left;
$key string="a heap-backed key to remove";
$done=false;
echo "begin|";
try {
    $right->remove($key);
    $done=true;
} finally {
    if (!$done) echo json_encode($left),"|",json_encode($right);
}
if ($done) echo json_encode($left),"|",json_encode($right);
'''
PREVIOUS = b'{"0":10,"a heap-backed key to remove":"a heap-backed value to release","after":30}'


def native_reference(preview, project, work):
    bundle = work/'reference'
    check.run(['php8.5', preview/'compiler/main.php', 'project', project,
               preview/'build/clang/native-layout/facts.json', bundle, '--native-reference', '--ir-cpp'])
    manifest = json.loads((bundle/'manifest.json').read_text())
    reference = work/'reference.bin'
    check.run(['clang++-18', '-O1', '-std=c++23', '-stdlib=libc++', '-I', preview/'runtime/generated/public',
               *[bundle/unit for unit in manifest['translation_units']], *manifest['link_inputs'], '-o', reference])
    return check.run([reference]).stdout


def audit(sdk, work, provider, sanitize):
    archive = package_at(sdk/'runtime_2/json')[2]
    fixtures = app(work, 'remove-rollback', ROLLBACK, JSON, general=True)
    expected = b'begin|' + PREVIOUS + b'|{"0":10,"after":30}'
    observe(sdk, fixtures, expected)
    generated = fixtures/'.scpp/debug/compiler/generated'
    members = check.run(['ar', 't', archive]).stdout.decode().splitlines()
    providers = [provider/(Path(unit).stem+'.ll') for unit in members]
    probe = work/'audit'
    probe.mkdir()
    (probe/'gen').symlink_to(generated)
    test = check.rollback.compile_probe(probe, probe, sanitize, providers)
    total, output = check.rollback.run(test, 0)
    assert output == expected
    preserved = []
    for ordinal in range(1, total+1):
        _, output = check.rollback.run(test, ordinal)
        if output == b'begin|' + PREVIOUS + b'|' + PREVIOUS:
            preserved.append(ordinal)
    assert len(preserved) == 2, preserved

    # A missing text key in a shared mixed owner does not allocate or detach.
    for name in ('baseline', 'missing'):
        erase = '$alias->remove("absent");' if name == 'missing' else ''
        body = r'$value mixed=[]; $value["shared"]=10; $alias=$value;' + erase + 'echo (int)$alias["shared"];'
        no_json = app(work, name, body, {}, general=True)
        observe(sdk, no_json, b'10')
        probe = work/f'audit-{name}'
        probe.mkdir()
        (probe/'gen').symlink_to(no_json/'.scpp/debug/compiler/generated')
        observed, output = check.rollback.run(check.rollback.compile_probe(probe, probe, sanitize), 0)
        assert observed > 0 and output == b'10'
        if name == 'baseline':
            baseline = observed
        else:
            assert observed == baseline, (observed, baseline)
    print(f'{total} denials, zero live blocks. Mixed detach rollback at requests {preserved}. Missing key allocates zero.', flush=True)


def detached_mutator(sdk, earlier, work):
    name = 'boxed-removal-archive'
    source = r'''export function erase_key(mixed &$value, const string &$key): bool { return $value->remove($key); }'''
    package, archive, interface, _ = check.boxed_string_keys.publish(sdk, work, name, source)
    assert 'boxed-table-archive-v1' in interface['services'], interface
    project = app(work, 'archive-client', r'''
$value mixed=[]; $value["key"]=8; $value["other"]=9; $copy=$value;
$key string="key";
echo erase_key($copy,$key),"|",json_encode($value),"|",json_encode($copy);
''', {**JSON, name: {'path': str(package)}}, general=True)
    expected = b'true|{"key":8,"other":9}|{"other":9}'
    for options in ([], ['--release']):
        result = check.run([sdk/'scpp', 'run', project, *options])
        assert (result.stdout, result.stderr) == (expected, b''), result
    links = json.loads((project/'.scpp/debug/compiler/generated/llvm-manifest.json').read_text())['link_inputs']
    assert str(archive) in links, links
    denies(earlier, project, b'Incompatible canonical value ABI')
    observe(sdk, project, expected)
    print(f'Detached ordinary mutator {package_at(package)[0]["publication"]} links only under the opt-in profile.', flush=True)


def qualify(preview, work, sanitize):
    stage, earlier = work/'stage', work/'prior-v4'
    for sdk, profile in [(stage, PROFILE), (earlier, EARLIER)]:
        check.run(['bash', check.ROOT.parents[2]/'runtime_2/stage.sh', sdk])
        install_profile(sdk, profile)
    provider = work/'json-provider-ir'
    shutil.move(stage/'json-build/library-llvm', provider)
    shutil.rmtree(stage/'json-build')
    shutil.rmtree(stage/'json')
    sdk = work/'relocated SDK'
    stage.rename(sdk)
    assert not (sdk/'compiler/05_backend/emit_cpp').exists()

    project = app(work, 'remove', (FIXTURE/'main.phs').read_text(), JSON, general=True)
    for name in ('relay.phs', 'relay.cpp', 'relay.js'):
        shutil.copyfile(FIXTURE/name, project/name)
    manifest = project/'module.json'
    data = json.loads(manifest.read_text())
    data['sources'] = ['main.phs', 'relay.phs', 'relay.cpp', 'relay.js']
    manifest.write_text(json.dumps(data))
    reference = native_reference(preview, project, work)
    assert reference.endswith(b'|key|true|{}|true|{"0":23}'), reference
    archive = package_at(sdk/'runtime_2/json')[2]
    for mode in ('debug', 'release'):
        options = ['--release'] if mode == 'release' else []
        result = check.run([sdk/'scpp', 'run', project, *options])
        assert (result.stdout, result.stderr) == (reference, b''), result
        generated = project/f'.scpp/{mode}/compiler/generated'
        bundle = json.loads((generated/'llvm-manifest.json').read_text())
        assert bundle['link_inputs'] == [str(archive)], bundle
        assert not any(bundle[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), bundle
    print('Detached installed Debug and Release match C++ preview for PHP, C++ and JS source calls.', flush=True)

    temporary = app(work, 'temporary-receiver', r'''
function view(dynamic $value): result<dynamic> { return $value; }
$container dynamic=[];
$container["key"]=10;
echo ((dynamic)view($container))->remove("key"),"|",json_encode($container);
''', JSON, general=True)
    observe(sdk, temporary, b'true|{}')
    audit(sdk, work, provider, sanitize)
    detached_mutator(sdk, earlier, work)

    ordinary = app(work, 'ordinary-no-module', r'$value mixed=[]; $value["key"]=1; echo $value->remove("key");', {})
    observe(sdk, ordinary, b'true')
    denies(earlier, ordinary, b'unknown method remove on mixed')
    wrong = app(work, 'exact-key-types', r'$value mixed=[]; echo $value->remove(true);', {})
    result = check.run([sdk/'scpp','build',wrong], check=False)
    assert result.returncode and b'Fatal error' not in result.stderr, result

    for name, body, diagnostic in (
        ('array-text', r'$value dynamic=(dynamic)json_decode("[1]"); $value->remove("0");', b'json_array_string_key'),
        ('array-reindex', r'$value dynamic=(dynamic)json_decode("[1]"); $value->remove(0);', b'json_array_remove_requires_reindex'),
        ('invalid-key', r'$value mixed=[]; $value->remove("2147483648");', b'packed_integer_key_limit'),
        ('scalar-receiver', r'$value mixed=1; $value->remove("key");', b'boxed_expected_container'),
    ):
        invalid = app(work, name, body, JSON, general=True)
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp', 'run', invalid, *options], check=False)
            assert result.returncode == 1 and result.stderr == diagnostic+b'\n' and result.stdout == b'', result
    print('Private activation, existing key guards and explicit array limits verified.', flush=True)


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
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-remove-') as name:
            qualify(args.preview.resolve(), Path(name), args.sanitize)
