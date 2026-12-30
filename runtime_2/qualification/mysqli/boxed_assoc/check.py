"""Qualify raw-key associative mysqli rows over a private Unix socket."""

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
parser.add_argument('stage', type=Path, help='boxed SDK with the associative row generation installed')
parser.add_argument('packed', type=Path, help='previous boxed package with packed row fetch')
parser.add_argument('typed', type=Path, help='previous matching-profile SDK with typed mysqli')
parser.add_argument('stock', type=Path, help='stock SDK with the current typed mysqli generation')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path)
parser.add_argument('native_allocation', type=Path)
args = parser.parse_args()
stage, packed, typed, stock, work, native, native_allocation = (
    getattr(args, key).resolve() for key in ('stage', 'packed', 'typed', 'stock', 'work', 'native', 'native_allocation'))
work.mkdir()
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def package(path):
    selection = (path/'module.json').read_bytes()
    pin = json.loads(selection)['publication']
    index = (path/pin/'interface.json').read_bytes()
    assert hashlib.sha256(index).hexdigest() == pin
    meta = json.loads(index)
    archives = tuple(path/pin/(digest+'.a') for digest in meta['archives'])
    for archive in archives:
        assert hashlib.sha256(archive.read_bytes()).hexdigest() == archive.stem
    return selection, meta, archives


pkg = stage/'runtime_2/mysqli'
module = pkg/'module.json'
valid, meta, (archive,) = package(pkg)
packed_selection, packed_meta, (packed_archive,) = package(packed)
typed_selection, typed_meta, (typed_archive,) = package(typed/'runtime_2/mysqli')
_, stock_meta, _ = package(stock/'runtime_2/mysqli')
assert meta['value_abis'] == packed_meta['value_abis'] == typed_meta['value_abis'] != stock_meta['value_abis']
assert meta['requires'] == packed_meta['requires'] == typed_meta['requires'] != stock_meta['requires']
assert meta['records'] == packed_meta['records'] == typed_meta['records'] == stock_meta['records']
assert {other['target'] for other in (meta, packed_meta, typed_meta, stock_meta)} == {'Linux-x86_64-lp64-tagged-v1'}
assert {key:row for key, row in meta['functions'].items() if key != 'db_fetch_assoc'} == packed_meta['functions']
assert {key:row for key, row in packed_meta['functions'].items() if key != 'db_fetch_row'} == typed_meta['functions'] == stock_meta['functions']
row = meta['functions']['db_fetch_assoc']
assert row['parameters'] == [{'name':'result', 'mode':'readonly_reference', 'type':'opaque<mysqli_result>'}]
assert row['result'] == 'dynamic' and row['abi'] == 'ordinary-opaque-record-v1'
assert 'boxed-table-archive-v1' in meta['services']

config = json.loads((here/'module.json').read_bytes())


def project(name, fixture, dependencies=None):
    app = work/name
    app.mkdir()
    manifest = config if dependencies is None else {**config, 'dependencies':dependencies}
    (app/'module.json').write_text(json.dumps(manifest))
    shutil.copyfile(fixture, app/'main.phs')
    return app


app = project('installed associative row', here/'main.phs')
fault = project('associative row allocation', here/'allocation.phs')
previous = project('typed prepared snapshot', here.parent/'prepared_results.phs')
previous_packed = project('previous packed row', here.parent/'boxed_row/main.phs')
control = work/'associative role denial'
control.mkdir()
(control/'module.json').write_text(json.dumps(config))
(control/'main.phs').write_text('''
$db = new mysqli();
$result mysqli_result = $db->query("SELECT 1");
$result->fetch_assoc();
''')

producer = work/'prior boxed consumer source'
producer.mkdir()
(producer/'module.json').write_text('{"name":"prior-boxed-reader","kind":"library","sources":["keys.phs"]}')
(producer/'keys.phs').write_text('''
export function prior_read_raw_zero(dynamic $row): int {
    foreach ($row as $key => $value) {
        if (is_string($key) && (string)$key === "0") { return (int)$value; }
    }
    return 0;
}
''')
prior_build = Path(os.fsdecode(run(typed/'scpp', 'build', producer).strip()))
prior_reader = work/'prior boxed consumer archive'
shutil.copytree(prior_build, prior_reader)
shutil.rmtree(producer)
_, reader_meta, reader_archives = package(prior_reader)
assert reader_meta['value_abis'] == meta['value_abis']

