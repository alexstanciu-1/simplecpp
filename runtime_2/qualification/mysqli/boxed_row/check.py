"""Qualify one boxed mysqli fetch operation over a private Unix socket."""

import argparse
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
sys.path.insert(0, str(here.parent))
from fixture import database

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path, help='materialized v5 SDK with the boxed row publisher installed')
parser.add_argument('stock', type=Path, help='stock SDK with mysqli installed')
parser.add_argument('prior', type=Path, help='earlier typed mysqli package built with the same v5 SDK ABI')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path)
parser.add_argument('native_allocation', type=Path)
args = parser.parse_args()
stage, stock, prior, work, native, native_allocation = (
    getattr(args, key).resolve() for key in ('stage', 'stock', 'prior', 'work', 'native', 'native_allocation'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr, (command, seen)
    return seen.stdout


def deny(*command, stderr):
    seen = subprocess.run(command, cwd=work, env=env, capture_output=True, timeout=15)
    assert seen.returncode == 1 and stderr in seen.stderr, (command, seen)


def package(path):
    selection = (path/'module.json').read_bytes()
    pin = json.loads(selection)['publication']
    index = (path/pin/'interface.json').read_bytes()
    assert hashlib.sha256(index).hexdigest() == pin
    meta = json.loads(index)
    digest, = meta['archives']
    archive = path/pin/(digest+'.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return selection, meta, archive


pkg = stage/'runtime_2/mysqli'
module = pkg/'module.json'
valid, meta, archive = package(pkg)
old, old_meta, old_archive = package(prior)
_, stock_meta, _ = package(stock/'runtime_2/mysqli')
assert meta['value_abis'] == old_meta['value_abis'] != stock_meta['value_abis']
assert meta['requires'] == old_meta['requires'] != stock_meta['requires']
assert meta['records'] == old_meta['records'] == stock_meta['records']
assert meta['target'] == old_meta['target'] == stock_meta['target'] == 'Linux-x86_64-lp64-tagged-v1'
assert {key:row for key, row in meta['functions'].items() if key != 'db_fetch_row'} == old_meta['functions'] == stock_meta['functions']
row = meta['functions']['db_fetch_row']
assert row['parameters'] == [{'name':'result', 'mode':'readonly_reference', 'type':'opaque<mysqli_result>'}]
assert row['result'] == 'dynamic' and row['abi'] == 'ordinary-opaque-record-v1'
assert 'boxed-table-archive-v1' in meta['services']
config = json.loads((here/'module.json').read_bytes())


def project(name, fixture, dependencies=None):
    app = work/name
    app.mkdir()
    selected = config if dependencies is None else {**config, 'dependencies':dependencies}
    (app/'module.json').write_text(json.dumps(selected))
    shutil.copyfile(fixture, app/'main.phs')
    return app


app = project('installed boxed row', here/'main.phs')
fault = project('boxed row allocation', here/'allocation.phs')
previous = project('typed prepared snapshot', here.parent/'prepared_results.phs')
control = work/'boxed member denial'
control.mkdir()
(control/'module.json').write_bytes((app/'module.json').read_bytes())
(control/'main.phs').write_text('''
$db = new mysqli();
$result mysqli_result = $db->query("SELECT 1");
$result->fetch_row();
''')
package_copy = work/'detached mysqli package'
package_copy.mkdir()
(package_copy/'module.json').write_bytes(valid)
shutil.copytree(archive.parent, package_copy/archive.parent.name)
detached_archive = package_copy/archive.parent.name/archive.name
detached = project('detached boxed row', here/'detached.phs', {'runtime-mysqli':{'path':str(package_copy)}})


def build(sdk, app, mode, selected):
    flags = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(sdk/'scpp', 'build', *flags, app).strip()))
    manifest_path = app/'.scpp'/mode/'compiler/generated/llvm-manifest.json'
    manifest = json.loads(manifest_path.read_bytes())
    assert manifest['runtime_mysqli_library'] and manifest['link_inputs'] == [str(selected)], manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libmariadb.so.3', b'libc.so.6'}
    return exe


with tempfile.TemporaryDirectory(prefix='scpp-mysqli-box-hook-') as interposer, database(work, env) as sock:
    hook = Path(interposer)/'capture.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    measured = {'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_BOX_COUNTS':'1'}
    injected = {'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_BOX_ALLOC':'1'}
    capture = b'parse 8 close 1\n'
    expected = run(native, sock, stderr=capture, extra_env=measured)
    assert expected == b'packed|binary|null|protocols|aliases|exhausted'
    preserved = run(native_allocation, sock, code=1, stderr=b'std::bad_alloc\nrow denied 1\n', extra_env=injected)
    assert preserved == b'prior|18'
    source = stage/'mysqli'
    parked = work/'parked authoring sources'
    source.rename(parked)
    try:
        for mode in ('debug', 'release'):
            assert run(build(stage, app, mode, archive), sock, stderr=capture, extra_env=measured) == expected
            assert run(build(stage, fault, mode, archive), sock, code=1, stderr=b'allocation_failed\nrow denied 1\n', extra_env=injected) == preserved
            assert run(build(stage, detached, mode, detached_archive), sock) == b'detached|binary|null'
    finally:
        parked.rename(source)

    shutil.copytree(old_archive.parent, pkg/old_archive.parent.name, dirs_exist_ok=True)
    try:
        module.write_bytes(old)
        assert run(stage/'scpp', 'run', previous, '--', sock) == b'detached|once|status'
        deny(stage/'scpp', 'check', control, stderr=b'fetch_row')
    finally:
        module.write_bytes(valid)
    assert run(stock/'scpp', 'run', previous, '--', sock) == b'detached|once|status'
    deny(stock/'scpp', 'check', control, stderr=b'fetch_row')
    missing = work/'temporarily removed archive'
    archive.rename(missing)
    try:
        deny(stage/'scpp', 'check', app, stderr=b'Missing or stale archive for runtime-mysqli')
    finally:
        missing.rename(archive)
    assert run(stage/'scpp', 'run', '--release', app, '--', sock) == expected
print(f'mysqli boxed row {archive.parent.name} {archive.stem}')
