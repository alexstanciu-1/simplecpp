"""Run the installed FastCGI provider against cgi-fcgi over a disposable Unix socket."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess as sp
import tempfile
import time

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native-failure', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
client = shutil.which('cgi-fcgi')
assert client is not None, 'Expected the cgi-fcgi test client'
work.mkdir()
project = work/'app'
project.mkdir()
for name in ('main.phs', 'responder.phs', 'module.json'):
    shutil.copyfile(Path(__file__).with_name(name), project/name)

failure_project = work/'failure app'
failure_project.mkdir()
shutil.copyfile(Path(__file__).with_name('failure.phs'), failure_project/'main.phs')
configuration = json.loads((project/'module.json').read_bytes()) | {'sources':['main.phs']}
(failure_project/'module.json').write_text(json.dumps(configuration))
fault = work/'fcgi_fault.so'
include = os.environ.get('SCPP_FCGI_INCLUDE')
includes = ['-I', include] if include else []
sp.run(['clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-shared', '-fPIC', *includes,
        Path(__file__).with_name('fault.c'), '-o', fault], check=True)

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

def wait_for_socket(serving, socket):
    for _ in range(100):
        if socket.exists() or serving.poll() is not None:
            break
        time.sleep(.01)
    assert socket.exists(), serving.communicate(timeout=2)


def failures(program):
    assert run(program, 'source', 'unused') == b'caught:application failure|finally'
    cases = (
        ('occupied', b'finally', b'FastCGI bind: Address already in use', None),
        ('listen-denied', b'finally', b'FastCGI listen: Permission denied', None),
        ('poll', b'retry|closed|finally', b'FastCGI poll: Input/output error', None),
        ('poll-interrupt', b'retry|closed|returned|finally', b'', None),
        ('relative', b'finally', b'invalid FastCGI socket path or body limit', None),
        ('retired', b'closed|finally', b'FastCGI exchange has finished', abandoned),
        ('busy', b'closed|finally', b'FastCGI listener has an active exchange', abandoned),
        ('status', b'closed|finally', b'invalid FastCGI response status', abandoned),
        ('write', b'closed|finally', b'FastCGI response write failed', b''),
    )
    for mode, stdout, diagnostic, response in cases:
        with tempfile.TemporaryDirectory(prefix='scpp-fcgi-failure.') as path:
            socket = Path(path)/'application.sock'
            env = dict(os.environ, LC_ALL='C')
            if mode in ('write', 'listen-denied', 'poll', 'poll-interrupt'):
                env.update(LD_PRELOAD=str(fault), SCPP_FCGI_FAULT=mode)
            if mode == 'occupied':
                socket.write_bytes(b'leave this file in place\0')
            with sp.Popen([program, mode, socket], env=env, stdout=sp.PIPE, stderr=sp.PIPE) as serving:
                try:
                    if response is not None:
                        wait_for_socket(serving, socket)
                        assert exchange(socket, b'') == response, mode
                    out, errors = serving.communicate(timeout=3)
                    expected = (1, stdout, diagnostic+b'\n') if diagnostic else (0, stdout, b'')
                    assert (serving.returncode, out, errors) == expected, (mode, serving.returncode, out, errors)
                    if mode == 'occupied':
                        assert socket.read_bytes() == b'leave this file in place\0'
                    else:
                        assert not socket.exists(), mode
                finally:
                    if serving.poll() is None:
                        serving.kill()


if args.native_failure:
    failures(args.native_failure.resolve())


package = stage/'runtime_2/fcgi'
selection = package/'module.json'
selected = selection.read_bytes()
pin = json.loads(selected)['publication']
interface = package/pin/'interface.json'
assert hashlib.sha256(interface.read_bytes()).hexdigest() == pin
archive_pin, = json.loads(interface.read_bytes())['archives']
archive = interface.with_name(archive_pin+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive_pin
expected_links = [str(archive)]
catalog = json.loads((stage/'runtime_2/module.json').read_bytes())
if 'fields' in catalog.get('defaults', []):
    fields = stage/'runtime_2'/catalog['modules']['fields']
    fields_pin = json.loads((fields/'module.json').read_bytes())['publication']
    fields_interface = fields/fields_pin/'interface.json'
    assert hashlib.sha256(fields_interface.read_bytes()).hexdigest() == fields_pin
    for digest in json.loads(fields_interface.read_bytes())['archives']:
        fields_archive = fields_interface.with_name(digest + '.a')
        assert hashlib.sha256(fields_archive.read_bytes()).hexdigest() == digest
        expected_links.append(str(fields_archive))


def build(project, mode):
    options = ['--release'] if mode == 'release' else []
    program = Path(run(stage/'scpp', 'build', *options, project).decode().strip())
    rendered = project/'.scpp'/mode/'compiler/generated/llvm-manifest.json'
    manifest = json.loads(rendered.read_bytes())
    assert manifest.get('runtime_fcgi_library'), manifest
    assert manifest['link_inputs'] == expected_links, manifest['link_inputs']
    assert not any(manifest.get(field) for field in ('native_sources', 'support_sources', 'helper_calls', 'bindings')), manifest
    assert not any(manifest['adapters'].values()), manifest['adapters']
    linked = run('readelf', '-d', program)
    assert set(re.findall(rb'NEEDED.*?\[(.*?)\]', linked)) == {b'libfcgi.so.0', b'libc.so.6'}, linked
    return program


source = stage/'fcgi'
detached = work/'detached provider source'
source.rename(detached)
try:
    for mode in ('debug', 'release'):
        program = build(project, mode)
        with tempfile.TemporaryDirectory(prefix='scpp-fcgi-app.') as path:
            socket = Path(path)/'application.sock'
            with sp.Popen([program, socket], stdout=sp.PIPE, stderr=sp.PIPE) as serving:
                try:
                    wait_for_socket(serving, socket)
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
        failures(build(failure_project, mode))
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

private_source = failure_project/'main.phs'
saved = private_source.read_bytes()
try:
    for name in ('fcgi_fail_exchange_retired', 'fcgi_throw_system_error', 'fcgi_host_error_text'):
        private_source.write_text(f'{name}();')
        seen = sp.run([stage/'scpp', 'check', failure_project], capture_output=True, timeout=10)
        assert seen.returncode == 1 and f'Unknown function: {name}'.encode() in seen.stderr, seen
finally:
    private_source.write_bytes(saved)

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
