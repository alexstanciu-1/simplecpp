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
assert set(metadata['functions']) == {'lifecycle_probe', 'alias_close_probe', 'invalid_mode_probe'}
assert 'io-stream-owner-proof' in metadata['services']
assert 'authored-false-inline-record' in metadata['services']
ir = '\n'.join(path.read_text() for path in (build/'library-llvm').glob('*.ll'))
assert '%r_file_stream = type { ptr }' in ir
assert re.search(r'%ir_result_record_\w+ = type \{ i64, %r_file_stream, i64 \}', ir)
local_name = 'open_probe'.encode().hex()
assert re.search(rf'define i64 @fn_Q_local_[a-f0-9]+_{local_name}\(ptr %result, ptr %p0, ptr %p1\)', ir)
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
        (app/'module.json').write_text(json.dumps(dict(name=name, sources=['main.phs'], dependencies=deps)))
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

assert original.read_bytes() == b'unchanged' and not missing.exists() and created.read_bytes() == b''
assert catalog.read_bytes() == original_catalog
print('debug/release real libc lifecycle, ordinary false and unopened, alias invalidation and exact errors')
