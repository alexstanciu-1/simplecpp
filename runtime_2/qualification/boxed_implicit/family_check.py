"""Qualify scalar-only boxed family conversion against native preview."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('previous', type=Path, help='packed-history SDK before cross-family scalar conversion')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, help='native preview executable of family.phs')
args = parser.parse_args()
stage, previous, work, native = (getattr(args, name).resolve() for name in ('stage', 'previous', 'work', 'native'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
service = 'boxed-scalar-family-conversion-v1'
diagnostic = b'boxed_container_family_conversion\n'


def project(name, source, dependencies=None, *, library=False):
    path = work/name
    path.mkdir()
    manifest = {'name':name, 'sources':['main.phs'], 'general_api':True, 'dependencies':dependencies or {}}
    if library:
        manifest['kind'] = 'library'
    (path/'module.json').write_text(json.dumps(manifest))
    (path/'main.phs').write_text(source)
    return path


def run(*command):
    result = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    return result.returncode, result.stdout, result.stderr


def build(project, mode, archives=()):
    options = ('--release',) if mode == 'release' else ()
    code, stdout, stderr = run(stage/'scpp', 'build', *options, project)
    assert (code, stderr) == (0, b''), (code, stdout, stderr)
    executable = Path(os.fsdecode(stdout.strip()))
    generated = project/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert set(map(str, archives)) <= set(manifest['link_inputs']), manifest
    assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not list(generated.rglob('*.cpp'))
    code, linked, stderr = run('readelf', '-d', executable)
    assert (code, stderr) == (0, b'') and b'libc.so.6' in linked
    assert b'libstdc++' not in linked and b'libc++' not in linked
    return executable


app = project('box_family', (here/'family.phs').read_text())
control = project('negative', '')
for source, expected in (
    ('$result = (mixed)(dynamic)[1];', b'Cannot convert a boxed container to mixed'),
    ('$result = (dynamic)(mixed)[];', b'Cannot convert a boxed container to dynamic'),
    ('$input mixed = 3; $result dynamic = $input;', b'Unsupported boxed conversion to dynamic'),
    ('$input dynamic = 3; $result mixed = $input;', b'Unsupported boxed conversion to mixed'),
):
    (control/'main.phs').write_text(source)
    code, _, stderr = run(stage/'scpp', 'check', control)
    assert code == 1 and expected in stderr, (source, code, stderr)

code, _, stderr = run(previous/'scpp', 'check', app)
assert code == 1 and b'Unsupported boxed conversion to mixed' in stderr, stderr
cases = [
    (0, b'null|bool|word|signed-zero|binary|ownership|once', b''),
    (1, b'1|true|copy', diagnostic),
    (1, b'1|true|copy', diagnostic),
    (1, b'1|after|true', diagnostic),
    (1, b'1|after|true', diagnostic),
]
for index, expected in enumerate(cases):
    seen = run(native, *(['fail'] * index))
    assert seen == expected, (index, seen, expected)

owner = 'scalar_family_provider'
provider = project(owner, '''
export function family_to_mixed(dynamic $value): mixed { return (mixed)$value; }
export function family_to_dynamic(mixed $value): dynamic { return (dynamic)$value; }
''', library=True)
code, stdout, stderr = run(stage/'scpp', 'build', provider)
assert (code, stderr) == (0, b''), (code, stdout, stderr)
published = Path(os.fsdecode(stdout.strip()))
detached = work/'detached'
shutil.copytree(published, detached)
provider.rename(work/'parked-authoring-source')
pin = json.loads((detached/'module.json').read_text())['publication']
interface = (detached/pin/'interface.json').read_bytes()
assert hashlib.sha256(interface).hexdigest() == pin
info = json.loads(interface)
assert service in info['services'], info
archives = tuple(detached/pin/(digest + '.a') for digest in info['archives'])
for archive in archives:
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem

consumer = project('scalar_family_consumer', r'''
$source dynamic = "a boxed heap string\0" . chr(255);
$kept = family_to_mixed($source);
$source = null;
echo (string)family_to_dynamic($kept);
$container dynamic = [7];
try { $kept = family_to_mixed($container); }
finally { echo "|", (string)$kept; }
return 21;
''', {owner:{'path':str(detached)}})
code, stdout, stderr = run(previous/'scpp', 'run', consumer)
assert code == 1 and not stdout and service.encode() in stderr, (code, stdout, stderr)

for mode in ('debug', 'release'):
    executable = build(app, mode)
    for index, expected in enumerate(cases):
        seen = run(executable, *(['fail'] * index))
        assert seen == expected, (mode, index, seen, expected)
    executable = build(consumer, mode, archives)
    seen = run(executable)
    retained = b'a boxed heap string\0\xff'
    assert seen == (1, retained + b'|' + retained, diagnostic), (mode, seen)

print(f'{len(cases)} exact native cases per installed mode. Detached service and prior-SDK rejection passed.')
print(pin, *(archive.stem for archive in archives))
