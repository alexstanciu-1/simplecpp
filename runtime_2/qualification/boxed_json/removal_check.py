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
ARRAY_ROLLBACK = r'''
$left mixed=null;
take($left,$error,$ok)=json_decode_mixed("[10,\"heap-owned removed array value\",\"heap-owned suffix array value\",30]");
$right=$left;
$done=false;
echo "begin|";
try {
    $right->remove(1);
    $done=true;
} finally {
    if (!$done) echo json_encode($left),"|",json_encode($right);
}
if ($done) echo json_encode($left),"|",json_encode($right);
'''
ARRAY_PREVIOUS = b'[10,"heap-owned removed array value","heap-owned suffix array value",30]'


def native_program(preview, project, work):
    bundle = work/'reference'
    check.run(['php8.5', preview/'compiler/main.php', 'project', project,
               preview/'build/clang/native-layout/facts.json', bundle, '--native-reference', '--ir-cpp'])
    manifest = json.loads((bundle/'manifest.json').read_text())
    reference = work/'reference.bin'
    check.run(['clang++-18', '-O1', '-std=c++23', '-stdlib=libc++', '-I', preview/'runtime/generated/public',
               *[bundle/unit for unit in manifest['translation_units']], *manifest['link_inputs'], '-o', reference])
    return reference


def native_reference(preview, project, work):
    return check.run([native_program(preview, project, work)]).stdout


def fault_program(sdk, work, name, source, dependencies, expected, sanitize, providers=()):
    fixtures = app(work, name, source, dependencies, general=True)
    observe(sdk, fixtures, expected)
    probe = work/f'audit-{name}'
    probe.mkdir()
    (probe/'gen').symlink_to(fixtures/'.scpp/debug/compiler/generated')
    return check.rollback.compile_probe(probe, probe, sanitize, providers)


def audit(sdk, work, provider, sanitize):
    archive = package_at(sdk/'runtime_2/json')[2]
    members = check.run(['ar', 't', archive]).stdout.decode().splitlines()
    providers = [provider/(Path(unit).stem+'.ll') for unit in members]
    for name, source, previous, remaining in (
        ('keyed', ROLLBACK, PREVIOUS, b'{"0":10,"after":30}'),
        ('array', ARRAY_ROLLBACK, ARRAY_PREVIOUS, b'[10,"heap-owned suffix array value",30]'),
    ):
        expected = b'begin|' + previous + b'|' + remaining
        test = fault_program(sdk, work, name+'-rollback', source, JSON, expected, sanitize, providers)
        total, output = check.rollback.run(test, 0)
        assert output == expected
        preserved = []
        for ordinal in range(1, total+1):
            _, output = check.rollback.run(test, ordinal)
            if output == b'begin|' + previous + b'|' + previous:
                preserved.append(ordinal)
        assert len(preserved) == 2, preserved
        print(f'{name}: {total} denials, zero live blocks. Mixed detach rollback at requests {preserved}.', flush=True)

    for name, setup, absent, dependencies, units in (
        ('keyed', r'$value mixed=[]; $value["shared"]=10;', '"absent"', {}, ()),
        ('array', r'$value mixed=null; take($value,$error,$ok)=json_decode_mixed("[10]");', '1', JSON, providers),
    ):
        output = b'10'
        read = r'echo (int)$alias["shared"];' if name == 'keyed' else r'echo (int)$alias[0];'
        body = setup + '$alias=$value;'
        original = fault_program(sdk, work, name+'-baseline', body+read, dependencies, output, sanitize, units)
        missing = fault_program(sdk, work, name+'-missing', body+f'$alias->remove({absent});'+read,
                                dependencies, output, sanitize, units)
        baseline = check.rollback.run(original, 0)
        assert baseline[0] > 0 and baseline[1] == output and check.rollback.run(missing, 0) == baseline
        print(f'{name}: missing key allocates zero.', flush=True)

    dynamic = r'$value dynamic=null; take($value,$error,$ok)=json_decode("[10,20]"); $alias=$value;'
    read = r'echo (int)$value[0];'
    original = fault_program(sdk, work, 'dynamic-array-baseline', dynamic+read, JSON, b'10', sanitize, providers)
    removed = fault_program(sdk, work, 'dynamic-array-alias', dynamic+'$alias->remove(1);'+read, JSON, b'10', sanitize, providers)
    assert check.rollback.run(removed, 0) == check.rollback.run(original, 0)
    print('array: a successful dynamic alias removal allocates zero.', flush=True)


def detached_array(sdk, preview, work, archive):
    project = app(work, 'array-removal', (FIXTURE/'array.phs').read_text(), JSON, general=True)
    reference_work = work/'array-preview'
    reference_work.mkdir()
    reference = native_reference(preview, project, reference_work)
    assert b'[11,{"nested":true},44]|0:1:2:' in reference and reference.endswith(b'|true|[]|[60]|[]'), reference
    for mode in ('debug', 'release'):
        options = ['--release'] if mode == 'release' else []
        result = check.run([sdk/'scpp', 'run', project, *options])
        assert (result.stdout, result.stderr) == (reference, b''), result
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert bundle['link_inputs'] == [str(archive)], bundle
        assert not any(bundle[key] for key in ('native_sources', 'support_sources', 'bindings', 'helper_calls')), bundle
    print('Decoded arrays reindex and retain array identity in installed Debug and Release.', flush=True)


