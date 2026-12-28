"""Compare the isolated authored boxed JSON proof with the native preview."""
import argparse
import json
import os
from pathlib import Path
import shutil
import struct
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parent
REPO = ROOT.parents[2]
sys.path.insert(0, str(ROOT.parent))
import rollback
import boxed_string_keys


VALUES = [
    b'null', b'false', b'true', b'[]', b'{}', b'{"0":1,"00":2,"-1":3,"+1":4,"4294967296":5,"a\\u0000b":6}',
    b'{"0":[],"00":{"0":null},"tree":[[],{"n":false}]}',
    b'{"\\u0030":{},"0":[]}', b'{"\\u0000":{},"\\u0000":[]}', b'{"2147483648":1}', b'{"4294967295":1}',
    b'{"2147483648":1,"y":?}', b'{"2147483648":[?]}', b'{"raw":"\xff"}', b'{"\xfe":"\xff"}',
    b'-9223372036854775808', b'9223372036854775807', b'9223372036854775808', b'-9223372036854775809',
    b'5e-324', b'-1e-9999', b'-0.0', b'0.0', b'-0',
    b'1.00000000000000011102230246251565404236316680908203125', b'1.0000000000000001110223024625156541',
    b'1.7976931348623157e308', b'1e309', b'{"invalid":1e309,"y":?}',
    b'["\\ud83d\\ude00", "x\\n\\t\\b"]', b'"\\ud83dx"', b'"\\udc00"', b'"\\u000z"',
    b'-', b'-a', b'1.0x', b'10.', b'1e-', b'01', b'[', b'{', b'[] trailing', b'{"x"}',
    b'{"x":0,}', b'[1,]', b'', b'['*270 + b'0' + b']'*270,
]
MUTATIONS = [(b'[7]', b'copy'), (b'[]', b'copy'), (b'{"0":7}', b'copy'), (b'[7]', b'text'),
             (b'[7]', b'sparse'), (b'[7]', b'wide-text'), (b'{"0":7}', b'text'), (b'{"nested":[1]}', b'nested')]
OWNED = b'{"retained-value":"more than inline storage\xc3\xa9","nested":[["deep enough owner text"],{"a":1.25}]}'
PRIOR = b'rollback:S112,114,105,111,114,;'


ORDINARY_PROVIDER = r'''
export function box_result(int $mode): result<mixed> {
    if ($mode === 0) {$value mixed=null; return $value;}
    if ($mode === 1) return false;
    if ($mode === 2) return new Exception("ordinary failure");
    $value mixed=[];
    $value["owned\0key"]="a heap-backed ordinary result value";
    $staged result<mixed>=$value;
    try {
        return $staged;
    } finally {
        if ($mode === 3) throw new Exception("escaping");
        $value["owned\0key"]="changed";
    }
}
'''
ORDINARY_CONSUMER = r'''
$null result<mixed>=box_result(0);
$null_value mixed=$null;
$false_value mixed=box_result(1);
if (!is_success($null) || (int)$false_value !== 0) return 4;
$target mixed="prior";
$failure Exception;
$ok=true;
$miss=box_result(2);
take($target,$failure,$ok)=$miss;
if ($ok || (string)$target !== "prior") return 5;
if ($miss->error()->get_line() !== $failure->get_line()) return 6;
echo $failure->get_message(),":",$failure->get_line(),"|";
try {
    try { $target=(mixed)box_result(3); }
    finally { echo (string)$target,"|"; }
} catch (Exception $cancelled) {
    echo $cancelled->get_message(),"|";
}
$owned result<mixed>=box_result(4);
$target=(mixed)$owned;
$target["owned\0key"]="changed by caller";
$old mixed=$owned;
echo (string)$old["owned\0key"];
'''

def run(args, *, check=True, env=None):
    result = subprocess.run(args, capture_output=True, timeout=15, env={**os.environ, 'XDEBUG_MODE': 'off', **(env or {})})
    if check and result.returncode:
        raise RuntimeError(f'{args} failed: {result.stderr.decode()}')
    return result