package_copy = work/'detached mysqli package'
package_copy.mkdir()
(package_copy/'module.json').write_bytes(valid)
shutil.copytree(archive.parent, package_copy/archive.parent.name)
detached_archive = package_copy/archive.parent.name/archive.name
detached = project('detached associative row', here/'detached.phs', {'runtime-mysqli':{'path':str(package_copy)},
                                                                    'prior-boxed-reader':{'path':str(prior_reader)}})


catalog = json.loads((stage/'runtime_2/module.json').read_bytes())
ambient = set()
for name in catalog.get('defaults', []):
    assert name == 'fields', name
    _, fields_meta, archives = package(stage/'runtime_2'/catalog['modules'][name])
    assert fields_meta['value_abis'] == meta['value_abis']
    ambient.update(archives)


def build(app, mode, selected):
    flags = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(stage/'scpp', 'build', *flags, app).strip()))
    manifest = json.loads((app/'.scpp'/mode/'compiler/generated/llvm-manifest.json').read_bytes())
    linked = set(map(Path, manifest['link_inputs']))
    assert manifest['runtime_mysqli_library'] and set(selected) <= linked <= set(selected) | ambient, manifest
    assert not any(manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe))) == {b'libmariadb.so.3', b'libc.so.6'}
    return exe


with tempfile.TemporaryDirectory(prefix='scpp-mysqli-assoc-hook-') as interposer, database(work, env) as sock:
    hook = Path(interposer)/'capture.so'
    run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
    expected = run(native, sock)
    assert expected == b'raw|string|duplicate|binary|null|alias|mixed-fetch|detached'
    trials = []
    for ordinal in (1, 4, 5):
        injected = {'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_ASSOC_ALLOC_AT':str(ordinal)}
        allocations = f'assoc allocation {ordinal} denied 1 released {ordinal-1}\n'.encode()
        outcome = run(native_allocation, sock, code=1, stderr=b'std::bad_alloc\n'+allocations, extra_env=injected)
        assert outcome == b'prior|38'
        trials.append((injected, allocations, outcome))
    source = stage/'mysqli'
    parked = work/'parked authoring sources'
    source.rename(parked)
    try:
        for mode in ('debug', 'release'):
            assert run(build(app, mode, [archive]), sock) == expected
            assert run(build(detached, mode, [detached_archive, *reader_archives]), sock) == b'detached|binary|null|prior-reader'
            failed = build(fault, mode, [archive])
            for injected, allocations, outcome in trials:
                assert run(failed, sock, code=1, stderr=b'allocation_failed\n'+allocations, extra_env=injected) == outcome
    finally:
        parked.rename(source)

    for old in (packed_archive, typed_archive):
        shutil.copytree(old.parent, pkg/old.parent.name, dirs_exist_ok=True)
    try:
        module.write_bytes(packed_selection)
        assert run(stage/'scpp', 'run', previous_packed, '--', sock) == b'packed|binary|null|protocols|aliases|exhausted'
        run(stage/'scpp', 'check', control, code=1, stderr=b'fetch_assoc')
        module.write_bytes(typed_selection)
        assert run(stage/'scpp', 'run', previous, '--', sock) == b'detached|once|status'
        run(stage/'scpp', 'check', control, code=1, stderr=b'fetch_assoc')
    finally:
        module.write_bytes(valid)
    assert run(stock/'scpp', 'run', previous, '--', sock) == b'detached|once|status'
    run(stock/'scpp', 'check', control, code=1, stderr=b'fetch_assoc')
    assert run(stage/'scpp', 'run', '--release', app, '--', sock) == expected
print(f'mysqli associative row {archive.parent.name} {archive.stem}')
print('prior boxed reader', reader_archives[0].parent.name, *(archive.stem for archive in reader_archives))