def observe_boxed(sdk, earlier, preview, work, sanitize):
    fixture = FIXTURE.with_name('observations')
    project = app(work, 'boxed-observations', (fixture/'main.phs').read_text(), {}, general=True)
    for name in ('relay.cpp', 'relay.js'):
        shutil.copyfile(fixture/name, project/name)
    manifest = project/'module.json'
    data = json.loads(manifest.read_text())
    data['sources'] = ['main.phs', 'relay.cpp', 'relay.js']
    manifest.write_text(json.dumps(data))
    oracle = work/'observations-preview'
    oracle.mkdir()
    reference = native_reference(preview, project, oracle)
    assert b'receiver|key|true|' in reference and b'replace|false|1|' in reference, reference
    for mode in ('debug', 'release'):
        options = ['--release'] if mode == 'release' else []
        result = check.run([sdk/'scpp', 'run', project, *options])
        assert (result.stdout, result.stderr) == (reference, b''), result
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','support_sources','bindings','helper_calls')), bundle

    source = r'''
function make(): mixed { echo "once|"; $value mixed=[]; $value["a"]=1; return $value; }
echo count(make()),"|",empty(make());
'''
    temporary = app(work, 'temporary-cardinality', source, {})
    observe(sdk, temporary, b'once|1|once|false')
    denies(earlier, temporary, b'count requires a type that supports counting')

    setup = r'$key string="a heap backed string key for observations"; $value mixed=[]; $value[$key]=null;'
    controls = [
        ('observe-baseline', setup + 'echo "ok";'),
        ('observe-active', setup + 'if (count($value)===1 && !empty($value) && $value->has($key)) echo "ok";'),
    ]
    baseline = None
    for name, body in controls:
        test = fault_program(sdk, work, name, body, {}, b'ok', sanitize)
        measured = check.rollback.run(test, 0)
        if baseline is None:
            baseline = measured
        else:
            assert measured == baseline, (measured, baseline)
    print('Boxed count, empty and has match native PHP/C++/JS. Borrowed observations add zero allocations.', flush=True)


def observe_presence(sdk, preview, work, sanitize):
    fixture = FIXTURE.with_name('presence')
    project = app(work, 'boxed-presence', (fixture/'main.phs').read_text(), {}, general=True)
    oracle = work/'presence-preview'
    oracle.mkdir()
    program = native_program(preview, project, oracle)
    expected = [
        (0, b'false|true|false|false|true|true|true|false|true|key|true|table|key|true|condition|'
            b'false|key|true|edit|true|true|replace|true|true|replace|true|true', b''),
        (1, b'key|finally|', b'boxed_expected_container\n'),
        (1, b'key|finally|', b'packed_integer_key_limit\n'),
        (0, b'falsefinally|', b''),
        (1, b'key|finally|', b'packed_integer_key_limit\n'),
        (1, b'key|finally|', b'boxed_expected_container\n'),
        (1, b'key|finally|', b'boxed_expected_container\n'),
    ]
    for count, triple in enumerate(expected):
        args = ['x']*count
        reference = check.run([program, *args], check=False)
        assert (reference.returncode, reference.stdout, reference.stderr) == triple, reference
        for options in ([], ['--release']):
            result = check.run([sdk/'scpp', 'run', project, *options, '--', *args], check=False)
            assert (result.returncode, result.stdout, result.stderr) == triple, (count, options, result)
    for mode in ('debug', 'release'):
        bundle = json.loads((project/f'.scpp/{mode}/compiler/generated/llvm-manifest.json').read_text())
        assert not any(bundle[key] for key in ('link_inputs','native_sources','support_sources','bindings','helper_calls')), bundle

    setup = r'''
$key string="heap-backed key used by both observation paths";
$value mixed=[];
$value[$key]="heap-backed value held independently of the observer";
'''
    baseline = fault_program(sdk, work, 'presence-baseline', setup+'echo "ok";', {}, b'ok', sanitize)
    observed = fault_program(sdk, work, 'presence-active', setup+r'''
if (isset($value[$key]) && $value[$key] !== undefined && $value["absent"] === undefined) echo "ok";
''', {}, b'ok', sanitize)
    count, output = check.rollback.run(observed, 0)
    assert (count, output) == check.rollback.run(baseline, 0) and count > 0
    for ordinal in range(1, count+1):
        check.rollback.run(observed, ordinal)
    print(f'Boxed isset and undefined match seven preview traces in both modes. Zero extra allocations and {count} denials leak-free.', flush=True)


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
    detached_array(sdk, preview, work, archive)
    observe_boxed(sdk, earlier, preview, work, sanitize)
    observe_presence(sdk, preview, work, sanitize)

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
        ('array-negative', r'$value dynamic=(dynamic)json_decode("[1]"); $value->remove(-1);', b'packed_integer_key_limit'),

        ('count-null', r'$value mixed=null; count($value);', b'boxed_expected_container'),
        ('empty-null', r'$value dynamic=null; empty($value);', b'invalid_empty_operand'),
        ('has-scalar', r'$value mixed=1; $value->has("key");', b'boxed_expected_container'),
        ('has-negative', r'$value dynamic=[]; $value->has(-1);', b'packed_integer_key_limit'),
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
