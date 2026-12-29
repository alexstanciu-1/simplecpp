"""Compare installed v5 curl information, detached delivery and SDK ABI isolation."""

import argparse
import hashlib
from http.server import BaseHTTPRequestHandler, HTTPServer
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
from threading import Thread


here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='relocated materialized v5 SDK with curl activated')
parser.add_argument('stock', type=Path, help='relocated stock SDK with curl activated')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path)
parser.add_argument('prior_v5', type=Path, help='previous v5 package with no information roles')
parser.add_argument('prior_stock', type=Path, help='previous stock package with no information roles')
args = parser.parse_args()
stage, stock, work, native, prior_v5, prior_stock = (
    getattr(args, key).resolve() for key in ('stage', 'stock', 'work', 'native', 'prior_v5', 'prior_stock'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C', TZ='UTC', NO_PROXY='127.0.0.1', no_proxy='127.0.0.1')


def run(*command, code=0, stderr=b''):
    seen = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


class Server(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *_):
        pass

    def do_GET(self):
        if self.path == '/redirect':
            self.send_response_only(302)
            self.send_header('Location', '/status')
            payload = b''
        else:
            self.send_response_only(418)
            self.send_header('Content-Type', 'application/octet-stream')
            payload = b'http\0error|' + self.headers.get('X-Curl-Proof', 'none').encode('ascii')
        self.send_header('Content-Length', str(len(payload)))
        self.send_header('Connection', 'close')
        self.end_headers()
        self.wfile.write(payload)


def package(path):
    selection = (path/'module.json').read_bytes()
    pin = json.loads(selection)['publication']
    interface = (path/pin/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    meta = json.loads(interface)
    digest, = meta['archives']
    archive = path/pin/(digest+'.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return selection, pin, meta, archive


pkg = stage/'runtime_2/curl'
module = pkg/'module.json'
valid, pin, meta, archive = package(pkg)
stock_pkg = stock/'runtime_2/curl'
stock_selection, stock_pin, stock_meta, _ = package(stock_pkg)
old_v5_selection, old_v5_pin, old_v5_meta, _ = package(prior_v5)
old_stock_selection, old_stock_pin, old_stock_meta, _ = package(prior_stock)
assert meta['value_abis'] == old_v5_meta['value_abis'] != stock_meta['value_abis'] == old_stock_meta['value_abis']
assert meta['requires'] == old_v5_meta['requires'] != stock_meta['requires'] == old_stock_meta['requires']
assert {other['target'] for other in (meta, stock_meta, old_v5_meta, old_stock_meta)} == {'Linux-x86_64-lp64-tagged-v1'}
assert set(meta['services']) >= {'boxed-table-archive-v1', 'authored-result-mixed', 'curl-lifecycle-companion'}
assert not {'boxed-table-archive-v1', 'authored-result-mixed'}.intersection(stock_meta['services'])
added = {'information_checked':'result<mixed>', 'information_php_select':'mixed', 'information_php_all':'mixed'}
functions = meta['functions']
assert {key:row for key, row in functions.items() if key not in added} == old_v5_meta['functions'] == stock_meta['functions'] == old_stock_meta['functions']
for name, result in added.items():
    row = functions[name]
    operands = [{'name':'handle', 'mode':'readonly_reference', 'type':'opaque<curl_handle>'}]
    if name != 'information_php_all':
        operands.append({'name':'selector', 'mode':'value', 'type':'int64'})
    assert row['parameters'] == operands and row['result'] == result and row['abi'] == 'ordinary-opaque-record-v1'

cfg = json.loads((here/'module.json').read_bytes())
app = work/'installed information'
app.mkdir()
for filename in ('module.json', 'main.phs', 'query.phs'):
    shutil.copyfile(here/filename, app/filename)

detached_pkg = work/'detached ordinary archive'
detached_pkg.mkdir()
(detached_pkg/'module.json').write_bytes(valid)
shutil.copytree(pkg/pin, detached_pkg/pin)
detached_archive = detached_pkg/pin/archive.name
detached = work/'detached information'
detached.mkdir()
(detached/'module.json').write_text(json.dumps({**cfg, 'dependencies':{'runtime-curl':{'path':str(detached_pkg)}}}))
query = (here/'query.phs').read_text()
query = query.replace('curl_request_getinfo(', 'information_checked(')
query = query.replace('curl_getinfo($handle, $selector)', 'information_php_select($handle, $selector)')
(detached/'query.phs').write_text(query.replace('curl_getinfo($handle)', 'information_php_all($handle)'))
source = (here/'main.phs').read_text()
source = source.replace('curl_setopt($alias, CURLOPT_FOLLOWLOCATION', 'option_php_boolean($alias, CURLOPT_FOLLOWLOCATION')
for public, raw in (
    ('curl_request_init', 'lifecycle_open_url'), ('curl_request_exec', 'lifecycle_execute'),
    ('curl_request_reset', 'lifecycle_reset'), ('curl_request_setopt', 'option_headers'),
    ('curl_exec', 'lifecycle_php_execute'), ('curl_close', 'lifecycle_php_close'),
    ('curl_setopt', 'option_php_text'), ('curl_errno', 'diagnostic_code'), ('curl_error', 'diagnostic_text'),
):
    source = source.replace(public+'(', raw+'(')
for name, value in {
    'CURLOPT_URL':1, 'CURLOPT_HTTPHEADER':3, 'CURLOPT_FOLLOWLOCATION':9,
    'CURLINFO_HTTP_CODE':101, 'CURLINFO_RESPONSE_CODE':101, 'CURLINFO_EFFECTIVE_URL':102,
    'CURLINFO_CONTENT_TYPE':103, 'CURLINFO_TOTAL_TIME_MS':104, 'CURLINFO_HEADER_SIZE':105,
    'CURLINFO_REQUEST_SIZE':106, 'CURLINFO_REDIRECT_COUNT':107,
}.items():
    source = source.replace(name, str(value))
(detached/'main.phs').write_text(source)

previous = work/'prior reset and headers client'
previous.mkdir()
(previous/'module.json').write_text(json.dumps({**cfg, 'sources':['main.phs']}))
(previous/'main.phs').write_text('''
$handle curl_handle=curl_request_init();
if (!curl_setopt($handle, CURLOPT_HTTPHEADER, ["X-Curl-Proof: original"]) || !is_success(curl_request_reset($handle))) { return 61; }
echo "prior headers and reset";
''')

denied = work/'information role denial'
denied.mkdir()
(denied/'module.json').write_bytes((previous/'module.json').read_bytes())


def deny_information(sdk):
    for role, arguments in [('curl_request_getinfo', '$handle,101'), ('curl_getinfo', '$handle')]:
        (denied/'main.phs').write_text(f'$handle curl_handle=curl_request_init(); {role}({arguments});')
        run(sdk/'scpp', 'check', denied, code=1, stderr=f'Unknown function: {role}'.encode())


def compile_app(sdk, project, mode, flags, link):
    exe = Path(os.fsdecode(run(sdk/'scpp', 'build', *flags, project).strip()))
    manifest = json.loads((project/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_bytes())
    assert manifest['runtime_curl_library'] and manifest['link_inputs'] == [str(link)], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libcurl.so.4', b'libc.so.6'}
    return exe


body = work/'local body'
body.write_bytes(b'capture\0body')
with HTTPServer(('127.0.0.1', 0), Server) as server:
    host, port = server.server_address
    url = f'http://{host}:{port}'
    owner = Thread(target=server.serve_forever, daemon=True)
    owner.start()
    try:
        parameters = (body.as_uri(), (work/'absent').as_uri(), url+'/redirect', url+'/status')
        expected = run(native, *parameters)
        assert expected == (b'http_code|response_code|effective_url|content_type|total_time_ms|header_size|request_size|'
                            b'redirect_count|typed|false|alias|owned|rollback|headers|reset|closed')
        authoring = stage/'curl'
        parked = work/'detached authoring source'
        authoring.rename(parked)
        try:
            for mode, flags in [('debug', ()), ('release', ('--release',))]:
                assert run(compile_app(stage, app, mode, flags, archive), *parameters) == expected
                assert run(compile_app(stage, detached, mode, flags, detached_archive), *parameters) == expected
        finally:
            parked.rename(authoring)

        stock_module = stock_pkg/'module.json'
        for origin, generation, destination in (
            (prior_v5, old_v5_pin, pkg), (prior_stock, old_stock_pin, stock_pkg),
            (pkg, pin, stock_pkg), (stock_pkg, stock_pin, pkg),
        ):
            shutil.copytree(origin/generation, destination/generation, dirs_exist_ok=True)
        try:
            for sdk, selector, earlier in ((stage, module, old_v5_selection), (stock, stock_module, old_stock_selection)):
                selector.write_bytes(earlier)
                assert run(sdk/'scpp', 'run', previous) == b'prior headers and reset'
                deny_information(sdk)
            stock_module.write_bytes(stock_selection)
            assert run(stock/'scpp', 'run', previous) == b'prior headers and reset'
            deny_information(stock)
            for sdk, selector, wrong in ((stage, module, stock_selection), (stock, stock_module, valid)):
                selector.write_bytes(wrong)
                run(sdk/'scpp', 'check', previous, code=1, stderr=b'Incompatible canonical value ABI')
        finally:
            module.write_bytes(valid)
            stock_module.write_bytes(stock_selection)

        (denied/'main.phs').write_text('''
$handle curl_handle=curl_init();
$value mixed="local";
curl_setopt($handle, CURLOPT_URL, $value);
''')
        run(stage/'scpp', 'check', denied, code=1, stderr=b'Unsupported argument type for curl_setopt')

        damaged = json.loads(json.dumps(meta))
        damaged['functions']['information_php_select']['result'] = 'int64'
        encoded = json.dumps(damaged).encode()
        bad_pin = hashlib.sha256(encoded).hexdigest()
        bad = pkg/bad_pin
        bad.mkdir(exist_ok=True)
        (bad/'interface.json').write_bytes(encoded)
        shutil.copyfile(archive, bad/archive.name)
        try:
            module.write_text(json.dumps({**json.loads(valid), 'publication':bad_pin}))
            run(stage/'scpp', 'check', app, code=1, stderr=b'Incompatible Runtime 2 curl lifecycle exports')
        finally:
            module.write_bytes(valid)
        assert run(stage/'scpp', 'run', app, '--', *parameters) == expected
    finally:
        server.shutdown()
        owner.join()
print(f'curl v5 information {pin} {archive.stem}')
