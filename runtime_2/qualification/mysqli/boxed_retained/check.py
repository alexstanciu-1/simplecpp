"""Qualify installed mysqli retained mixed binding over a disposable Unix socket."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys

here = Path(__file__).resolve().parent
sys.path.insert(0, str(here.parent))
from fixture import database

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('prior', type=Path, help='previous compatible mysqli package directory')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, help='native preview executable of main.phs')
parser.add_argument('--direct-native', type=Path, help='native preview executable of boxed_execute/main.phs')
parser.add_argument('--prior-direct', type=Path, help='preceding retained-mixed mysqli package directory')
args = parser.parse_args()
if (args.direct_native is None) != (args.prior_direct is None):
    parser.error('direct qualification requires --direct-native and --prior-direct')
stage, prior, work, native = (getattr(args, name).resolve() for name in ('stage', 'prior', 'work', 'native'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
expected = b'retained|binary|empty|null|mismatch|retry'
catalog = stage/'runtime_2'
package = catalog/'mysqli'
launcher = stage/'scpp'


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert stderr in seen.stderr if stderr else seen.stderr == b'', (command, seen)
    return seen.stdout


def publication(path):
    manifest = (path/'module.json').read_bytes()
    generation = path/json.loads(manifest)['publication']
    interface = (generation/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == generation.name
    info = json.loads(interface)
    digest, = info['archives']
    archive = generation/(digest + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return manifest, info, archive


def project(name, fixture):
    path = work/name
    path.mkdir()
    shutil.copyfile(here/'module.json', path/'module.json')
    shutil.copyfile(fixture, path/'main.phs')
    return path


def build(app, archive, mode):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launcher, 'build', *options, app).strip()))
    generated = app/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    _, _, fields = publication(catalog/'fields')
    assert set(manifest['link_inputs']) == {str(archive), str(fields)}, manifest
    assert manifest['runtime_mysqli_library']
    assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not list(generated.rglob('*.cpp'))
    linked = run('readelf', '-d', exe)
    assert all(name in linked for name in (b'libmariadb.so.3', b'libc.so.6'))
    assert all(name not in linked for name in (b'libstdc++', b'libc++'))
    return exe


selected, info, archive = publication(package)
old_selected, old_info, old_archive = publication(prior)
assert info['records'] == old_info['records']
assert info['requires'] == old_info['requires']
assert info['value_abis'] == old_info['value_abis']
exports = info['functions'].copy()
direct_export = exports.pop('db_execute', None)
if args.direct_native:
    assert direct_export == {
        'parameters': [{'name':'stmt', 'mode':'readonly_reference', 'type':'opaque<mysqli_stmt>'},
                       {'name':'types', 'mode':'readonly_reference', 'type':'string'},
                       {'name':'values', 'mode':'value', 'type':'dynamic'}],
        'result':'bool', 'abi':'ordinary-opaque-record-v1',
        'symbol':direct_export['symbol'],
    }
    direct_selected, direct_info, direct_archive = publication(args.prior_direct.resolve())
    assert exports == direct_info['functions']
    assert info['requires'] == direct_info['requires']
    assert info['value_abis'] == direct_info['value_abis']
    shutil.copytree(direct_archive.parent, package/direct_archive.parent.name, dirs_exist_ok=True)
mixed_bridge = exports.pop('db_retained_mixed_slot_bridge')
typed_bridge = old_info['functions']['db_retained_slot_bridge']
assert mixed_bridge['symbol'] != typed_bridge['symbol']
assert mixed_bridge | {'symbol':typed_bridge['symbol']} == typed_bridge
assert exports == old_info['functions']
shutil.copytree(old_archive.parent, package/old_archive.parent.name, dirs_exist_ok=True)
app = project('mixed binding', here/'main.phs')
typed = project('typed binding', here.parent/'retained_slots.phs')
fault = project('allocations', here/'allocation.phs')
if args.direct_native:
    direct = here.parent/'boxed_execute'
    direct_app = project('direct execution', direct/'main.phs')
    direct_fault = project('direct allocation', direct/'allocation.phs')
    direct_expected = b'packed|binary|empty|null|failures|retry|zero-args'
    hidden = project('direct general disabled', direct/'main.phs')
    source = hidden/'module.json'
    source.write_text(json.dumps(json.loads(source.read_text()) | {'general_api':False}))
    (hidden/'main.phs').write_text('$db = new mysqli(); $stmt mysqli_stmt = $db->prepare("SELECT 1"); \n'
                                   '$args dynamic = []; db_execute($stmt, "", $args);')
    run(launcher, 'check', hidden, code=1, stderr=b'Unknown function: db_execute')
bad = project('invalid type', here/'main.phs')
source = (bad/'main.phs').read_text()
(bad/'main.phs').write_text(source.replace('$number mixed = true;', '$number dynamic = true;', 1))
run(launcher, 'check', bad, code=1, stderr=b'Unsupported retained slot type')
(bad/'main.phs').write_text(source.replace('"idsb", $number', '"idsb", (mixed)37', 1))
run(launcher, 'check', bad, code=1, stderr=b'Retaining call requires a stable typed slot')
hook = work/'allocations.so'
run('clang', '-shared', '-fPIC', '-Wall', '-Wextra', '-Werror', here.parent/'retained_slot_interpose.c', '-o', hook, '-ldl')

with database(work, env) as sock:
    assert run(native, sock) == expected
    for mode in ('debug', 'release'):
        executable = build(app, archive, mode)
        assert run(executable, sock, stderr=b'2/2 retained slots 5/5 captures 4 execute',
                   extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RETAINED_FAULT':'observe'}) == expected
        assert run(build(typed, archive, mode), sock) == b'current|binary|rollback|rebind|retry|closed'
        executable = build(fault, archive, mode)
        for cause, inspections in (('stage', b'2'), ('capture', b'1')):
            trace = (b'1 retained pack released before connection close\nallocation_failed\n'
                     b'1/1 retained slots 2/2 captures 2 execute ' + inspections + b' count 1 denial\n')
            assert run(executable, cause, sock, code=1, stderr=trace,
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RETAINED_FAULT':cause}) == b'prior-row|retry'
    if args.direct_native:
        assert run(args.direct_native.resolve(), sock) == direct_expected
        for mode in ('debug', 'release'):
            exe = build(direct_app, archive, mode)
            assert run(exe, sock, stderr=b'0/0 retained slots 8/8 captures 7 execute',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RETAINED_FAULT':'observe'}) == direct_expected
            executable = build(direct_fault, archive, mode)
            trace = (b'0 retained pack released before connection close\nallocation_failed\n'
                     b'0/0 retained slots 2/2 captures 2 execute 3 count 1 denial\n')
            assert run(executable, sock, code=1, stderr=trace,
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RETAINED_FAULT':'capture'}) == b'prior-row|retry'
        try:
            (package/'module.json').write_bytes(direct_selected)
            run(launcher, 'build', direct_app, code=1, stderr=b'Unknown function: db_execute')
            assert run(build(app, package/direct_archive.parent.name/direct_archive.name, 'debug'), sock) == expected
        finally:
            (package/'module.json').write_bytes(selected)
        assert run(build(direct_app, archive, 'debug'), sock) == direct_expected
    try:
        (package/'module.json').write_bytes(old_selected)
        run(launcher, 'build', app, code=1, stderr=b'Unsupported retained slot type')
        assert run(build(typed, package/old_archive.parent.name/old_archive.name, 'debug'), sock) == (
            b'current|binary|rollback|rebind|retry|closed')
    finally:
        (package/'module.json').write_bytes(selected)
    assert run(build(app, archive, 'debug'), sock) == expected

print(f'{archive.parent.name} {archive.stem}')
print('Native preview, installed Debug/Release, counted mismatch and allocation faults, prior typed and warm recovery matched.')
if args.direct_native:
    print('Direct execution matched native, including counted cleanup, allocation failure and prior pin recovery.')
