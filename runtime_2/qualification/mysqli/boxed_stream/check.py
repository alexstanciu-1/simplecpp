"""Qualify installed boxed mysqli streaming against native Connector/C."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys

here = Path(__file__).resolve().parent
repo = here.parents[3]
sys.path.insert(0, str(here.parent))
from fixture import database

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('prior', type=Path, help='compatible 62-export mysqli package')
parser.add_argument('work', type=Path)
parser.add_argument('native', type=Path, help='native executable using unchanged verify_cursor')
parser.add_argument('native_allocation', type=Path)
parser.add_argument('native_modes', type=Path)
args = parser.parse_args()
stage, prior, work = (getattr(args, name).resolve() for name in ('stage', 'prior', 'work'))
work.mkdir()
launcher = stage/'scpp'
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert (seen.returncode, seen.stderr) == (code, stderr), (command, seen)
    return seen.stdout


def publication(path):
    manifest = (path/'module.json').read_bytes()
    generation = path/json.loads(manifest)['publication']
    interface = (generation/'interface.json').read_bytes()
    assert hashlib.sha256(interface).hexdigest() == generation.name
    index = json.loads(interface)
    digest, = index['archives']
    archive = generation/(digest + '.a')
    assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
    return manifest, index, archive


def project(name, source):
    path = work/name
    path.mkdir()
    shutil.copyfile(here/'module.json', path/'module.json')
    (path/'main.phs').write_text(source)
    return path


def build(app, archive, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launcher, 'build', *options, app).strip()))
    generated = app/'.scpp'/mode/'compiler'/'generated'
    manifest = json.loads((generated/'llvm-manifest.json').read_text())
    _, _, fields = publication(stage/'runtime_2/fields')
    assert set(manifest['link_inputs']) == {str(archive), str(fields)}, manifest
    assert manifest['runtime_mysqli_library']
    assert all(not manifest.get(key) for key in ('support_sources', 'native_sources', 'bindings', 'helper_calls'))
    assert not list(generated.rglob('*.cpp'))
    linked = run('readelf', '-d', exe)
    assert set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', linked)) == {b'libmariadb.so.3', b'libc.so.6'}
    return exe


def stream_source(portable):
    fixtures = repo/'compiler/tests/fixtures/resource_modules'
    witness = (fixtures/'mysqli_cursor.phs').read_text()
    controls = (fixtures/'mysqli.phs').read_text().split('function received_bytes', 1)[0]
    entry = (
        '$cli = cli_arguments();\n'
        '$db = new mysqli("localhost", "root", "", "test", 0, $cli[1]);\n'
        'return verify_cursor($db);\n'
    )
    if portable:
        # Keep the SQL and cursor flow. The installed frontend gates these source conversions independently.
        witness = witness.replace('consume_then_throw((mysqli_cursor)$s->open_cursor());',
                                  '$cancel mysqli_cursor = $s->open_cursor(); consume_then_throw($cancel);')
        witness = re.sub(r'\$(stream|buffered) = \(mysqli_(?:cursor|result)\)([^;]+);',
                         r'if (!(take($\1) = \2)) { return 97; }', witness)
        witness = re.sub(r'= (\$row\[[01]\]);', r'= (int)\1;', witness)
        witness = witness.replace('$long string = $saved[0]; $decimal float = $saved[1];',
                                  '$long = (string)$saved[0]; $decimal = (string)$saved[1];')
        witness = witness.replace('$decimal !== 1.25', '$decimal !== "1.25"')
        witness = witness.replace('$row === null', 'is_null($row)').replace('$row[0] !== null', '!is_null($row[0])')
        witness = witness.replace('$row[1] !== null', '!is_null($row[1])')
        controls = re.sub(r'= (\$row\[[01]\]);', r'= (int)\1;', controls)
        assert '(mysqli_cursor)' not in witness and '(mysqli_result)' not in witness
    return witness + controls + entry


manifest = stage/'runtime_2/mysqli/module.json'
selected, index, archive = publication(manifest.parent)
old_selection, old_index, old_archive = publication(prior)
assert index['records'] == old_index['records']
assert index['requires'] == old_index['requires']
assert index['value_abis'] == old_index['value_abis']
exports = index['functions'].copy()
open_row = exports.pop('db_statement_open_cursor')
next_row = exports.pop('db_cursor_next')
assert open_row['result'] == 'result_or_false<mysqli_cursor>'
assert next_row['parameters'] == [
    {'name':'cursor', 'mode':'readonly_reference', 'type':'opaque<mysqli_cursor>'},
    {'name':'row', 'mode':'reference', 'type':'dynamic'},
]
assert exports == old_index['functions']
assert next_row['result'] == 'int64' and next_row['abi'] == 'ordinary-opaque-record-v1'

published = project('published unchanged', stream_source(portable=False))
app = project('portable stream witness', stream_source(portable=True))
allocation = project('allocation', (here/'allocation.phs').read_text())
modes = project('modes', (here/'modes.phs').read_text())
typed = project('typed cursor', (here.parent/'typed_cursor.phs').read_text())
hook = work/'stream.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)

# The unchanged fixture creates its own stored routine names. Give each replay an independent schema.
for label, executable in (
    ('native', args.native.resolve()),
    ('debug', build(published, archive)),
    ('release', build(published, archive, 'release')),
    ('portable debug', build(app, archive)),
    ('portable release', build(app, archive, 'release')),
):
    db = work/label
    db.mkdir()
    with database(db, env) as sock:
        assert run(executable, sock) == b''

db = work/'focused'
db.mkdir()
with database(db, env) as sock:
    for mode, failed, misuse in (
        ('native', args.native_allocation.resolve(), args.native_modes.resolve()),
        ('debug', build(allocation, archive), build(modes, archive)),
        ('release', build(allocation, archive, 'release'), build(modes, archive, 'release')),
    ):
        for ordinal in (1, 3, 5, 6, 7, 8, 9):
            counts = f'stream buffered 0 rows 1 allocation {ordinal} denied 1 released {ordinal-1} metadata 1/1\n'
            diagnostic = b'std::bad_alloc\n' if mode == 'native' else b'allocation_failed\n'
            assert run(failed, sock, code=1, stderr=diagnostic + counts.encode(),
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_STREAM_ALLOC_AT':str(ordinal)}) == b'prior|drained|retry'
        for shape, diagnostic, output in (
            ('typed-next', b'wrong cursor advance operation\n', b'prior|drained'),
            ('boxed-advance', b'wrong cursor advance operation\n', b'drained'),
            ('boxed-get', b'expected typed cursor\n', b'drained'),
        ):
            assert run(misuse, shape, sock, code=1, stderr=diagnostic) == output

    shutil.copytree(old_archive.parent, manifest.parent/old_archive.parent.name, dirs_exist_ok=True)
    typed_trace = run(build(typed, archive), sock)
    try:
        manifest.write_bytes(old_selection)
        denied = subprocess.run([launcher, 'build', app], cwd=work, env=env, capture_output=True, timeout=15)
        assert denied.returncode == 1 and b'Unknown method mysqli_cursor::next' in denied.stderr, denied
        assert run(build(typed, manifest.parent/old_archive.parent.name/old_archive.name), sock) == typed_trace
    finally:
        manifest.write_bytes(selected)
    build(app, archive)

print(f'{archive.parent.name} {archive.stem}')
print('Native published streaming and installed controls passed. Allocation, wrong-mode, prior pin and buffered controls matched.')
