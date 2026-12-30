"""Qualify mixed curl options under the isolated packed-history SDK."""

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
parser.add_argument('stage', type=Path, help='packed-history SDK with curl and JSON activated')
parser.add_argument('prior', type=Path, help='materialized v5 SDK with curl and JSON activated')
parser.add_argument('stock', type=Path, help='stock SDK with curl activated')
parser.add_argument('work', type=Path)
parser.add_argument('native_options', type=Path)
parser.add_argument('native_history', type=Path)
args = parser.parse_args()
stage, prior, stock, work, native_options, native_history = (
    getattr(args, key).resolve() for key in ('stage', 'prior', 'stock', 'work', 'native_options', 'native_history'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', NO_PROXY='127.0.0.1', no_proxy='127.0.0.1', LC_ALL='C')


def run(*command, code=0, stderr=b''):
    seen = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


class Server(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_POST(self):
        body = self.rfile.read(int(self.headers['Content-Length']))
        prefix = 'X-Curl-Proof-'
        rows = [f'{name[len(prefix):]}:{value}' for name, value in self.headers.raw_items() if name.startswith(prefix)]
        text = f'{self.command}|{"|".join(rows) or "none"}|'.encode('ascii') + body
        self.send_response_only(200)
        self.send_header('Content-Length', str(len(text)))
        self.end_headers()
        self.wfile.write(text)


def package(path):
    selection = (path/'module.json').read_bytes()
    pin = json.loads(selection)['publication']
    interface = (path/pin/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == pin
    meta = json.loads(interface)
    digest, = meta['archives']
    archive = path/pin/(digest+'.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return selection, meta, archive


pkg = stage/'runtime_2/curl'
selection, meta, archive = package(pkg)
old_curl = prior/'runtime_2/curl'
old_selection, old_meta, old_archive = package(old_curl)
_, stock_meta, _ = package(stock/'runtime_2/curl')
json_pkg = stage/'runtime_2/json'
json_selection, json_meta, json_archive = package(json_pkg)
old_json = prior/'runtime_2/json'
old_json_selection, old_json_meta, old_json_archive = package(old_json)
assert meta['value_abis'] == json_meta['value_abis'] != old_meta['value_abis'] == old_json_meta['value_abis']
assert stock_meta['value_abis'] not in (meta['value_abis'], old_meta['value_abis'])
assert meta['target'] == old_meta['target'] == stock_meta['target'] == 'Linux-x86_64-lp64-tagged-v1'
assert set(meta['records']) == set(old_meta['records']) == set(stock_meta['records'])
assert {key:value for key, value in meta['functions'].items() if key != 'option_php_mixed'} == old_meta['functions']
assert {key:value for key, value in old_meta['functions'].items() if not key.startswith('information_')} == stock_meta['functions']
row = meta['functions']['option_php_mixed']
assert row['parameters'] == [
    {'name':'handle', 'mode':'readonly_reference', 'type':'opaque<curl_handle>'},
    {'name':'option', 'mode':'value', 'type':'int64'},
    {'name':'value', 'mode':'value', 'type':'mixed'},
] and row['result'] == 'bool' and row['abi'] == 'ordinary-opaque-record-v1'


def project(directory, target, files):
    path = work/target
    path.mkdir()
    for name in files:
        shutil.copyfile(directory/name, path/name)
    return path


app = project(here, 'installed mixed options', ('module.json', 'main.phs', 'dispatch.phs'))
history = project(here/'history', 'installed decoded history', ('module.json', 'main.phs'))
detached_pkg = work/'detached curl archive'
detached_pkg.mkdir()
(detached_pkg/'module.json').write_bytes(selection)
shutil.copytree(archive.parent, detached_pkg/archive.parent.name)
detached_archive = detached_pkg/archive.parent.name/archive.name

renames = {'curl_request_init':'lifecycle_open', 'curl_request_exec':'lifecycle_execute', 'curl_exec':'lifecycle_php_execute',
           'curl_close':'lifecycle_php_close', 'curl_errno':'diagnostic_code', 'curl_error':'diagnostic_text',
           'curl_request_getinfo':'information_checked', 'curl_setopt':'option_php_mixed'}
constants = {'CURLOPT_URL':1, 'CURLOPT_HTTPHEADER':3, 'CURLOPT_POSTFIELDS':5, 'CURLOPT_TIMEOUT':7, 'CURLOPT_POST':4, 'CURLINFO_RESPONSE_CODE':101}


def detached_project(subject, name):
    path = work/name
    path.mkdir()
    config = json.loads((subject/'module.json').read_bytes())
    deps = {'runtime-curl':{'path':str(detached_pkg)}}
    if subject == history:
        deps['runtime'] = {'modules':['json']}
    (path/'module.json').write_text(json.dumps({**config, 'dependencies':deps}))
    for name in config['sources']:
        source = (subject/name).read_text()
        for public, raw in renames.items():
            source = source.replace(public+'(', raw+'(')
        for constant, value in constants.items():
            source = source.replace(constant, str(value))
        (path/name).write_text(source)
    return path


detached = detached_project(app, 'detached mixed options')
detached_history = detached_project(history, 'detached decoded history')


def verify(subject, pins, expected, *args):
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        exe = Path(os.fsdecode(run(stage/'scpp', 'build', *flags, subject).strip()))
        manifest = json.loads((subject/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_bytes())
        assert manifest['runtime_curl_library'] and set(map(Path, manifest['link_inputs'])) == set(pins), manifest
        assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
        assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libcurl.so.4', b'libc.so.6'}
        assert run(exe, *args) == expected


with HTTPServer(('127.0.0.1', 0), Server) as server:
    host, port = server.server_address
    url = f'http://{host}:{port}/'
    owner = Thread(target=server.serve_forever, daemon=True)
    owner.start()
    try:
        expected = run(native_options, url)
        assert expected == b'POST|Z:first|A:second|Z:third|A\0B\nrollback|empty|closed'
        verify(app, [archive], expected, url)
        verify(detached, [detached_archive], expected, url)
    finally:
        server.shutdown()
        owner.join()

observed = run(native_history)
assert b'empty object|1|0||{}\n' in observed and b'removed object|0|43|unsupported curl option value|{}\n' in observed
assert b'numeric JSON object|1|0||{"0":"X-Test: numeric"}\n' in observed
verify(history, [json_archive, archive], observed)
verify(detached_history, [json_archive, detached_archive], observed)

producer = work/'old detached mutator source'
producer.mkdir()
(producer/'module.json').write_text('{"name":"previous-boxed-remover","kind":"library","sources":["remove.phs"]}')
(producer/'remove.phs').write_text('export function prior_remove(mixed &$value): bool { return $value->remove(0); }')
old_build = Path(os.fsdecode(run(prior/'scpp', 'build', producer).strip()))
old_mutator = work/'old detached mutator archive'
shutil.copytree(old_build, old_mutator)
shutil.rmtree(producer)
_, mutator_meta, _ = package(old_mutator)
assert mutator_meta['value_abis'] == old_meta['value_abis']
previous = work/'old ABI witness'
previous.mkdir()
(previous/'module.json').write_text(json.dumps({'name':'prior_curl_history','entry':'main.phs','general_api':True,
    'dependencies':{'runtime':{'modules':['curl','json']},'previous-boxed-remover':{'path':str(old_mutator)}}}))
(previous/'main.phs').write_text('''
$handle curl_handle=curl_request_init();
$input mixed=json_decode_mixed("{\\"0\\":\\"X-Test: numeric\\"}");
if (!prior_remove($input) || !curl_setopt($handle,CURLOPT_HTTPHEADER,["X-Test: typed"])
    || !is_success(curl_request_reset($handle)) || !is_bool(curl_getinfo($handle))) { return 61; }
$text string=json_encode($input);
echo $text;
''')
for flags in [(), ('--release',)]:
    assert run(prior/'scpp', 'run', *flags, previous) == b'{}'
    run(stage/'scpp', 'check', *flags, previous, code=1, stderr=b'Incompatible canonical value ABI: previous-boxed-remover')
run(prior/'scpp', 'check', app, code=1, stderr=b'Unsupported argument type for curl_setopt')


def reject_cross_selection(sdk, kind, current, other, other_archive):
    package_root = sdk/'runtime_2'/kind
    module = package_root/'module.json'
    shutil.copytree(other_archive.parent, package_root/other_archive.parent.name, dirs_exist_ok=True)
    try:
        module.write_bytes(other)
        run(sdk/'scpp', 'check', history, code=1, stderr=f'Incompatible canonical value ABI: runtime-{kind}'.encode())
    finally:
        module.write_bytes(current)


reject_cross_selection(stage, 'curl', selection, old_selection, old_archive)
reject_cross_selection(stage, 'json', json_selection, old_json_selection, old_json_archive)
reject_cross_selection(prior, 'curl', old_selection, selection, archive)
assert run(stage/'scpp', 'run', '--release', history) == observed
print(f'packed-history curl {archive.parent.name} {archive.stem}')
print(f'packed-history JSON {json_archive.parent.name} {json_archive.stem}')
print(f'old remover {json.loads((old_mutator/"module.json").read_bytes())["publication"]}')
