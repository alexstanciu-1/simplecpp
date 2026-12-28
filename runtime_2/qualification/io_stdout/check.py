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


def project(name, program, dependencies, *, general_api=False):
    path = work/name
    path.mkdir()
    (path/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], dependencies=dependencies,
                                                  general_api=general_api)))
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
assert set(metadata['functions']) == {r'io_proof\write_stdout', r'io_proof\flush_stdout', r'io_proof\error_stdout'}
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
(formatter_source/'module.json').write_text(json.dumps(dict(name='runtime-fields', kind='library', sources=['fields.phs', 'csv_format.phs'])))
shutil.copyfile(repo/'runtime_2/fields/write.phs', formatter_source/'fields.phs')
shutil.copyfile(repo/'runtime_2/fields/csv_format.phs', formatter_source/'csv_format.phs')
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

ordered = project('stdout-order', r'''
$prefix = "first\0" . chr(255);
$printed int = -1;
take($printed, $ok) = io_proof\write_stdout($prefix);
if (!$ok || $printed !== 7) { return 1; }
$negative int = -9223372036854775807 - 1;
$unsigned uint64 = stable_hash_string_u64("abc");
$truth = $printed === 7;
echo ":", $negative, ":", $unsigned, ":", $truth, ":";
if (io_proof\error_stdout() || !io_proof\flush_stdout() || io_proof\error_stdout()) { return 2; }
echo "second\0";
$suffix = "last" . chr(128);
take($printed, $ok) = io_proof\write_stdout($suffix);
if (!$ok || $printed !== 5) { return 3; }
return 17;
''', deps | {'runtime':{'modules':['numeric']}}, general_api=True)
ordered_bytes = b'first\0\xff:-9223372036854775808:16654208175385433931:true:second\0last\x80'

short_echo = project('short-echo', r'''
echo "before:";
try {
    echo "broken";
    return 17;
} catch (Exception $error) {
    return 18;
} finally {
    echo ":finally";
}
''', {})
flush_error = project('flush-error', r'''
$bytes string = "buffered";
$written int = io_proof\write_stdout($bytes);
if ($written !== 8) { return 17; }
if (io_proof\error_stdout() || io_proof\flush_stdout()) { return 18; }
if (!io_proof\error_stdout() || !io_proof\error_stdout()) { return 20; }
return 19;
''', deps)

with tempfile.TemporaryDirectory(prefix='scpp-io-order-') as interposer:
    hook = Path(interposer)/'ordering.so'
    invoke('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
           here/'ordering_interpose.c', '-o', hook)
    for mode, flags in [('debug', ()), ('release', ('--release',))]:
        launcher = [stage/'scpp', 'run', *flags]
        invoke(*launcher, ordered, expected=17, output=ordered_bytes)
        output_path = work/'redirected.bin'
        with output_path.open('wb') as stdout:
            result = subprocess.run([*launcher, ordered], cwd=work, stdout=stdout, stderr=subprocess.PIPE,
                                    env=env, timeout=30)
        assert result.returncode == 17 and result.stderr == b'' and output_path.read_bytes() == ordered_bytes, result
        product = verify_links(ordered, mode, [archive])
        read_end, write_end = os.pipe()
        try:
            with os.fdopen(write_end, 'wb') as stdout:
                result = subprocess.run([product], stdout=stdout, stderr=subprocess.PIPE, timeout=5,
                                        pass_fds=(read_end,), env=env | {
                                            'LD_PRELOAD':str(hook), 'SCPP_STDOUT_READ_END':str(read_end)})
            assert result.returncode == 17 and result.stderr == b'' and os.read(read_end, 4096) == ordered_bytes, result
        finally:
            os.close(read_end)

        invoke(stage/'scpp', 'build', *flags, short_echo)
        failed_echo = verify_links(short_echo, mode, [])
        result = subprocess.run([failed_echo], capture_output=True, timeout=5,
                                env=env | {'LD_PRELOAD':str(hook), 'SCPP_FORCE_SHORT_ECHO':'1'})
        assert (result.returncode, result.stdout, result.stderr) == (
            1, b'before:br:finally', b'echo: stdout write failed\n'), result

        with Path('/dev/full').open('wb') as stdout:
            result = subprocess.run([*launcher, flush_error], cwd=work, stdout=stdout, stderr=subprocess.PIPE,
                                    env=env, timeout=30)
        assert (result.returncode, result.stderr) == (19, b''), result

print('mixed output in both orders, pipe visibility, redirected bytes, echo short-write and flush failure')
