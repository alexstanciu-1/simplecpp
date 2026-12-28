"""Qualify the private stream owner archive in a relocated stream-proof stage."""

import hashlib
import json
import os
import re
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

here = Path(__file__).resolve().parent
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
        assert failure in child.stderr, (args, child)
    assert child.returncode == expected and (output is None or child.stdout == output), (args, child)
    return child.stdout


package = work/'publisher-output'
build = work/'publisher-build'
interface = Path(invoke(php, here/'publish.php', stage, build, package).decode().strip())
generation = interface.parent.name
assert hashlib.sha256(interface.read_bytes()).hexdigest() == generation
metadata = json.loads(interface.read_bytes())
digest, = metadata['archives']
assert set(metadata['functions']) == {
    'lifecycle_probe', 'alias_close_probe', 'invalid_mode_probe', 'stream_open', 'stream_close', 'stream_unopened',
    'stream_write', 'stream_tell', 'stream_flush', 'stream_eof', 'stream_error',
    'stream_seek_at', 'stream_seek_default', 'stream_rewind',
    'stream_read', 'stream_read_line_default', 'stream_read_line_width',
}
assert metadata['records'] == {'file_stream': {'storage': 'nullable-shared-owner-v3'}}
assert metadata['functions']['stream_open']['result'] == 'result_or_false<file_stream>'
assert metadata['functions']['stream_close']['parameters'] == [
    {'name': 'stream', 'mode': 'readonly_reference', 'type': 'opaque<file_stream>'},
]
assert all(metadata['functions'][key]['abi'] == 'ordinary-opaque-record-v1'
           for key in ('stream_open', 'stream_close', 'stream_unopened'))
