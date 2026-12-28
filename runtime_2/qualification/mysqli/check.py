"""Qualify the Runtime 2 mysqli connection and query archive over a private Unix socket."""

import argparse
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import time

here = Path(__file__).resolve().parent
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('stage', type=Path)
parser.add_argument('work', type=Path)
parser.add_argument('--native', type=Path)
args = parser.parse_args()
stage, work = args.stage.resolve(), args.work.resolve()
work.mkdir()
launch = stage/'scpp'
php = os.getenv('PHP', 'php8.5')
env = dict(os.environ, XDEBUG_MODE='off', LC_ALL='C')
catalog = stage/'runtime_2/module.json'
package = stage/'runtime_2/mysqli'
manifest = json.loads((here/'module.json').read_text())


def run(*command, code=0, stderr=b'', extra_env=None):
    seen = subprocess.run(command, cwd=work, env=env | (extra_env or {}), capture_output=True, timeout=15)
    assert seen.returncode == code, (command, seen)
    assert seen.stderr == stderr if code == 0 else stderr in seen.stderr, (command, seen)
    return seen.stdout


def app(name, source=None, **config):
    root = work/name
    root.mkdir()
    (root/'module.json').write_text(json.dumps(manifest | {'name':name.replace(' ', '_')} | config))
    (root/'main.phs').write_text((here/'main.phs').read_text() if source is None else source)
    return root


def build(project, archive=None, mode='debug'):
    options = ('--release',) if mode == 'release' else ()
    exe = Path(os.fsdecode(run(launch, 'build', *options, project).strip())).resolve()
    generated = project/'.scpp'/mode/'compiler'/'generated'/'llvm-manifest.json'
    link = json.loads(generated.read_bytes())
    assert link['link_inputs'] == ([] if archive is None else [str(archive)]), link
    for name in ('support_sources', 'native_sources', 'bindings', 'helper_calls'):
        assert not link.get(name), (name, link)
    names = set(re.findall(rb'\(NEEDED\).*?\[(.*?)\]', run('readelf', '-d', exe)))
    assert names == ({b'libc.so.6'} if archive is None else {b'libc.so.6', b'libmariadb.so.3'}), names
    assert ('runtime_mysqli_library' in link) == (archive is not None)
    if archive is not None:
        assert not any(term in run('nm', '-u', exe) for term in (b'__cxa_throw', b'__gxx_personality', b'_Z'))
    return exe


@contextmanager
def database():
    sock = work/'fixture.sock'
    data = work/'data'
    install = subprocess.run(['mariadb-install-db', '--no-defaults', '--datadir='+str(data),
                              '--auth-root-authentication-method=normal'], env=env | {'TMPDIR':str(work)},
                             capture_output=True, timeout=15)
    assert install.returncode == 0, install
    options = ['--user=root'] if os.getuid() == 0 else []
    with (work/'server.log').open('w') as log:
        proc = subprocess.Popen(['mariadbd', '--no-defaults', '--datadir='+str(data), '--skip-networking',
                                 '--socket='+str(sock), '--pid-file='+str(work/'db.pid'), *options], stdout=log, stderr=log)
        try:
            for _ in range(120):
                assert proc.poll() is None, (work/'server.log').read_text()
                if sock.exists():
                    probe = subprocess.run(['mariadb-admin','--no-defaults','--socket='+str(sock),'-uroot','ping'],
                                           capture_output=True, timeout=2)
                    if probe.returncode == 0:
                        break
                time.sleep(.05)
            else:
                raise RuntimeError('Private MariaDB did not start')
            yield sock
        finally:
            proc.terminate()
            proc.wait(timeout=8)