def compare(preview, launcher, project, work, family):
    native = work/f'reference-{family}'
    flag = ['-DQUALIFY_DYNAMIC'] if family == 'dynamic' else []
    run(['clang++-18', '-O0', '-std=c++23', '-stdlib=libc++', *flag, '-I', preview/'runtime/generated/public',
         ROOT/'reference.cpp', preview/'build/clang/libscpp_json.a', preview/'build/clang/libscpp_runtime.a',
         '-o', native])
    for args in [(value,) for value in VALUES] + MUTATIONS:
        expected = run([native,*args], check=False)
        actual = run([launcher,'run',project,'--',*args], check=False)
        assert (actual.returncode, actual.stdout, actual.stderr) == (
            expected.returncode, expected.stdout, expected.stderr), (args, expected, actual)
    for args in [(VALUES[6],), (VALUES[10],), (VALUES[19],), *MUTATIONS]:
        expected = run([native,*args], check=False)
        actual = run([launcher,'run',project,'--release','--',*args], check=False)
        assert (actual.returncode, actual.stdout, actual.stderr) == (
            expected.returncode, expected.stdout, expected.stderr), (args, expected, actual)

    print(f'{len(VALUES)+len(MUTATIONS)} debug and {3+len(MUTATIONS)} release cases match native {family} preview', flush=True)


def audit(work, project, archive, provider, sanitize, family, prior=PRIOR):
    generated = project/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)], manifest['link_inputs']
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
    libraries = run(['readelf', '-d', project/'.scpp/debug/compiler/native/program']).stdout
    assert libraries.count(b'(NEEDED)') == 1 and b'[libc.so.6]' in libraries

    ir = []
    for member in run(['ar', 't', archive]).stdout.decode().splitlines():
        ir.append(provider/(Path(member).stem+'.ll'))
    probe = work/f'audit-{family}'
    probe.mkdir()
    (probe/'gen').symlink_to(generated)
    original = rollback.PROBE
    try:
        rollback.PROBE = original.replace('sub i64 %args, 1', 'sub i64 %args, 2').replace(
            '@subject(i32 1, ptr %argv)', '@subject(i32 2, ptr %argv)')
        executable = rollback.compile_probe(probe, probe, sanitize, ir)
    finally:
        rollback.PROBE = original
    env = {'ASAN_OPTIONS': os.environ.get('ASAN_OPTIONS', 'halt_on_error=1:detect_leaks=0')}
    expected = run([project/'.scpp/debug/compiler/native/program', OWNED]).stdout
    complete = run([executable, OWNED], env=env)
    total, live = struct.unpack('<qq', complete.stderr)
    assert total > 0 and live == 0 and complete.stdout == expected
    preserved = 0
    for ordinal in range(1, total+1):
        failed = run([executable, OWNED]+['x']*ordinal, check=False, env=env)
        assert failed.returncode == 1 and failed.stderr[:-16] == b'allocation_failed\n', (ordinal, failed)
        attempts, live = struct.unpack('<qq', failed.stderr[-16:])
        assert attempts >= ordinal and live == 0, (ordinal, failed)
        if failed.stdout == prior:
            preserved += 1
    assert preserved > 0, preserved
    print(f'{family}: {total} counted allocation faults leave zero live blocks; {preserved} preserve the decode destination in finally', flush=True)

def ordinary_result(sdk, work, sanitize, family):
    module = f'result_{family}_boxes'
    package, archive, interface, provider = boxed_string_keys.publish(sdk, work, module, ORDINARY_PROVIDER.replace('mixed', family))
    [export] = interface['functions'].values()
    assert export['abi'] == 'ordinary-v2' and export['result'] == f'result<{family}>', export
    assert {'boxed-table-archive-v1', f'authored-result-{family}'} <= set(interface['services']), interface
    assert any(f"define i64 @{export['symbol']}(ptr %out, i64 %p0)" in unit.read_text() for unit in provider)

    project = boxed_string_keys.app(work, f'ordinary-result-{family}', ORDINARY_CONSUMER.replace('mixed', family), (package, module))
    final = b'changed by caller' if family == 'dynamic' else b'a heap-backed ordinary result value'
    expected = b'ordinary failure:5|prior|escaping|' + final
    for mode in ([], ['--release']):
        actual = run([sdk/'scpp', 'run', project, *mode])
        assert (actual.stdout, actual.stderr) == (expected, b''), actual
    generated = project/'.scpp/debug/compiler/generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert manifest['link_inputs'] == [str(archive)], manifest['link_inputs']
    assert not any(manifest[key] for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))

    guarded = boxed_string_keys.app(work, f'ordinary-guard-{family}', r"""
$prior mixed="retained";
try {
    try { $prior=(mixed)box_result(2); }
    finally { echo (string)$prior; }
} catch (Exception $error) { echo "unexpected catch"; }
""".replace('mixed', family), (package, module))
    guard = run([sdk/'scpp', 'run', guarded], check=False)
    assert (guard.returncode, guard.stdout, guard.stderr) == (1, b'retained', b'carrier_no_value\n'), guard

    probe = work/f'ordinary-faults-{family}'
    probe.mkdir()
    (probe/'gen').symlink_to(generated)
    binary = rollback.compile_probe(probe, probe, sanitize, provider)
    total, answer = rollback.run(binary, 0)
    assert answer == expected
    for ordinal in range(1, total+1):
        rollback.run(binary, ordinal)
    print(f'Ordinary detached {family} result matches debug/release and preserves ownership across {total} counted denials', flush=True)


