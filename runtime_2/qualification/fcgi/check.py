"""Run the installed FastCGI provider against cgi-fcgi over a disposable Unix socket."""

import argparse
import hashlib
import json
from pathlib import Path
import shutil
import subprocess as sp
import tempfile
import time

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
client = shutil.which('cgi-fcgi')
assert client is not None, 'Expected the cgi-fcgi test client'
work.mkdir()
project = work/'app'
project.mkdir()
for name in ('main.phs', 'responder.phs', 'module.json'):
    shutil.copyfile(Path(__file__).with_name(name), project/name)

first = b'Status: 201\r\nSet-Cookie: first=1\r\nSet-Cookie: second=2\r\nContent-Type: application/json; charset=utf-8\r\nContent-Length: 3\r\n\r\na\0b'
oversize = b'Status: 413 Payload Too Large\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'
abandoned = b'Status: 500 Internal Server Error\r\nContent-Type: text/plain\r\nContent-Length: 0\r\n\r\n'


def run(*command):
    seen = sp.run(command, capture_output=True, timeout=10)
    assert (seen.returncode, seen.stderr) == (0, b''), (command, seen)
    return seen.stdout


def exchange(socket, payload):
    env = {'REQUEST_METHOD': 'POST', 'REQUEST_URI': '/mounted?key=s', 'QUERY_STRING': 'key=s',
           'CONTENT_LENGTH': str(len(payload)), 'HTTP_X_SAMPLE': 'abc'}
    seen = sp.run([client, '-bind', '-connect', str(socket)], input=payload, env=env,
                  capture_output=True, timeout=3)
    assert (seen.returncode, seen.stderr) == (0, b''), seen
    return seen.stdout

package = stage/'runtime_2/fcgi'
selection = package/'module.json'
selected = selection.read_bytes()
pin = json.loads(selected)['publication']
interface = package/pin/'interface.json'
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
source = stage/'fcgi'
detached = work/'detached provider source'
source.rename(detached)
try:
    for mode in ['debug', 'release']:
        options = ['--release'] if mode == 'release' else []
        program = Path(run(stage/'scpp', 'build', *options, project).decode().strip())
        rendered = project/'.scpp'/mode/'compiler/generated/llvm-manifest.json'
        manifest = json.loads(rendered.read_bytes())
        assert manifest.get('runtime_fcgi_library'), manifest
        assert len(manifest['link_inputs']) == 1 and '/runtime_2/fcgi/' in manifest['link_inputs'][0], manifest
        assert not any(manifest.get(field) for field in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
        linked = run('readelf', '-d', program)
        assert b'[libfcgi.so.0]' in linked and b'libstdc++' not in linked
        with tempfile.TemporaryDirectory(prefix='scpp-fcgi-app.') as path:
            socket = Path(path)/'application.sock'
            with sp.Popen([program, socket], stdout=sp.PIPE, stderr=sp.PIPE) as serving:
                try:
                    for _ in range(100):
                        if socket.exists() or serving.poll() is not None:
                            break
                        time.sleep(.01)
                    assert socket.exists(), serving.communicate(timeout=2)
                    assert exchange(socket, b'a\0b') == first
                    assert exchange(socket, b'a' * 16385) == oversize
                    assert exchange(socket, b'') == abandoned
                    assert exchange(socket, b'') == abandoned
                    out, errors = serving.communicate(timeout=3)
                    assert (serving.returncode, out, errors) == (0, b'verified', b''), (serving.returncode, out, errors)
                    assert not socket.exists()
                finally:
                    if serving.poll() is None:
                        serving.kill()
        print(mode, 'verified')
finally:
    detached.rename(source)

manifest = project/'module.json'
original = manifest.read_bytes()
try:
    manifest.write_text(json.dumps(json.loads(original) | {'general_api': False}))
    seen = sp.run([stage/'scpp', 'check', project], capture_output=True, timeout=10)
    assert seen.returncode == 1 and b'Unknown function: fcgi_request_read' in seen.stderr, seen
finally:
    manifest.write_bytes(original)

bad = json.loads(interface.read_bytes())
bad['records']['fcgi_request']['fields'].reverse()
encoded = json.dumps(bad).encode()
bad_pin = hashlib.sha256(encoded).hexdigest()
folder = package/bad_pin
folder.mkdir(exist_ok=True)
(folder/'interface.json').write_bytes(encoded)
for digest in bad['archives']:
    shutil.copyfile(package/pin/(digest + '.a'), folder/(digest + '.a'))
try:
    selection.write_text(json.dumps(json.loads(selected) | {'publication': bad_pin}))
    seen = sp.run([stage/'scpp', 'check', project], capture_output=True, timeout=10)
    assert seen.returncode == 1 and b'Incompatible Runtime 2 FastCGI request fields' in seen.stderr, seen
finally:
    selection.write_bytes(selected)
run(stage/'scpp', 'build', project)
print('FastCGI archive and source surfaces verified')
