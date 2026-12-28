"""Verify installed general curl execution against local fixtures and a detached archive."""

import argparse
from contextlib import contextmanager
import hashlib
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
from threading import Thread

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
parser.add_argument('--native-failure', type=Path)
parser.add_argument('--native-http', type=Path)
parser.add_argument('--native-php', type=Path)
parser.add_argument('--prior-general', type=Path)
parser.add_argument('--loopback', action='store_true')
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launch = stage/'scpp'
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C', TZ='UTC', NO_PROXY='127.0.0.1', no_proxy='127.0.0.1')
body = b'capture\0binary\0with heap payload across detached sources'
(work/'body').write_bytes(body)
(work/'empty').touch()
for name in ('body', 'empty'):
    os.utime(work/name, (0, 0))
files = tuple((work/name).as_uri() for name in ('body', 'absent', 'empty'))


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, filename='main.phs', replacement=None, config=None):
    path = work/name
    path.mkdir()
    (path/'module.json').write_bytes((here/'module.json').read_bytes() if config is None else json.dumps(config).encode())
    (path/'main.phs').write_text(replacement if replacement is not None else (here/filename).read_text())
    return path


def build(project, archive, mode='debug'):
    flags = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *flags, project).strip()))
    generated = project/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_bytes())
    assert manifest['runtime_curl_library'] is True
    assert manifest['link_inputs'] == [str(archive)], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libcurl.so.4', b'libc.so.6'}
    assert not any(term in run('nm', '-u', exe) for term in (b'__cxa_throw', b'__gxx_personality', b'_Z'))
    return exe


pkg = stage/'runtime_2/curl'
if not (pkg/'module.json').exists():
    run(php, stage/'publish_curl.php', '--activate')