assert 'io-stream-owner-proof' in metadata['services']
assert 'authored-false-inline-record' in metadata['services']
ir = '\n'.join(path.read_text() for path in (build/'library-llvm').glob('*.ll'))
assert '%r_file_stream = type { ptr }' in ir
assert re.search(r'%ir_result_record_\w+ = type \{ i64, %r_file_stream, i64 \}', ir)
open_name = 'stream_open'.encode().hex()
assert re.search(rf'define i64 @fn_Q_export_[a-f0-9]+_{open_name}\(ptr %result, ptr %p0, ptr %p1\)', ir)
relocated = work/'detached stream archive'
package.rename(relocated)
shutil.rmtree(build)
archive = relocated/generation/(digest+'.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
deps = {'runtime-io-stream-owner-proof':{'path':str(relocated)}}
print('private stream owner', generation, digest, flush=True)

original = work/'original'
original.write_bytes(b'unchanged')
missing = work/'missing'
created = work/'created'
path = json.dumps(str(original))
cases = [
    ('lifecycle', f'''
$original string = {path};
$missing string = {json.dumps(str(missing))};
$created string = {json.dumps(str(created))};
if (!lifecycle_probe($original, $missing, $created)) {{ return 17; }}
echo "false|unopened|live|closed";
''', 0, b'false|unopened|live|closed', None, 'lifecycle'),
    ('closed', f'''
$path string = {path};
try {{ alias_close_probe($path, true); }}
catch (Exception $failure) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', 1, b'finally', b'stream is closed\n', 'closed'),
    ('unopened', f'''
$path string = {path};
try {{ alias_close_probe($path, false); }}
catch (Exception $failure) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', 1, b'finally', b'stream is closed\n', 'empty'),
    ('opaque-lifecycle', f'''
$original string={path};
$missing string={json.dumps(str(missing))};
$created string={json.dumps(str(created))};
$rb string="rb";
$wb string="w+b";
$stream file_stream=open_stream($original,$rb);
$alias=$stream;
take($stream,$ok)=open_stream($missing,$rb);
if ($ok || !stream_close($alias)) {{ return 17; }}
take($last,$ok)=open_stream($created,$wb);
if (!$ok) {{ return 18; }}
echo "typed|false|closed|drop";
''', 0, b'typed|false|closed|drop', None, 'lifecycle'),
    ('opaque-closed', f'''
$path string={path};
$mode string="rb";
$stream file_stream=open_stream($path,$mode);
$alias=$stream;
if (!stream_close($alias)) {{ return 18; }}
try {{ stream_close($stream); }}
catch (Exception $failure) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', 1, b'finally', b'stream is closed\n', 'closed'),
    ('opaque-unopened', '''
take($stream,$ok)=stream_unopened();
if (!$ok) { return 19; }
try { stream_close($stream); }
catch (Exception $failure) { echo "unexpected"; }
finally { echo "finally"; }
''', 1, b'finally', b'stream is closed\n', 'empty'),
    ('invalid-mode', f'''
$path string = {path};
try {{ invalid_mode_probe($path); }}
catch (Exception $failure) {{ echo "unexpected"; }}
finally {{ echo "finally"; }}
''', 1, b'finally', b'unsupported stream mode\n', 'empty'),
]

with tempfile.TemporaryDirectory(prefix='scpp-stream-owner-') as interposer:
    hook = Path(interposer)/'trace.so'
    invoke('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    for name, program, status, stdout, stderr, trace in cases:
        app = work/name
        app.mkdir()
        (app/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs', 'open.phs'], dependencies=deps)))
        (app/'open.phs').write_text('''
function open_stream(const string &$path, const string &$mode): result_or_false<file_stream> {
    return stream_open($path, $mode);
}
''')
        (app/'main.phs').write_text(program)
        for mode, flags in [('debug', ()), ('release', ('--release',))]:
            invoke(stage/'scpp', 'run', *flags, app, expected=status, output=stdout, failure=stderr)
            compiler = app/'.scpp'/mode/'compiler'
            manifest = json.loads((compiler/'generated'/'llvm-manifest.json').read_text())
            assert manifest['link_inputs'] == [str(archive)], manifest
            assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'helper_calls', 'bindings')), manifest
            [product] = (compiler/'native'/'llvm-generations').glob('*/program')
            invoke(product, expected=status, output=stdout, failure=stderr,
                   extra_env={'LD_PRELOAD':str(hook), 'SCPP_STREAM_TRACE':trace})

for name, source, error in (
        ('opaque-no-default', '$stream file_stream;', b'DefaultConstructible'),
        ('opaque-no-projection', '$stream file_stream=stream_unopened(); echo $stream->owner;', b'private'),
):
    app = work/name
    app.mkdir()
    (app/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], dependencies=deps)))
    (app/'main.phs').write_text(source)
    invoke(stage/'scpp', 'build', app, expected=1, failure=error)

manifest_path = relocated/'module.json'
valid_manifest = manifest_path.read_bytes()
invalid_metadata = dict(metadata, records={'file_stream': {'storage': 'inline-readonly-words-v1', 'fields': ['token']}})
invalid_bytes = json.dumps(invalid_metadata).encode()
invalid_generation = hashlib.sha256(invalid_bytes).hexdigest()
invalid_package = relocated/invalid_generation
invalid_package.mkdir()
(invalid_package/'interface.json').write_bytes(invalid_bytes)
shutil.copyfile(archive, invalid_package/archive.name)
manifest_path.write_text(json.dumps(dict(json.loads(valid_manifest), publication=invalid_generation)))
try:
    invoke(stage/'scpp', 'build', work/'opaque-lifecycle', expected=1, failure=b'Invalid parameter in stream_close')
finally:
    manifest_path.write_bytes(valid_manifest)
invoke(stage/'scpp', 'run', work/'opaque-lifecycle', output=b'typed|false|closed|drop')

assert original.read_bytes() == b'unchanged' and not missing.exists() and created.read_bytes() == b''
assert catalog.read_bytes() == original_catalog
print('debug/release real libc lifecycle, ordinary false and unopened, alias invalidation and exact errors')
