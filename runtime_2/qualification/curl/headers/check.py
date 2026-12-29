"""Qualify installed curl request headers against a local receiver and native preview."""

import argparse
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
parser.add_argument('native', type=Path)
parser.add_argument('prior', type=Path, help='earlier stock curl package without header-list exports')
args = parser.parse_args()
stage, work, native, prior = (getattr(args, name).resolve() for name in ('stage', 'work', 'native', 'prior'))
work.mkdir()
launch = stage/'scpp'
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C', TZ='UTC', NO_PROXY='127.0.0.1', no_proxy='127.0.0.1')


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


class Server(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *_):
        pass

    def do_GET(self):
        prefix = 'X-Curl-Proof-'
        headers = [f'{name[len(prefix):]}:{value}' for name, value in self.headers.raw_items() if name.startswith(prefix)]
        payload = ('|'.join(headers) or 'none').encode('ascii')
        self.send_response_only(200)
        self.send_header('Content-Length', str(len(payload)))
        self.send_header('Connection', 'close')
        self.end_headers()
        self.wfile.write(payload)


pkg = stage/'runtime_2/curl'
if not (pkg/'module.json').exists():
    run(os.getenv('PHP', 'php8.5'), stage/'publish_curl.php', '--activate')
module = pkg/'module.json'
valid = module.read_bytes()
generation = json.loads(valid)['publication']
encoded = (pkg/generation/'interface.json').read_bytes()
assert hashlib.sha256(encoded).hexdigest() == generation
meta = json.loads(encoded)
archive = pkg/generation/(meta['archives'][0]+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
for export, result in [('option_headers', 'result<bool_t>'), ('option_php_headers', 'bool')]:
    row = meta['functions'][export]
    assert row['result'] == result and row['abi'] == 'ordinary-opaque-record-v1', row
    assert row['parameters'] == [
        {'name':'handle', 'mode':'readonly_reference', 'type':'opaque<curl_handle>'},
        {'name':'option', 'mode':'value', 'type':'int64'},
        {'name':'value', 'mode':'readonly_reference', 'type':'vector<string>'},
    ], row

project = work/'installed header consumer'
project.mkdir()
for file in ('main.phs', 'module.json'):
    shutil.copyfile(here/file, project/file)

staging = work/'failed staged option'
staging.mkdir()
shutil.copyfile(here/'module.json', staging/'module.json')
shutil.copyfile(here/'staging_failure.phs', staging/'main.phs')

normal = b'Z:first|A:second|Z:third\nrollback|A:replacement\nclear|reset|close'


def verify(executable, url, trace):
    assert run(executable, url, 'normal', stderr=b'easy 5/5 headers 9/9 denied 0\n', extra_env=trace) == normal
    assert run(executable, url, 'fault', stderr=b'easy 6/6 headers 10/10 denied 1\n',
               extra_env=trace | {'SCOPED_CURL_HEADER_FAIL':'1'}) == b'partial|' + normal


with tempfile.TemporaryDirectory(prefix='scpp-curl-headers-') as interposer, HTTPServer(('127.0.0.1', 0), Server) as server:
    hook = Path(interposer)/'headers.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    trace = {'LD_PRELOAD':str(hook)}
    host, port = server.server_address
    url = f'http://{host}:{port}/'
    owner = Thread(target=server.serve_forever, daemon=True)
    owner.start()
    try:
        verify(native, url, trace)
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(run(launch, 'build', *flags, project).strip()))
            manifest = json.loads((project/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_bytes())
            assert manifest['runtime_curl_library'] and manifest['link_inputs'] == [str(archive)], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
            assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libcurl.so.4', b'libc.so.6'}
            verify(exe, url, trace)
            failed = Path(os.fsdecode(run(launch, 'build', *flags, staging).strip()))
            assert run(failed, url, code=1, stderr=b'allocation_failed\nstage 2 denied 1 released 1\neasy 1/1 headers 1/1 denied 0\n',
                       extra_env=trace | {'SCOPED_CURL_HEADER_STAGE_FAIL':'1'}) == b'stage-arm\nZ:prior'

        prior_selection = (prior/'module.json').read_bytes()
        prior_pin = json.loads(prior_selection)['publication']
        assert prior_pin != generation
        shutil.copytree(prior/prior_pin, pkg/prior_pin, dirs_exist_ok=True)
        scalar = work/'previous scalar client'
        scalar.mkdir()
        shutil.copyfile(here/'module.json', scalar/'module.json')
        (scalar/'main.phs').write_text('''
$handle curl_handle = curl_init();
if (!curl_setopt($handle, CURLOPT_URL, "file:///dev/null") || !curl_reset($handle) || !curl_close($handle)) { return 1; }
echo "old scalar";
''')
        try:
            module.write_bytes(prior_selection)
            assert run(launch, 'run', scalar) == b'old scalar'
            run(launch, 'check', project, code=1, stderr=b'Unsupported argument type for curl_request_setopt')
        finally:
            module.write_bytes(valid)
        assert run(launch, 'run', project, '--', url, 'normal') == normal
    finally:
        server.shutdown()
        owner.join()
print(f'curl headers {generation} {archive.stem}')