def check(preview, work, sanitize):
    sdk = work/'sdk'
    run(['bash', REPO/'runtime_2/stage.sh', sdk])
    run(['php8.5', sdk/'compiler/metadata/publish.php', sdk/'compiler/generated', '--profile=private-boxed-json-proof-v1'])
    run(['php8.5', sdk/'publish_text.php'])
    module = work/'authored'
    published = Path(run(['php8.5', ROOT/'publish.php', sdk, module]).stdout.decode().strip())
    linked = json.loads(published.read_text())
    assert [row['abi'] for row in linked['functions'].values()] == ['ordinary-v2']*4
    for family, namespace in [('mixed', 'json_boxed_probe'), ('dynamic', 'json_dynamic_probe')]:
        assert linked['functions'][namespace+'\\decode']['result'] == f'result<{family}>'
        assert f'authored-result-{family}' in linked['services']
    relocated = work/'detached JSON proof'
    shutil.copytree(module/'archive',relocated)
    shutil.rmtree(module/'source')
    generation = json.loads((relocated/'module.json').read_text())['publication']
    archive = relocated/generation/(linked['archives'][0]+'.a')
    projects = {}
    source = (ROOT/'client.phs').read_text()
    for family in ('mixed', 'dynamic'):
        project = work/f'client-{family}'
        project.mkdir()
        (project/'module.json').write_text(json.dumps(dict(name='consumer', entry='main.phs', general_api=True,
            dependencies={'boxed-json-proof':{'path':str(relocated)}})))
        client = source if family == 'mixed' else source.replace('mixed', 'dynamic').replace('json_boxed_probe', 'json_dynamic_probe')
        (project/'main.phs').write_text(client)
        compare(preview, sdk/'scpp', project, work, family)
        projects[family] = project
    sealed = work/'private source denial'
    sealed.mkdir()
    (sealed/'module.json').write_text('{"name":"untrusted","entry":"main.phs"}')
    (sealed/'main.phs').write_text('$table mixed=[]; \\json_boxed_mark($table,true);')
    denied = run([sdk/'scpp','build',sealed], check=False)
    assert denied.returncode and br'Unknown function: \json_boxed_mark' in denied.stderr, denied
    older = work/'v3'
    shutil.copytree(sdk,older,symlinks=True)
    run(['php8.5', older/'compiler/metadata/publish.php', older/'compiler/generated', '--profile=private-boxed-text-v3'])
    run(['php8.5', older/'publish_text.php'])
    for family, project in projects.items():
        denied = run([older/'scpp','build',project], check=False)
        assert denied.returncode and b'canonical value ABI' in denied.stderr, denied
        assert run([sdk/'scpp','run',project,'--','[]']).stdout == b'A[]'
        ordinary_result(sdk, work, sanitize, family)
        audit(work, project, archive, module/'work/library-llvm', sanitize, family)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('preview', type=Path)
    parser.add_argument('--sanitize', action='store_true')
    parser.add_argument('--work', type=Path)
    args = parser.parse_args()
    if args.work:
        args.work.mkdir()
        check(args.preview.resolve(), args.work.resolve(), args.sanitize)
    else:
        with tempfile.TemporaryDirectory(prefix='scpp-boxed-json-proof-') as name:
            check(args.preview.resolve(), Path(name), args.sanitize)