project = app('mysqli public lifecycle')
defaults = app('mysqli connection defaults', (here/'defaults.phs').read_text())
allocation = app('mysqli result allocation', (here/'allocation.phs').read_text())
original = json.loads(catalog.read_bytes())
assert 'mysqli' not in original['modules']
run(launch, 'check', project, code=1, stderr=b'Unknown submodule: runtime::mysqli')
generation = run(php, stage/'publish_mysqli.php', '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == original | {'modules':original['modules'] | {'mysqli':'mysqli'}}
metadata = package/generation/'interface.json'
report = json.loads(metadata.read_bytes())
assert hashlib.sha256(metadata.read_bytes()).hexdigest() == generation
assert report['records'] == {key:{'storage':'nullable-shared-owner-v3'} for key in ('mysqli','mysqli_result')}
assert report['functions']['db_query']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_query']['result'] == 'result_or_bool<mysqli_result>'
assert 'mysqli-connector-companion' in report['services']
digest, = report['archives']
archive = metadata.with_name(digest + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
print('mysqli', generation, digest, report['requires'].get('collections'), flush=True)

hook = work/'mysqli.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
connection_defaults = (
    b'127.0.0.1|||-|3306|-|0\n'
    b'host|||-|3306|-|0\n'
    b'host|user||-|3306|-|0\n'
    b'host|user|password|-|3306|-|0\n'
    b'host|user|password|db|3306|-|0\n'
    b'host|user|password|db|3456|-|0\n'
    b'host|user|password|db|3456|/test.sock|0\n'
)
trace = b'14 connects 14 closes 0/0 results 0 allocation denials\n'
expected = b'public|rows|false|true|rollback'

sources = stage/'mysqli'
moved = sources.rename(work/'detached authoring source')
try:
    with database() as sock:
        if args.native:
            assert run(args.native.resolve(), sock) == expected
        for mode in ('debug', 'release'):
            assert run(build(project, archive, mode), sock) == expected
            assert run(build(defaults, archive, mode), stderr=connection_defaults * 2 + trace,
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DEFAULTS':'1'}) == b'defaults|invalid'
            assert run(build(allocation, archive, mode), sock, code=1,
                       stderr=b'allocation_failed\n0 connects 1 closes 2/2 results 1 allocation denials\n',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_RESULT_ALLOCATION':'1'}) == b'2'
        assert run(launch, 'run', project, '--', sock) == expected

        detached = work/'detached mysqli package'
        shutil.copytree(package, detached)
        client = app('ordinary mysqli client', '''
$cli = cli_arguments();
$socket string = $cli[1];
$host string = "localhost";
$user string = "root";
$empty string = "";
$db mysqli = db_connect($host, $user, $empty, $empty, 0, $socket);
$sql string = "SET @proof = 5";
if (db_query($db, $sql) !== true) { return 16; }
$sql = "SELECT FROM";
if (db_query($db, $sql) !== false) { return 17; }
$sql = "SELECT 1 UNION ALL SELECT 2";
$rows mysqli_result = db_query($db, $sql);
db_close($db);
if (db_result_num_rows($rows) !== 2) { return 18; }
echo "detached";
''', dependencies={'runtime-mysqli':{'path':str(detached)}})
        assert run(build(client, detached/generation/archive.name), sock) == b'detached'
finally:
    moved.rename(sources)

selection = package/'module.json'
selected = selection.read_bytes()


def reject(change, reason):
    altered = json.loads(metadata.read_bytes())
    change(altered)
    bytes_ = json.dumps(altered).encode()
    pin = hashlib.sha256(bytes_).hexdigest()
    directory = package/pin
    directory.mkdir(exist_ok=True)
    (directory/'interface.json').write_bytes(bytes_)
    shutil.copyfile(archive, directory/archive.name)
    selection.write_text(json.dumps(json.loads(selected) | {'publication':pin}))
    try:
        run(launch, 'check', project, code=1, stderr=reason)
    finally:
        selection.write_bytes(selected)


reject(lambda data: data['functions']['db_query'].update(result='result_or_false<mysqli_result>'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_query']['parameters'][1].update(mode='value'), b'Invalid parameter in db_query')
damaged = archive.read_bytes()
try:
    archive.write_bytes(b'changed')
    run(launch, 'check', project, code=1, stderr=b'archive')
finally:
    archive.write_bytes(damaged)
absent = archive.with_suffix('.withdrawn')
archive.rename(absent)
try:
    run(launch, 'check', project, code=1, stderr=b'archive')
finally:
    absent.rename(archive)
build(project, archive)

for name, text, failure, options in (
    ('private connector', 'db_native_init();', b'Unknown function: db_native_init', {}),
    ('deferred dynamic row', 'db_fetch_row();', b'Unknown function: db_fetch_row', {}),
    ('readonly property', '$db = new mysqli(); $db->errno = 5;', b'read-only', {}),
    ('unknown PHP member', '$db = new mysqli(); $db->prepare("SELECT 1");', b'Unknown method', {}),
    ('general API required', 'db_connect();', b'Unknown function: db_connect', {'general_api':False}),
):
    run(launch, 'check', app(name, text, **options), code=1, stderr=failure)

php_only = app('mysqli PHP without general API', '''
$db = new mysqli();
if ($db->connect_errno !== 2002) { return 19; }
$db->close();
echo "php";
''', general_api=False)
assert run(build(php_only, archive), stderr=connection_defaults.splitlines(keepends=True)[0] +
           b'1 connects 1 closes 0/0 results 0 allocation denials\n',
           extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DEFAULTS':'1'}) == b'php'

numeric = app('unrelated numeric client', 'echo 42;', dependencies={'runtime':{'modules':['numeric']}})
assert run(build(numeric)) == b'42'
print('mysqli live lifecycle, all arities, tagged queries, rollback and detached archive verified')
