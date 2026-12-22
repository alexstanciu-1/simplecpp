"""Local-only Curl SDK checks using fields.py's installed provider layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/curl.py WORK --sanitize

Build with SCPP_ENABLE_CURL=ON or use --disabled for an SDK without Curl.
On affected libc++abi setups add --libcxxabi-workaround for the closed-handle throw only.
"""
from hashlib import sha256
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from modules import generated
from run import ENV, ROOT, execute, run

MODULES = ('curl',)
DEP = 'curl-deps/libcurl.so'
PROGRAM = (ROOT / 'compiler/tests/fixtures/lowered_ir/curl_module/main.phs').read_text()
HEADERS = r'''
$handle curl_handle = curl_request_init("file:///proc/self/cwd/receipt.bin");
$headers vector<string> = ["X-Request: abc", "X-Long: long header bytes beyond inline capacity"];
take($stored, $error, $ok) = curl_request_setopt($handle, CURLOPT_HTTPHEADER, $headers);
if (!$ok || !$stored) { return 1; }
$headers[0] = "X-Request: invalid\0value";
take($stored, $error, $ok) = curl_request_setopt($handle, CURLOPT_HTTPHEADER, $headers);
if ($ok || $error->get_message() !== "curl header contains NUL") { return 2; }
if (curl_setopt($handle, CURLOPT_HTTPHEADER, $headers)) { return 3; }
$headers->clear();
curl_setopt($handle, CURLOPT_HTTPHEADER, $headers);
if (curl_errno($handle) !== 0) { return 4; }
$response curl_response = curl_request_exec($handle);
$rows vector<string> = $response->headers;
if (count($rows) === 0 || count($rows) !== count($response->headers)) { return 5; }
$first = $rows[0];
$rows[0] = "changed";
$again = $response->headers;
if ($again[0] !== $first) { return 6; }
if (!curl_close($handle) || $response->body !== "A\0B") { return 7; }
echo "headers";
'''


def verify(program):
    (program.parent / 'receipt.bin').write_bytes(b'A\0B')
    (program.parent / 'empty.bin').touch()
    out = run(program, cwd=program.parent)
    assert (out.stdout, out.stderr) == ('A\0B|0|A\0B', ''), out
    env = ENV
    if program.parent.name == 'instrument' and '--libcxxabi-workaround' in sys.argv:
        # The dev002 host runtime frees std::runtime_error messages allocated by operator new.
        env = dict(ENV, ASAN_OPTIONS=ENV['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
    failed = run(program, 'closed', cwd=program.parent, status=1, env=env)
    assert (failed.stdout, failed.stderr.rstrip('\n')) == ('A\0B|0', 'carrier_no_value'), failed


def headers(program):
    (program.parent / 'receipt.bin').write_bytes(b'A\0B')
    execute(program, 'headers')


def check(client, sanitized):
    sdk = client.pkg
    api = json.loads((sdk / 'interface.json').read_text())
    manifest = sdk / 'curl.module.json'
    dep = sdk / DEP
    if '--disabled' in sys.argv:
        assert 'curl' not in api['modules'] and not manifest.exists() and not dep.exists()
        client.build('disabled', PROGRAM, modules=MODULES, error='Unknown submodule: runtime::curl')
        print(client.name, 'Curl absent', flush=True)
        return
    assert json.loads(manifest.read_text())['artifacts'] == ['modules/curl/provider.a', DEP]
    assert not dep.is_symlink() and sha256(dep.read_bytes()).hexdigest() == api['files'][DEP]
    profile = api['modules']['curl']
    assert len([k for k in profile if k.startswith('constant:')]) == 40
    assert len([k for k in profile if k.startswith('overload:')]) == 9
    assert 'field:curl_response:headers' in profile
    client.build('curl', 'curl_init();', error='requires module runtime-curl')
    out, _, paths = client.build('curl', PROGRAM, modules=MODULES)
    assert sdk / 'modules/curl/provider.a' in paths and dep in paths
    verify(out / 'bin/program')
    if sanitized:
        verify(client.instrument(out, paths, sanitized))
        (out / 'instrument').rename(out / 'instrument-original')
    _, report, _ = client.build('curl', PROGRAM, modules=MODULES)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    out, _, paths = client.build('curl', HEADERS, modules=MODULES)
    headers(out / 'bin/program')
    if sanitized:
        headers(client.instrument(out, paths, sanitized))
    client.build('curl', HEADERS, error='requires module runtime-curl')
    out, _, _ = client.build('curl', HEADERS, modules=MODULES)
    fresh, _, _ = client.build('fresh', HEADERS, modules=MODULES)
    assert generated(fresh) and generated(fresh) == generated(out)
    headers(out / 'bin/program')
    original = dep.read_bytes()
    try:
        dep.unlink()
        client.build('curl', HEADERS, modules=MODULES, error='Incompatible string SDK artifact')
        dep.write_bytes(original + b' ')
        client.build('curl', HEADERS, modules=MODULES, error='Incompatible string SDK artifact')
    finally:
        dep.write_bytes(original)
    _, _, links = client.build('curl', 'echo "ordinary";')
    assert sdk / 'modules/curl/provider.a' not in links and dep not in links
    execute(out / 'bin/program', 'ordinary')
    print(client.name, 'Curl options, response fields, aliases, pins and edits passed', flush=True)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='curl-', dir=work))
    for client, sanitized in clients(work, trial):
        check(client, sanitized)


if __name__ == '__main__':
    main()
