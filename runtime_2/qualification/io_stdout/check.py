"""Focused installed stdout byte-sink proof. Run with an initialized stage and a new work path."""

import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
repo = here.parents[2]
stage, work = map(lambda value: Path(value).resolve(), sys.argv[1:])
work.mkdir()
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off')
catalog = stage/'runtime_2/module.json'
original_catalog = catalog.read_bytes()


def invoke(*args, expected=0, output=None, failure=None, extra_env=None):
    child = subprocess.run(args, cwd=work, capture_output=True, timeout=30, env=env | (extra_env or {}))
    if failure is None:
        assert child.stderr == b'', (args, child)
    else:
        assert not child.stdout and failure in child.stderr, (args, child)
    assert child.returncode == expected and (output is None or child.stdout == output), (args, child)
    return child.stdout


def publish(publisher, *arguments):
    interface = Path(invoke(php, publisher, stage, *arguments).decode().strip())
    assert hashlib.sha256(interface.read_bytes()).hexdigest() == interface.parent.name, interface
    metadata = json.loads(interface.read_bytes())
    digest, = metadata['archives']
    archive = interface.parent/(digest+'.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest, archive
    return interface, metadata, archive


def project(name, program, dependencies):
    path = work/name
    path.mkdir()
    (path/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], dependencies=dependencies)))
    (path/'main.phs').write_text(program)
    return path


def verify_links(app, mode, archives):
    generated = app/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert set(map(Path, manifest['link_inputs'])) == set(archives), manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
    assert not list(generated.rglob('*.cpp')), generated
    [program] = (app/'.scpp'/mode/'compiler'/'native'/'llvm-generations').glob('*/program')
    dynamic = invoke('readelf', '-d', program)
    assert re.findall(rb'Shared library: \[([^\]]+)\]', dynamic) == [b'libc.so.6'], dynamic
    return program


provider = work/'sink-publication'
interface, metadata, archive = publish(here/'publish.php', work/'sink-build', provider)
assert set(metadata['functions']) == {r'io_proof\write_stdout'}
assert metadata['functions'][r'io_proof\write_stdout']['result'] == 'result_or_false<int64>'
assert 'io-stdout-byte-sink' in metadata['services']
assert {b'stdout', b'fwrite', b'ferror'} <= set(re.findall(rb' U (\w+)', invoke('nm', '-u', archive)))
print('stdout byte sink', interface.parent.name, archive.stem, flush=True)
relocated = work/'relocated sink archive'
provider.rename(relocated)
archive = relocated/interface.parent.name/archive.name
shutil.rmtree(work/'sink-build')
deps = {'runtime-io-sink-proof':{'path':str(relocated)}}

plain = project('raw-bytes', r'''
$payload = "A\0B" . chr(255);
$count int = -1;
take($count, $ok) = io_proof\write_stdout($payload);
if (!$ok || $count !== 4 || $payload !== "A\0B" . chr(255)) { return 1; }
$empty string = "";
take($count, $ok) = io_proof\write_stdout($empty);
if (!$ok || $count !== 0) { return 2; }
''', deps)
faults = project('write-counts', r'''
$count int = 17;
$binary = "A\0B" . chr(255);
take($count, $ok) = io_proof\write_stdout($binary);
if (!$ok || $count !== 2) { return 1; }
$empty string = "";
take($count, $ok) = io_proof\write_stdout($empty);
if (!$ok || $count !== 0) { return 2; }
$zero string = "zero";
take($count, $ok) = io_proof\write_stdout($zero);
if (!$ok || $count !== 0) { return 3; }
$count = 37;
$error string = "error";
take($count, $ok) = io_proof\write_stdout($error);
if ($ok || $count !== 37) { return 4; }
''', deps)
formatter_source = work/'formatter-source'
formatter_source.mkdir()
(formatter_source/'module.json').write_text(json.dumps(dict(name='runtime-fields', kind='library', sources=['fields.phs'])))
shutil.copyfile(repo/'runtime_2/fields/write.phs', formatter_source/'fields.phs')
formatter = work/'formatter'
_, _, formatter_archive = publish(repo/'runtime_2/qualification/csv_row/publish.php',
                                  formatter_source, work/'formatter-build', formatter)
shutil.rmtree(formatter_source)
shutil.rmtree(work/'formatter-build')
csv = project('csv-row', r'''
$fields vector<string> = ["a,b", "c\0" . chr(255)];
$row = fields\csv_row($fields);
$count int = -1;
take($count, $ok) = io_proof\write_stdout($row);
if (!$ok || $count !== 10 || $fields[1] !== "c\0" . chr(255)) { return 1; }
''', deps | {'runtime-fields':{'path':str(formatter)}})

# Fault injection runs the exact launcher-built application. The compiler
# driver rejects LD_PRELOAD and glibc requires a space-free interposer path.
with tempfile.TemporaryDirectory(prefix='scpp-io-hook-') as interposer:
    hook = Path(interposer)/'interpose.so'
    invoke('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        invoke(stage/'scpp', 'run', *flags, plain, output=b'A\0B\xff')
        invoke(stage/'scpp', 'build', *flags, faults)
        invoke(stage/'scpp', 'run', *flags, csv, output=b'"a,b",c\0\xff\n')
        verify_links(plain, mode, [archive])
        product = verify_links(faults, mode, [archive])
        invoke(product, output=b'A\0', extra_env={'LD_PRELOAD':str(hook)})
        verify_links(csv, mode, [archive, formatter_archive])

denied = project('unselected', r'io_proof\write_stdout("");', {})
private = project('private-host', 'io_host_stdout_write("");', deps)
public = work/'public-io'
shutil.copytree(repo/'compiler/tests/fixtures/lowered_ir/io_module', public)
spoof = work/'spoof-publisher'
shutil.copytree(here/'provider', spoof)
invoke(stage/'scpp', 'check', spoof, expected=1, failure=rb'Unknown function: \io_host_stdout_write')
unrelated = project('unrelated', 'echo "ordinary";', {})
invoke(stage/'scpp', 'run', unrelated, output=b'ordinary')
verify_links(unrelated, 'debug', [])
for app, failure in ((denied, rb'Unknown function: io_proof\write_stdout'),
                     (private, b'Unknown function: io_host_stdout_write'),
                     (public, b'Unknown submodule: runtime::io')):
    invoke(stage/'scpp', 'check', app, expected=1, failure=failure)

contents = archive.read_bytes()
try:
    archive.unlink()
    invoke(stage/'scpp', 'run', plain, expected=1, failure=b'Missing or stale archive for runtime-io-sink-proof')
    archive.write_bytes(contents[:-1] + bytes([contents[-1] ^ 1]))
    invoke(stage/'scpp', 'run', '--release', plain, expected=1,
           failure=b'Missing or stale archive for runtime-io-sink-proof')
finally:
    archive.write_bytes(contents)
invoke(stage/'scpp', 'run', plain, output=b'A\0B\xff')
assert catalog.read_bytes() == original_catalog
print('debug/release, raw and CSV bytes, exact single writes, count/false transport, archive denial and recovery')