interface = pkg/'module.json'
selected = interface.read_bytes()
generation = json.loads(selected)['publication']
meta = json.loads((pkg/generation/'interface.json').read_bytes())
assert hashlib.sha256((pkg/generation/'interface.json').read_bytes()).hexdigest() == generation
archive = pkg/generation/(meta['archives'][0]+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
assert set(meta['records']) == {'curl_handle', 'curl_response'}
response = meta['records']['curl_response']
assert response == {'storage':'inline-readonly-managed-v1', 'fields':[
    ['status_code','int64'], ['headers','vector<string>'], ['body','string'], ['effective_url','string'],
    ['content_type','string'], ['total_time_ms','int64'], ['header_size','int64'], ['request_size','int64'],
    ['redirect_count','int64'],
]}
row = meta['functions']['lifecycle_execute']
assert row['result'] == 'result<curl_response>' and row['abi'] == 'ordinary-opaque-record-v1'
assert re.fullmatch('[a-f0-9]{64}', meta['requires']['collections'])
print('curl transfer', generation, archive.stem, meta['requires']['collections'], flush=True)
fixture = app('installed transfer')
failure_fixture = app('allocation and native failure', 'failure.phs')
php_exec = 'lifecycle_php_execute' in meta['functions']
if php_exec:
    row = meta['functions']['lifecycle_php_execute']
    assert row['result'] == 'result_or_false<string>' and row['abi'] == 'ordinary-opaque-record-v1'
    assert row['parameters'] == [{'name':'handle', 'mode':'readonly_reference', 'type':'opaque<curl_handle>'}]
    php_fixture = app('php transfer', 'php.phs')


class Server(BaseHTTPRequestHandler):
    protocol_version = "HTTP/1.1"

    def log_message(self, *_):
        pass

    def send(self, code, payload, headers=()):
        self.send_response_only(code)
        for key, value in headers:
            self.send_header(key, value)
        self.send_header('Content-Length', str(len(payload)))
        self.send_header('Connection', 'close')
        self.end_headers()
        if payload:
            self.wfile.write(payload)

    def do_GET(self):
        if self.path == '/redirect':
            self.send(302, b'', [('Location', '/status')])
        elif self.path == '/status':
            self.send(418, b'http\0error', [('Content-Type', 'application/octet-stream')])
        else:
            self.send(404, b'')

    def do_PATCH(self):
        payload = self.rfile.read(int(self.headers['Content-Length']))
        valid = self.path == '/echo' and self.headers['User-Agent'] == 'Local test agent'
        self.send(200 if valid else 400, payload)


@contextmanager
def away(path, destination):
    path.rename(destination)
    try:
        yield
    finally:
        destination.rename(path)


source = stage/'curl'
with away(source, work/'authoring source'), tempfile.TemporaryDirectory(prefix='scpp-curl-capture-') as interposer:
    hook = Path(interposer)/'capture.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    trace = {'LD_PRELOAD':str(hook), 'SCOPED_CURL_CAPTURE_COUNTER':'1'}
    fail_init = trace | {'SCOPED_CURL_EASY_FAIL':'1'}
    fail_text = trace | {'SCOPED_CURL_OUTPUT_FAIL':'1'}
    expected = run(args.native.resolve(), *files) if args.native else None
    if args.native_failure:
        assert run(args.native_failure.resolve(), files[0], stderr=b'easy 1/1 capture 0/0\n',
                   extra_env=fail_init | {'SCOPED_CURL_CAPTURE_COUNTER':''}) == b'checked|prior'
    expected_php = run(args.native_php.resolve(), *files, 'file') if args.native_php and php_exec else None
    if expected_php:
        assert run(args.native_php.resolve(), *files, 'easy', stderr=b'easy 1/1 capture 0/0\n',
                   extra_env=fail_init | {'SCOPED_CURL_CAPTURE_COUNTER':''}) == b'false|prior'
    for mode in ('debug', 'release'):
        exe = build(fixture, archive, mode)
        outcome = run(exe, *files, stderr=b'easy 3/3 capture 3/3\n', extra_env=trace)
        if expected is not None:
            assert outcome == expected, outcome
        assert body in outcome and outcome.endswith(b'detached|rollback')
        denied = build(failure_fixture, archive, mode)
        assert run(denied, files[0], stderr=b'easy 1/1 capture 2/2\n', extra_env=fail_init) == b'checked|prior'
        assert run(denied, files[0], code=1, stderr=b'output-denied\nallocation_failed\neasy 2/2 capture 2/2\n',
                   extra_env=fail_text) == b'prior'

        if php_exec:
            php_product = build(php_fixture, archive, mode)
            php_outcome = run(php_product, *files, 'file', stderr=b'easy 3/3 capture 3/3\n', extra_env=trace)
            if expected_php is not None:
                assert php_outcome == expected_php, php_outcome
            assert php_outcome.endswith(body + b'|empty|false')
            assert run(php_product, *files, 'easy', stderr=b'easy 1/1 capture 2/2\n',
                       extra_env=fail_init) == b'false|prior'

    if args.loopback:
        http = app('loopback transport', 'http.phs')
        with HTTPServer(('127.0.0.1', 0), Server) as server:
            host, port = server.server_address
            base = f'http://{host}:{port}'
            owner = Thread(target=server.serve_forever, daemon=True)
            owner.start()
            try:
                native_http = run(args.native_http.resolve(), base) if args.native_http else None
                for mode in ('debug', 'release'):
                    observed = run(build(http, archive, mode), base, stderr=b'easy 3/3 capture 3/3\n', extra_env=trace)
                    assert observed.endswith(b'http|owned')
                    if native_http is not None:
                        assert observed == native_http
            finally:
                server.shutdown()
                owner.join()

    copied = work/'detached curl archive'
    shutil.copytree(pkg, copied)
    text = (here/'main.phs').read_text()
    for public, raw in (
        ('curl_request_init()', 'lifecycle_open()'), ('curl_request_init(', 'lifecycle_open_url('),
        ('curl_request_exec(', 'lifecycle_execute('), ('curl_errno(', 'diagnostic_code('),
        ('curl_error(', 'diagnostic_text('), ('curl_setopt(', 'option_php_text('), ('curl_close(', 'lifecycle_php_close('),
        ('CURLOPT_URL', '1'),
    ):
        text = text.replace(public, raw)
    project = app('detached consumer', replacement=text, config={
        'name':'curl_detached_transfer', 'general_api':True, 'sources':['main.phs'], 'dependencies':{'runtime-curl':{'path':str(copied)}},
    })
    copied_archive = copied/generation/archive.name
    assert run(build(project, copied_archive), *files, stderr=b'easy 3/3 capture 3/3\n', extra_env=trace) == outcome


def rejection(mutate, message):
    damaged = json.loads(json.dumps(meta))
    mutate(damaged)
    encoded = json.dumps(damaged).encode()
    pin = hashlib.sha256(encoded).hexdigest()
    directory = pkg/pin
    directory.mkdir()
    (directory/'interface.json').write_bytes(encoded)
    shutil.copyfile(archive, directory/archive.name)
    interface.write_text(json.dumps({**json.loads(selected), 'publication':pin}))
    try:
        run(launch, 'check', fixture, code=1, stderr=message)
    finally:
        interface.write_bytes(selected)


rejection(lambda obj: obj['requires'].update(collections='0'*64), b'Incompatible Runtime 2 collections generation')
rejection(lambda obj: obj['requires'].pop('collections'), b'Missing Runtime 2 collection generation')
rejection(lambda obj: obj['records']['curl_response']['fields'][1].__setitem__(1, 'vector<int64>'),
          b'Invalid Runtime 2 inline record interface')
rejection(lambda obj: obj['records']['curl_response']['fields'].reverse(), b'Incompatible Runtime 2 curl lifecycle exports')
for name, text, failure in (
    ('readonly', '$h curl_handle=curl_request_init(); $r curl_response=curl_request_exec($h); $r->body="no";', b'readonly'),
    ('no-default', '$r curl_response;', b'DefaultConstructible'),
    ('no-literal', '$r curl_response=["body"=>"made"];', b'Archived field projection requires a provider value'),
    ('capture-private', 'curl_capture_word(1, 0);', b'Unknown function: curl_capture_word'),
):
    run(launch, 'check', app(name, replacement=text), code=1, stderr=failure)
assert run(launch, 'run', fixture, '--', *files) == outcome
if php_exec:
    default_php = app('normal PHP', replacement='''
$h curl_handle = curl_init();
if (is_success(curl_exec($h)) || curl_error($h) !== "curl URL is required") { return 1; }
echo "false";
''', config={'name':'curl_php_default', 'sources':['main.phs'], 'dependencies':{'runtime':{'modules':['curl']}}})
    assert run(launch, 'run', default_php) == b'false'
    assert run(launch, 'run', php_fixture, '--', *files, 'file') == php_outcome
    if args.prior_general:
        prior = args.prior_general.resolve()
        metadata = (prior/'module.json').read_bytes()
        pin = json.loads(metadata)['publication']
        assert pin == '420bb956b1f77378ebd19cd78e20df260762c71329f59fc83769a53c159ca316'
        shutil.copytree(prior/pin, pkg/pin)
        try:
            interface.write_bytes(metadata)
            assert run(launch, 'run', fixture, '--', *files) == outcome
            run(launch, 'check', default_php, code=1, stderr=b'Unknown function: curl_exec')
        finally:
            interface.write_bytes(selected)
        assert run(launch, 'run', php_fixture, '--', *files, 'file') == php_outcome

    # A disposable authoring variant reads the private cache after each PHP
    # transfer and keeps the same ordinary export inventory.
    lifecycle = source/'lifecycle.phs'
    transfer = source/'transfer.phs'
    original_lifecycle, original_transfer = lifecycle.read_text(), transfer.read_text()
    cache_probe = (here/'php_cache.phs').read_text()
    old_php = '''    if (!$ok) { return false_sentinel; }
    return $response->body;'''
    new_php = '''    $owner = curl_handle::owner($handle);
    if (!$ok) {
        if ($owner !== null && !$owner->verify_empty_cache()) {
            throw curl_lifecycle_failure("failed PHP transfer retained its cached response");
        }
        return false_sentinel;
    }
    if ($owner === null || !$owner->verify_snapshot_cache($response)) {
        throw curl_lifecycle_failure("successful PHP transfer did not cache its response");
    }
    return $response->body;'''
    assert original_transfer.count(old_php) == 1
    try:
        lifecycle.write_text(original_lifecycle.replace('    private function clear_error()', cache_probe + '    private function clear_error()', 1))
        transfer.write_text(original_transfer.replace(old_php, new_php))
        probe = run(php, stage/'publish_curl.php', '--activate').decode().strip()
        assert probe != generation
        assert run(launch, 'run', php_fixture, '--', *files, 'file') == php_outcome
    finally:
        lifecycle.write_text(original_lifecycle)
        transfer.write_text(original_transfer)
        interface.write_bytes(selected)
    assert run(launch, 'run', php_fixture, '--', *files, 'file') == php_outcome
else:
    run(launch, 'check', app('php-role', replacement='$h curl_handle=curl_init(); curl_exec($h);'),
        code=1, stderr=b'Unknown function: curl_exec')
print('curl detached response, rollback, cleanup and invalid metadata verified')
