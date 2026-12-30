"""Reproduce the detached legacy echo order and qualify ordinary SDK republication."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('legacy', type=Path, help='stock SDK built from the parent of 632dca9a1, with io installed')
parser.add_argument('current', type=Path, help='current stock SDK with io installed')
parser.add_argument('incompatible', type=Path, help='packed-history SDK for the incompatible value ABI control')
parser.add_argument('work', type=Path)
args = parser.parse_args()
legacy, current, incompatible, work = (getattr(args, name).resolve() for name in ('legacy', 'current', 'incompatible', 'work'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
name = 'echo_republish_provider'
relay_name = 'echo_republish_relay'
provider_source = r'''
export function archived_echo(int $word, bool $truth): int {
    echo "archive:\0", $word, $truth, ":";
    return 0;
}
export function archived_short(): int {
    try { echo "broken"; }
    finally { echo ":archive-finally"; }
    return 0;
}
'''
reordered = b'archive:\0-42true:first:last'
ordered = b'first:archive:\0-42true:last'
short = b'before:br:archive-finally:application-finally'
service = 'archive-stdout-v1'


def execute(*command, extra_env=None):
    return subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)


def run(*command, code=0, error=b'', extra_env=None):
    result = execute(*command, extra_env=extra_env)
    assert (result.returncode, result.stderr) == (code, error), (command, result)
    return result.stdout


def denied(app, options, diagnostic):
    seen = execute(current/'scpp', 'run', *options, app)
    assert seen.returncode == 1 and not seen.stdout and diagnostic in seen.stderr, seen


def project(path, module, source, deps=None, *, library=False):
    path.mkdir()
    config = {'name':module, 'sources':['main.phs'], 'dependencies':deps or {}}
    config.update({'kind':'library'} if library else {'general_api':True})
    (path/'module.json').write_text(json.dumps(config))
    (path/'main.phs').write_text(source)
    return path


def identity(path):
    selected = (path/'module.json').read_bytes()
    generation = path/json.loads(selected)['publication']
    interface = (generation/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == generation.name
    info = json.loads(interface)
    archives = tuple(generation/(digest + '.a') for digest in info['archives'])
    assert archives
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return selected, info, archives


def publish(sdk, label, module=name, source=provider_source, deps=None):
    authoring = project(work/(label + '-source'), module, source, deps, library=True)
    artifact = Path(os.fsdecode(run(sdk/'scpp', 'build', authoring).strip()))
    detached = work/(label + '-detached')
    shutil.copytree(artifact, detached)
    authoring.rename(work/(label + '-parked'))
    return detached, identity(detached)


def build(sdk, app, mode, archives, *, dispatch):
    options = ('--release',) if mode == 'release' else ()
    executable = Path(os.fsdecode(run(sdk/'scpp', 'build', *options, app).strip()))
    generated = app/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    assert set(manifest['link_inputs']) == {str(path) for path in archives}, manifest
    assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not list(generated.rglob('*.cpp'))
    linked = run('readelf', '-d', executable)
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', linked)) == {b'libc.so.6'}
    ir = ''.join(path.read_text() for path in generated.rglob('*.ll'))
    for entry in ('bytes', 'word'):
        assert (f'define hidden i64 @r2.stdout.{entry}' in ir) == dispatch
    return executable


old_path, (_, old_info, (old_archive,)) = publish(legacy, 'legacy')
new_path, (new_selection, new_info, (new_archive,)) = publish(current, 'current')
_, (foreign_selection, foreign_info, foreign_archives) = publish(incompatible, 'packed')
foreign_archive = foreign_archives[0]
assert new_info['functions'] == old_info['functions'] == foreign_info['functions']
assert new_info['target'] == old_info['target'] == foreign_info['target']
assert new_info['value_abis'] == old_info['value_abis'] != foreign_info['value_abis']
assert service not in old_info['services'] and service in new_info['services'] and service in foreign_info['services']
legacy_refs = run('nm', '-u', old_archive)
modern_refs = run('nm', '-u', new_archive)
assert b'U write\n' in legacy_refs and b'U dprintf\n' in legacy_refs
assert b'U r2.stdout.bytes\n' in modern_refs and b'U r2.stdout.word\n' in modern_refs
assert b'U write\n' not in modern_refs and b'U dprintf\n' not in modern_refs

first = '$stream = io_stdout(); if (io_write($stream, "first:") !== 6) { return 7; }\n'
body = 'archived_echo(-42, true); echo "last";\n'
io = {'runtime': {'modules': ['io']}}
old_deps = {name:{'path':str(old_path)}}
new_deps = {name:{'path':str(new_path)}}
_, _, (old_io,) = identity(legacy/'runtime_2/io')
_, _, (new_io,) = identity(current/'runtime_2/io')
historical = project(work/'historical-io', 'historical_io', first + body, old_deps | io)
compat = project(work/'current-legacy-io', 'current_legacy_io', first + body, old_deps | io)
core = project(work/'republished-core', 'republished_core', 'echo "first:";\n' + body, new_deps)
wide = project(work/'republished-io', 'republished_io', first + body, new_deps | io)
relay_path, (_, relay_info, relay_archives) = publish(
    current, 'relay', relay_name,
    'export function relay_echo(int $word, bool $truth): int { return archived_echo($word, $truth); }',
    new_deps,
)
assert service in relay_info['services'] and relay_info['requires'][name] == new_archive.parent.name
relay_deps = {relay_name:{'path':str(relay_path)}}
relay_source = first + body.replace('archived_echo', 'relay_echo')
transitive = project(work/'republished-relay', 'republished_relay', relay_source, io | relay_deps)
conflict = project(work/'republished-relay-conflict', 'republished_relay_conflict', relay_source,
                   old_deps | io | relay_deps)
bad = project(work/'short-write', 'republished_short', '''
echo "before:";
try { archived_short(); }
catch (Exception $error) { return 18; }
finally { echo ":application-finally"; }
''', new_deps | io)
hook = work/'ordering.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared',
    Path(__file__).with_name('ordering_interpose.c'), '-o', hook)

# Switch only the detached package receipt. The failed selections must never run the warm executable.
manifest = new_path/'module.json'
for previous_archive in (old_archive, foreign_archive):
    shutil.copytree(previous_archive.parent, new_path/previous_archive.parent.name)
for mode in ('debug', 'release'):
    options = ('--release',) if mode == 'release' else ()
    assert run(build(legacy, historical, mode, [old_archive, old_io], dispatch=False)) == reordered
    assert run(build(current, compat, mode, [old_archive, new_io], dispatch=False)) == reordered
    assert run(build(current, core, mode, [new_archive], dispatch=True)) == ordered
    assert run(build(current, transitive, mode, [*relay_archives, new_io], dispatch=True)) == ordered
    assert run(build(current, bad, mode, [new_archive, new_io], dispatch=True), code=1,
               error=b'echo: stdout write failed\n',
               extra_env={'LD_PRELOAD':str(hook), 'SCPP_FORCE_SHORT_ECHO':'1'}) == short

    executable = build(current, wide, mode, [new_archive, new_io], dispatch=True)
    assert run(executable) == ordered
    original = executable.read_bytes()
    try:
        denied(conflict, options, b'Conflicting library generation')
        manifest.write_bytes(foreign_selection)
        denied(wide, options, b'Incompatible canonical value ABI')
        assert executable.read_bytes() == original
    finally:
        manifest.write_bytes(new_selection)
    archived_bytes = new_archive.read_bytes()
    try:
        new_archive.write_bytes(archived_bytes + b' ')
        denied(wide, options, b'Missing or stale archive')
        assert executable.read_bytes() == original
    finally:
        new_archive.write_bytes(archived_bytes)
    assert run(current/'scpp', 'run', *options, wide) == ordered
    assert run(current/'scpp', 'run', *options, transitive) == ordered

for label, archive in (('legacy', old_archive), ('republished', new_archive), ('incompatible', foreign_archive),
                       ('relay', relay_archives[0]), ('legacy io', old_io), ('current io', new_io)):
    print(f'{label} {archive.parent.name} {archive.stem}')
print('Debug and Release pipe ordering, short-write unwind, incompatible inputs and warm recovery passed.')
