"""Compare installed general reset with the preview, including its private cache."""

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
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path)
parser.add_argument('prior', type=Path, help='earlier stock package with header-list and PHP reset roles')
args = parser.parse_args()
stage, work, native, prior = (getattr(args, name).resolve() for name in ('stage', 'work', 'native', 'prior'))
work.mkdir()
launch = stage/'scpp'
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C', TZ='UTC', NO_PROXY='127.0.0.1', no_proxy='127.0.0.1')


def run(*command, code=0, stderr=b''):
    seen = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=30)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


class Server(BaseHTTPRequestHandler):
    def log_message(self, *_):
        pass

    def do_GET(self):
        payload = self.headers.get('X-Curl-Proof', 'none').encode('ascii')
        self.send_response_only(200)
        self.send_header('Content-Length', str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)


pkg = stage/'runtime_2/curl'
module = pkg/'module.json'
if not module.exists():
    run(php, stage/'publish_curl.php', '--activate')
valid = module.read_bytes()
generation = json.loads(valid)['publication']
encoded = (pkg/generation/'interface.json').read_bytes()
assert hashlib.sha256(encoded).hexdigest() == generation
meta = json.loads(encoded)
row = meta['functions']['lifecycle_reset']
assert row['parameters'] == [{'name':'handle', 'mode':'readonly_reference', 'type':'opaque<curl_handle>'}]
assert row['result'] == 'result<bool_t>' and row['abi'] == 'ordinary-opaque-record-v1'
archive = pkg/generation/(meta['archives'][0]+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

project = work/'installed reset consumer'
project.mkdir()
for filename in ('module.json', 'main.phs', 'alias.phs'):
    shutil.copyfile(here/filename, project/filename)

old = work/'prior PHP reset consumer'
old.mkdir()
config = json.loads((here/'module.json').read_bytes())
(old/'module.json').write_text(json.dumps({**config, 'general_api':False, 'sources':['main.phs']}))
(old/'main.phs').write_text('''
$handle curl_handle=curl_init();
if (!curl_setopt($handle, CURLOPT_HTTPHEADER, ["X-Curl-Proof: original"]) || !curl_reset($handle)) { return 61; }
echo "old PHP reset";
''')
prior_selection = (prior/'module.json').read_bytes()
prior_pin = json.loads(prior_selection)['publication']
assert generation != prior_pin
shutil.copytree(prior/prior_pin, pkg/prior_pin, dirs_exist_ok=True)

source = stage/'curl/lifecycle.phs'
original = source.read_text()
original_reset = '''export function lifecycle_reset(const curl_handle &$handle): result<bool> {
    $state = curl_handle::owner($handle);
    if ($state === null) { return curl_lifecycle_failure("invalid or closed curl handle"); }
    return $state->reset();
}'''
observed_reset = original_reset.replace('    return $state->reset();', '''    $had_cache = $state->has_cached_response();
    $result = $state->reset();
    if (is_success($result) && $state->has_cached_response()) {
        throw new Exception("general reset retained the curl cache");
    }
    if ($had_cache && is_success($result)) { echo "cache-cleared\\n"; }
    return $result;''')
assert original.count(original_reset) == 1
instrumented = original.replace(original_reset, observed_reset).replace(
    '    private function clear_error()', '''    public function has_cached_response(): bool {
        return $this->response !== null;
    }

    private function clear_error()''', 1)

with HTTPServer(('127.0.0.1', 0), Server) as server:
    host, port = server.server_address
    url = f'http://{host}:{port}/'
    owner = Thread(target=server.serve_forever, daemon=True)
    owner.start()
    try:
        expected = run(native, url)
        assert expected == b'reset|alias|headers|snapshot|checked'
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            exe = Path(os.fsdecode(run(launch, 'build', *flags, project).strip()))
            manifest = json.loads((project/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_bytes())
            assert manifest['runtime_curl_library'] and manifest['link_inputs'] == [str(archive)], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
            assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libcurl.so.4', b'libc.so.6'}
            assert run(exe, url) == expected

        try:
            module.write_bytes(prior_selection)
            assert run(launch, 'run', old) == b'old PHP reset'
            run(launch, 'check', project, code=1, stderr=b'Unknown function: curl_request_reset')
        finally:
            module.write_bytes(valid)
        assert run(launch, 'run', project, '--', url) == expected

        try:
            source.write_text(instrumented)
            probe = os.fsdecode(run(php, stage/'publish_curl.php', '--activate').strip())
            probe_meta = json.loads((pkg/probe/'interface.json').read_bytes())
            assert probe != generation and probe_meta['functions'] == meta['functions']
            for flags in [(), ('--release',)]:
                assert run(launch, 'run', *flags, project, '--', url) == b'cache-cleared\n' + expected
        finally:
            source.write_text(original)
            module.write_bytes(valid)
        assert run(launch, 'run', project, '--release', '--', url) == expected
    finally:
        server.shutdown()
        owner.join()
print(f'curl general reset {generation} {archive.stem}')
