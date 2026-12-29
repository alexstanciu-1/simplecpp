"""Qualify the explicitly staged curl lifecycle. An optional native executable replays the same source."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, nargs='?')
parser.add_argument('--native-options', type=Path)
parser.add_argument('--prior-lifecycle', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
native = args.native.resolve() if args.native else None
work.mkdir()
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
launch = stage/'scpp'
catalog = stage/'runtime_2/module.json'
app = work/'curl app'
app.mkdir()
for name in ('module.json', 'main.phs'):
    shutil.copyfile(here/name, app/name)
witness = b'curl text option contains NUL|invalid or closed curl handle|verified'
failure = b'Failed initialization|false|Failed initialization'


def execute(*args, expected=0, stderr=b'', extra_env=None):
    seen = subprocess.run(args, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == expected, (args, seen)
    if expected:
        assert stderr in seen.stderr, (args, seen)
    else:
        assert stderr == seen.stderr, (args, seen)
    return seen.stdout


def project(name, source, modules=(), general=False, dependency=None):
    path = work/name
    path.mkdir()
    dependencies = {'runtime': {'modules': list(modules)}} if dependency is None else dependency
    (path/'module.json').write_text(json.dumps({
        'name':name, 'sources':['main.phs'], 'general_api':general, 'dependencies':dependencies,
    }))
    (path/'main.phs').write_text(source)
    return path


def dynamic(exe):
    return set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', execute('readelf', '-d', exe)))


original = json.loads(catalog.read_bytes())
assert 'curl' not in original['modules']
execute(launch, 'check', app, expected=1, stderr=b'Unknown submodule: runtime::curl')
publisher = stage/'publish_curl.php'
execute(php, publisher, expected=1, stderr=b'Usage: publish_curl.php --activate')
generation = execute(php, publisher, '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == {**original, 'modules':{**original['modules'], 'curl':'curl'}}
package = stage/'runtime_2/curl'
interface = package/generation/'interface.json'
meta = json.loads(interface.read_bytes())
assert hashlib.sha256(interface.read_bytes()).hexdigest() == generation
transfer = 'lifecycle_execute' in meta['functions']
records = meta['records']
assert records['curl_handle'] == {'storage':'nullable-shared-owner-v3'}
assert set(records) == ({'curl_handle', 'curl_response'} if transfer else {'curl_handle'})
assert 'curl-lifecycle-companion' in meta['services']
results = {
    'lifecycle_open':'result<curl_handle>', 'lifecycle_open_url':'result<curl_handle>',
    'lifecycle_php_open':'result_or_false<curl_handle>', 'lifecycle_php_open_url':'result_or_false<curl_handle>',
    'lifecycle_close':'result<bool_t>', 'lifecycle_php_close':'bool',
}
options = 'option_text' in meta['functions']
if options:
    results |= dict(option_text='result<bool_t>', option_integer='result<bool_t>', option_boolean='result<bool_t>',
                    option_php_text='bool', option_php_integer='bool', option_php_boolean='bool',
                    diagnostic_code='int64', diagnostic_text='string')
headers = 'option_headers' in meta['functions']
if headers:
    results |= dict(option_headers='result<bool_t>', option_php_headers='bool')
if transfer:
    results['lifecycle_execute'] = 'result<curl_response>'
if 'lifecycle_php_execute' in meta['functions']:
    results['lifecycle_php_execute'] = 'result_or_false<string>'
if 'lifecycle_php_reset' in meta['functions']:
    results |= dict(lifecycle_php_reset='bool', lifecycle_php_strerror='string')
general_reset = 'lifecycle_reset' in meta['functions']
if general_reset:
    results['lifecycle_reset'] = 'result<bool_t>'
if 'information_checked' in meta['functions']:
    results |= dict(information_checked='result<mixed>', information_php_select='mixed', information_php_all='mixed')
if 'option_php_mixed' in meta['functions']:
    results['option_php_mixed'] = 'bool'
assert {key:row['result'] for key,row in meta['functions'].items()} == results, meta['functions']
for key, row in meta['functions'].items():
    expected = 'managed-v1' if key == 'lifecycle_php_strerror' else 'ordinary-opaque-record-v1'
    assert row['abi'] == expected, row
digest, = meta['archives']
archive = interface.with_name(digest+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
undefined = execute('nm', '-u', archive)
for symbol in (b'curl_global_init', b'curl_easy_strerror', b'pthread_once'):
    assert b'U ' + symbol in undefined, undefined
assert b'U curl_global_cleanup' not in undefined, undefined
for symbol in (b'curl_easy_init', b'curl_easy_cleanup'):
    assert (b'U ' + symbol in undefined) == transfer, undefined
print('curl lifecycle', generation, digest, flush=True)

source = stage/'curl'
detached = source.rename(work/'detached authoring source')
try:
    with tempfile.TemporaryDirectory(prefix='scpp-curl-hook-') as interposer:
        hook = Path(interposer)/'capture.so'
        execute('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
        hook_env = {'LD_PRELOAD':str(hook)}
        # Pin the provider allocation targeted by the interposer.
        owner_bytes = 368 if headers else (344 if transfer else (208 if options else 56))
        track_env = hook_env | {'SCOPED_CURL_OWNER_BYTES':str(owner_bytes)}
        if native is not None:
            assert execute(native, 'witness') == witness
            assert execute(native, 'witness', extra_env=hook_env, stderr=b'global\n') == witness
            assert execute(native, 'failure', extra_env=hook_env | {'SCOPED_CURL_FAIL':'1'},
                           stderr=b'global\n') == failure
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(execute(launch, 'build', *flags, app).strip()))
            file = app/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
            manifest = json.loads(file.read_bytes())
            assert list(map(Path, manifest['link_inputs'])) == [archive], manifest
            assert manifest['runtime_curl_library'] is True and 'runtime_strtotime_math' not in manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            assert dynamic(exe) == {b'libcurl.so.4', b'libc.so.6'}
            assert execute(exe, 'witness', extra_env=hook_env, stderr=b'global\n') == witness
            assert execute(exe, 'witness', extra_env=track_env,
                           stderr=b'global\nowners 6/6\n') == witness
            assert execute(exe, 'failure', extra_env=hook_env | {'SCOPED_CURL_FAIL':'1'}, stderr=b'global\n') == failure
            assert execute(launch, 'run', *flags, app, '--', 'witness') == witness

        allocation = project('reserve-failure', r'''
$handle curl_handle = curl_request_init();
$alias = $handle;
try {
    take($handle, $error, $ok) = curl_request_init("pending");
    echo "unexpected";
} finally {
    if (curl_close($handle) && !curl_close($alias)) { echo "prior"; }
}
''', ('curl',), True)
        exe = Path(os.fsdecode(execute(launch, 'build', allocation).strip()))
        assert execute(exe, expected=1, stderr=b'global\ndenied\nallocation_failed\nowners 1/1\n',
                       extra_env=track_env | {'SCOPED_CURL_ALLOC_FAIL':'1'}) == b'prior'

    if options:
        acts = work/'curl options app'
        shutil.copytree(here/'options', acts)
        if args.native_options:
            assert execute(args.native_options.resolve()) == b'123|options'
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(execute(launch, 'build', *flags, acts).strip()))
            file = acts/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
            manifest = json.loads(file.read_bytes())
            assert list(map(Path, manifest['link_inputs'])) == [archive], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings'))
            assert execute(exe) == b'123|options' and dynamic(exe) == {b'libcurl.so.4', b'libc.so.6'}

    contents = archive.read_bytes()
    try:
        archive.unlink()
        execute(launch, 'run', app, '--', 'witness', expected=1, stderr=b'Missing or stale archive for runtime-curl')
        archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
        execute(launch, 'run', '--release', app, '--', 'witness', expected=1,
                stderr=b'Missing or stale archive for runtime-curl')
    finally:
        archive.write_bytes(contents)
    assert execute(launch, 'run', app, '--', 'witness') == witness
    facts = stage/'compiler/metadata/curl_lifecycle_library.json'
    facts_bytes = facts.read_bytes()
    try:
        incompatible = dict(json.loads(facts_bytes), soname='libm.so.6')
        facts.write_text(json.dumps(incompatible))
        execute(launch, 'build', app, expected=1, stderr=b'Incompatible Runtime 2 curl lifecycle target facts')
        execute(php, publisher, '--activate', expected=1, stderr=b'Incompatible Runtime 2 curl lifecycle target facts')
        assert json.loads((package/'module.json').read_bytes())['publication'] == generation
    finally:
        facts.write_bytes(facts_bytes)
    assert execute(launch, 'run', app, '--', 'witness') == witness
finally:
    detached.rename(source)

ordinary = project('core', 'echo "core";')
core_exe = Path(os.fsdecode(execute(launch, 'build', ordinary).strip()))
assert execute(core_exe) == b'core' and dynamic(core_exe) == {b'libc.so.6'}

controls = [
    ('no-selection', 'curl_init();', (), False, b'curl_init'),
    ('general-denied', 'curl_request_init();', ('curl',), False, b'curl_request_init'),
    ('reset-general-visibility', '$handle curl_handle=curl_init(); curl_request_reset($handle);',
     ('curl',), False, b'curl_request_reset'),
    ('private-denied', 'curl_native_global_init();', ('curl',), True, b'curl_native_global_init'),
    ('init-arity', 'curl_init("a", "b");', ('curl',), False, b'Argument count mismatch'),
    ('close-arity', 'curl_request_close();', ('curl',), True, b'Argument count mismatch'),
    ('invalid-default', '$handle curl_handle;', ('curl',), False, b'requires an initializer'),
]
if not general_reset:
    controls.append(('reset-general-denied', '$handle curl_handle=curl_request_init(); curl_request_reset($handle);',
                     ('curl',), True, b'curl_request_reset'))
for name, text, modules, general, error in controls:
    execute(launch, 'check', project(name, text, modules, general), expected=1, stderr=error)

relocated = work/'detached curl archive'
shutil.copytree(package, relocated)
detached_app = project('detached', r'''
$url string = "not a URL";
$handle curl_handle = lifecycle_open_url($url);
$alias = $handle;
take($valid, $failure, $ok) = lifecycle_close($alias);
if (!$ok || !$valid || lifecycle_php_close($handle)) { return 1; }
$bad = "truncated\0suffix";
take($handle, $failure, $ok) = lifecycle_open_url($bad);
if ($ok || $failure->get_message() !== "curl text option contains NUL") { return 2; }
take($handle, $ok) = lifecycle_php_open();
if (!$ok || !lifecycle_php_close($handle)) { return 3; }
echo "detached";
''', dependency={'runtime-curl':{'path':str(relocated)}})
assert execute(launch, 'run', detached_app) == b'detached'
if options:
    if headers:
        assert execute(launch, 'run', project('header-constant', 'echo CURLOPT_HTTPHEADER;', ('curl',))) == b'3'
    else:
        execute(launch, 'check', project('header-constant-denied', 'echo CURLOPT_HTTPHEADER;', ('curl',)),
                expected=1, stderr=b'CURLOPT_HTTPHEADER')
        execute(launch, 'check', project('header-overload-denied',
                '$handle curl_handle=curl_init(); $headers vector<string> = ["header"]; curl_setopt($handle, 3, $headers);', ('curl',)),
                expected=1, stderr=b'Unsupported argument type for curl_setopt')
    old_manifest = package/'module.json'
    selected = old_manifest.read_bytes()
    if args.prior_lifecycle:
        prior = args.prior_lifecycle.resolve()
        metadata = (prior/'module.json').read_bytes()
        pin = json.loads(metadata)['publication']
        assert pin == 'bfe7a19745ef7de3bf283a633da2af70f951ed8e37090e6c06040ce59ba3cb51'
        shutil.copytree(prior/pin, package/pin)
        try:
            old_manifest.write_bytes(metadata)
            assert execute(launch, 'run', app, '--', 'witness') == witness
            execute(launch, 'check', acts, expected=1, stderr=b'curl_errno')
            execute(launch, 'check', project('old-constant-denied', 'echo CURLOPT_URL;', ('curl',)),
                    expected=1, stderr=b'CURLOPT_URL')
        finally:
            old_manifest.write_bytes(selected)

    # Rebuild a disposable variant that exposes no probe interface. Invoke the
    # state assertions from an existing ordinary entry and restore the catalog.
    provider = source/'lifecycle.phs'
    original_source = provider.read_bytes()
    try:
        private = original_source.replace(b'export function lifecycle_php_open(): result_or_false<curl_handle> {',
                                          b'export function lifecycle_php_open(): result_or_false<curl_handle> {\n'
                                          b'    verify_option_state();', 1)
        assert private != original_source
        provider.write_bytes(private + (here/'option_state.phs').read_bytes())
        assert execute(php, publisher, '--activate').decode().strip() != generation
        assert execute(launch, 'run', acts) == b'123|options'
    finally:
        provider.write_bytes(original_source)
        old_manifest.write_bytes(selected)
    assert execute(launch, 'run', acts) == b'123|options'
print('curl native traces, installed profiles, archive recovery, default denial and detached interface verified')
