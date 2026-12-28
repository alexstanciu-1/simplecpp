"""Install and exercise the private scalar-only mysqli retained-slot witness in a copied SDK."""

import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess

here = Path(__file__).resolve().parent
repo = here.parents[2]
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('socket', type=Path)
parser.add_argument('--native', type=Path)
args = parser.parse_args()
work = args.work.resolve()
work.mkdir()
stage = work/'sdk'
shutil.copytree(args.stage.resolve(), stage, ignore=shutil.ignore_patterns('mysqli-build'))
launcher = stage/'scpp'
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
catalog = stage/'runtime_2/module.json'
archive_root = stage/'runtime_2/mysqli'
selection = archive_root/'module.json'
initial_catalog = json.loads(catalog.read_bytes())
initial_selection = selection.read_bytes()

def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, source, dependencies=None):
    folder = work/name
    folder.mkdir()
    manifest = json.loads((here/'module.json').read_bytes())
    if dependencies is not None:
        manifest['dependencies'] = dependencies
    (folder/'module.json').write_text(json.dumps(manifest))
    (folder/'main.phs').write_text(source)
    return folder


for relative in (
    'compiler/04_analyze/prepare/authored_roles.php',
    'compiler/04_analyze/prepare/bound_slots.php',
    'compiler/04_analyze/prepare/prepare.php',
    'compiler/05_backend/lowering/runtime_calls.php',
    'compiler/05_backend/emit_llvm_2/mysqli.php',
    'compiler/05_backend/emit_llvm_2/renderer.php',
    'compiler/05_backend/emit_llvm_2/target.php',
    'compiler/types/availability.php',
    'compiler/types/library.php',
):
    shutil.copyfile(repo/relative, stage/relative)

authoring = stage/'mysqli'
for name in ('lifecycle.c', 'lifecycle.phs', 'statements.phs', 'retained_proof.phs'):
    shutil.copyfile(repo/'runtime_2/mysqli'/name, authoring/name)
source_manifest = authoring/'module.json'
sources = json.loads(source_manifest.read_bytes())
assert 'retained_proof.phs' not in sources['sources']
sources['sources'].append('retained_proof.phs')
source_manifest.write_text(json.dumps(sources))

positive = app('live scalar slots', (here/'retained_slots.phs').read_text())
run(launcher, 'check', positive, code=1,
    stderr=b'Unknown method' if 'mysqli' in initial_catalog['modules'] else b'Unknown submodule')
pin = run(os.getenv('PHP', 'php8.5'), stage/'publish_mysqli.php', '--activate').decode().strip()
metadata = archive_root/pin/'interface.json'
report = json.loads(metadata.read_bytes())
assert hashlib.sha256(metadata.read_bytes()).hexdigest() == pin
assert 'mysqli-retained-slot-proof-v1' in report['services']
assert 'boxed-table-archive-v1' not in report['services']
digest, = report['archives']
archive = metadata.with_name(digest + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
authoring.rename(work/'detached authoring source')

hook = work/'retained.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'retained_slot_interpose.c', '-o', hook)

def build(project, mode):
    options = ('--release',) if mode == 'release' else ()
    executable = Path(os.fsdecode(run(launcher, 'build', *options, project).strip()))
    manifest = project/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
    link = json.loads(manifest.read_bytes())
    assert link['link_inputs'] == [str(archive)], link
    for name in ('support_sources', 'native_sources', 'bindings', 'helper_calls'):
        assert not link.get(name), (name, link)
    dependencies = set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', executable)))
    assert dependencies == {b'libmariadb.so.3', b'libc.so.6'}, dependencies
    return executable


sock = args.socket.resolve()
expected = b'current|binary|rollback|rebind|retry|closed'
if args.native:
    assert run(args.native.resolve(), sock) == expected
fault = app('retained slot denial', (here/'retained_slot_denial.phs').read_text())
for mode in ('debug', 'release'):
    assert run(build(positive, mode), sock) == expected
    executable = build(fault, mode)
    for reason, inspections in (('stage', b'2'), ('capture', b'1')):
        trace = (b'1 retained pack released before connection close\nallocation_failed\n'
                 b'1/1 retained slots 2/2 captures 2 execute ' + inspections + b' count 1 denial\n')
        assert run(executable, reason, sock, code=1, stderr=trace,
                   extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RETAINED_FAULT':reason}) == b'prior-row|retry'

origin = '$db = new mysqli(); $origin = $db->prepare("SELECT ?"); $s mysqli_stmt = $origin; '
escape = b'Bound owner must stay confined without aliases of unproven lifetime'
for name, suffix, diagnostic in (
    ('temporary', '$s->bind_param("i",17);', b'Retaining call requires a stable typed slot'),
    ('narrow slot lifetime', 'if (true) { $n = 7; $s->bind_param("i",$n); }', b'Bound parameter may expire'),
    ('early alias', '$alias = $s; $n = 7; $s->bind_param("i",$n);', escape),
    ('late alias', '$n = 7; $s->bind_param("i",$n); $alias = $s;', escape),
    ('nonfresh receiver', '$alias = $s; $n = 7; $alias->bind_param("i",$n);', b'Retaining call requires a fresh local owner'),
    ('wrong kind', '$n = true; $s->bind_param("i",$n);', b'Unsupported retained slot type'),
    ('empty tail', '$s->bind_param("");', b'requires at least one retained slot'),
):
    run(launcher, 'check', app(name, origin + suffix), code=1, stderr=diagnostic)
run(launcher, 'check', app('return statement', 'function leak(): mysqli_stmt { ' + origin +
                           '$n = 7; $s->bind_param("i",$n); return $s; } leak();'), code=1, stderr=escape)

raw = 'db_retained_slot_bridge();'
run(launcher, 'check', app('raw catalog bridge', raw), code=1, stderr=b'Unknown function: db_retained_slot_bridge')
run(launcher, 'check', app('raw archive bridge', raw, {'runtime-mysqli':{'path':str(archive_root)}}),
    code=1, stderr=b'Unknown function: db_retained_slot_bridge')
run(launcher, 'check', app('raw native slot stage', 'db_native_retained_stage();'),
    code=1, stderr=b'Unknown function: db_native_retained_stage')

selected = selection.read_bytes()
try:
    selection.write_bytes(initial_selection)
    run(launcher, 'check', positive, code=1, stderr=b'Unknown method')
finally:
    selection.write_bytes(selected)

print('mysqli scalar retained-slot proof', pin, digest)
