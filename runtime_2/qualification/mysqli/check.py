"""Qualify the activated Runtime 2 mysqli archive over a private Unix socket."""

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
parser.add_argument('--native-transactions', type=Path)
parser.add_argument('--native-statements', type=Path)
parser.add_argument('--native-prepared-results', type=Path)
parser.add_argument('--native-prepared-cells', type=Path)
parser.add_argument('--native-prepared-allocation', type=Path)
parser.add_argument('--native-typed-cursor', type=Path)
parser.add_argument('--native-cursor-diagnostics', type=Path)
parser.add_argument('--native-cursor-allocation', type=Path)
parser.add_argument('--native-direct-cursor', type=Path)
parser.add_argument('--native-direct-locale', type=Path)
parser.add_argument('--native-retained-slots', type=Path)
parser.add_argument('--native-id-slice', type=Path)
parser.add_argument('--native-batch-row', type=Path)
parser.add_argument('--native-batch-bulk', type=Path)
parser.add_argument('--native-batch-bulk-fault', type=Path)
parser.add_argument('--native-batch-bulk-returning', type=Path)
parser.add_argument('--prior-batch-rows', type=Path)
parser.add_argument('--prior-id-slices', type=Path)
parser.add_argument('--prior-retained-slots', type=Path)
parser.add_argument('--prior-direct-cursors', type=Path)
parser.add_argument('--prior-prepared-cursors', type=Path)
parser.add_argument('--prior-prepared-results', type=Path)
parser.add_argument('--prior-statements', type=Path)
parser.add_argument('--prior-transactions', type=Path)
parser.add_argument('--prior-lifecycle', type=Path)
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
    if project.name == 'mysqli transactions':
        ir = '\n'.join((generated.parent/filename).read_text() for filename in link['sources'].values())
        assert '%r_mysqli_transaction_state = type { i64, i64, i64 }' in ir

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
                                 '--general-log', '--general-log-file='+str(work/'commands.log'),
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
transactions = app('mysqli transactions', (here/'transactions.phs').read_text())
statements = app('mysqli statements', (here/'statements.phs').read_text())
statement_allocation = app('mysqli statement allocation', (here/'statement_allocation.phs').read_text())
prepared_results = app('mysqli prepared results', (here/'prepared_results.phs').read_text())
prepared_allocation = app('mysqli prepared allocation', (here/'prepared_allocation.phs').read_text())
typed_cursor = app('mysqli typed cursor', (here/'typed_cursor.phs').read_text())
cursor_allocation = app('mysqli cursor allocation', (here/'cursor_allocation.phs').read_text())
cursor_diagnostics = app('mysqli cursor diagnostics', (here/'cursor_diagnostics.phs').read_text())
direct_cursor = app('mysqli direct cursor', (here/'direct_cursor.phs').read_text(), sources=['main.phs', 'direct.phs'])
shutil.copyfile(here/'direct_cursor_rows.phs', direct_cursor/'direct.phs')
direct_locale = app('mysqli direct cursor locale', (here/'direct_cursor_locale.phs').read_text())
retained = app('mysqli PHP retained slots', (here/'retained_slots.phs').read_text())
retained_fault = app('mysqli retained slot denial', (here/'retained_slot_denial.phs').read_text())
id_slice = app('mysqli ID slice', (here/'id_slice.phs').read_text(), sources=['main.phs', 'id_slice_rows.phs'])
shutil.copyfile(here/'id_slice_rows.phs', id_slice/'id_slice_rows.phs')
batch_row = app('mysqli batch row', (here/'batch_row.phs').read_text())
batch_fault = app('mysqli batch row denial', (here/'batch_row_denial.phs').read_text())
batch_bulk = app('mysqli batch bulk', (here/'batch_bulk.phs').read_text())
batch_bulk_fault = app('mysqli batch bulk fault', (here/'batch_bulk_fault.phs').read_text())
batch_bulk_returning = app('mysqli batch bulk returning', (here/'batch_bulk_returning.phs').read_text())
original = json.loads(catalog.read_bytes())
assert 'mysqli' not in original['modules']
run(launch, 'check', project, code=1, stderr=b'Unknown submodule: runtime::mysqli')
generation = run(php, stage/'publish_mysqli.php', '--activate').decode().strip()
assert json.loads(catalog.read_bytes()) == original | {'modules':original['modules'] | {'mysqli':'mysqli'}}
selection = package/'module.json'
selected = selection.read_bytes()
metadata = package/generation/'interface.json'
report = json.loads(metadata.read_bytes())
assert hashlib.sha256(metadata.read_bytes()).hexdigest() == generation
status_fields = [['autocommit', 'bool_t'], ['available', 'bool_t'], ['in_transaction', 'bool_t']]
assert report['records'] == {key:{'storage':'nullable-shared-owner-v3'} for key in ('mysqli','mysqli_batch','mysqli_cursor','mysqli_layout','mysqli_result','mysqli_stmt')} | {
    'mysqli_transaction_state':{'storage':'inline-readonly-managed-v1', 'fields':status_fields},
}
assert report['functions']['db_transaction_status']['result'] == 'inline<mysqli_transaction_state>'
assert report['functions']['db_transaction_status']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_prepare']['result'] == 'result_or_false<mysqli_stmt>'
assert report['functions']['db_prepare']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_statement_get_result']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_statement_get_result']['result'] == 'result_or_false<mysqli_result>'
assert report['functions']['db_cursor_get_float']['result'] == 'float64'
assert report['functions']['db_cursor_get_float']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_statement_open_typed_cursor']['result'] == 'result_or_false<mysqli_cursor>'
assert report['functions']['db_open_typed_cursor']['result'] == 'result_or_false<mysqli_cursor>'
assert report['functions']['db_open_typed_cursor']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_retained_slot_bridge']['abi'] == 'ordinary-opaque-record-v1'
assert 'mysqli-prepared-cursor-v1' in report['services']
assert 'mysqli-retained-slot-proof-v1' in report['services']
assert report['functions']['db_id_slice_bridge']['abi'] == 'ordinary-opaque-record-v1'
assert 'mysqli-id-slice-v1' in report['services']
assert report['functions']['db_batch_add_floats']['parameters'][1] == {
    'name':'values', 'mode':'readonly_reference', 'type':'vector<float64>',
}
assert report['functions']['db_batch_add_floats']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_batch_clear']['result'] == 'void'
assert report['functions']['db_execute_batch_row']['result'] == 'bool'
assert report['functions']['db_execute_batch']['result'] == 'bool'
assert report['functions']['db_execute_batch']['abi'] == 'ordinary-opaque-record-v1'
assert report['requires'].get('collections')
assert 'boxed-table-archive-v1' not in report['services']
assert 'composed-elements' in report['services']
assert report['functions']['db_query']['abi'] == 'ordinary-opaque-record-v1'
assert report['functions']['db_query']['result'] == 'result_or_bool<mysqli_result>'
assert 'mysqli-connector-companion' in report['services']
digest, = report['archives']
archive = metadata.with_name(digest + '.a')
assert hashlib.sha256(archive.read_bytes()).hexdigest() == digest
print('mysqli', generation, digest, report['requires'].get('collections'), flush=True)

hook = work/'mysqli.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'interpose.c', '-o', hook)
retained_hook = work/'retained.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'retained_slot_interpose.c', '-o', retained_hook)
batch_hook = work/'batch-row.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'batch_row_interpose.c', '-o', batch_hook)
bulk_hook = work/'batch-bulk.so'
run('clang', '-std=c17', '-Wall', '-Wextra', '-Werror', '-fPIC', '-shared', here/'batch_bulk_interpose.c', '-o', bulk_hook)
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

def transaction_run(exe, sock):
    log = work/'commands.log'
    previous = log.stat().st_size
    assert run(exe, sock) == b'transactions|rollback|readonly-snapshot'
    lines = log.read_bytes()[previous:].splitlines()
    markers = [i for i, line in enumerate(lines) if b'scpp_tx_status_' in line]
    assert len(markers) == 2, lines
    before, after = markers
    connection = re.search(rb'(\d+)\s+Query\s+', lines[before])[1]
    assert connection == re.search(rb'(\d+)\s+Query\s+', lines[after])[1], lines
    assert b'scpp_tx_status_before' in lines[before] and b'scpp_tx_status_after' in lines[after], lines
    for line in lines[before+1:after]:
        assert re.search(rb'\b' + connection + rb'\s+', line) is None, lines[before:after+1]


def statement_run(exe, sock):
    trace = b'8 statements 8 statement closes 3 connection closes 0 allocation denials\n'
    assert run(exe, sock, stderr=trace, extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_STATEMENTS':'1'}) == b'prepare|reexecute|alias-close'


def prepared_denial(exe, sock, native=False):
    amount = b'1' if native else b'2'
    diagnostic = b'std::bad_alloc' if native else b'allocation_failed'
    trace = (amount + b' prepared results released before caller retry\n' + diagnostic +
             b'\n3/3 metadata 3/3 prepared results 1 allocation denials\n')
    for fault in ('capture', 'row'):
        assert run(exe, sock, code=1, stderr=trace,
                   extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_PREPARED_ALLOCATION':fault}) == b'prior|retry'


private = work/'inspection provider'
inspection_pin = run(php, here/'publish_prepared_inspection.php', stage, private).decode().strip()
inspection_package = private/'package'
inspection_meta = inspection_package/inspection_pin/'interface.json'
inspection_report = json.loads(inspection_meta.read_bytes())
assert hashlib.sha256(inspection_meta.read_bytes()).hexdigest() == inspection_pin
inspection_digest, = inspection_report['archives']
inspection_archive = inspection_meta.with_name(inspection_digest + '.a')
assert hashlib.sha256(inspection_archive.read_bytes()).hexdigest() == inspection_digest
(private/'source').rename(work/'detached inspection source')
inspection = app('detached typed prepared inspection', (here/'prepared_inspection.phs').read_text(),
                 dependencies={'runtime-mysqli':{'path':str(inspection_package)}})
inspection_bytes = b'a\0' + b'x'*257 + b'\xff|null|1.25|-12'
prepared_output = b'detached|once|status'

def check_cursor_diagnostics(executable, sock):
    diagnostics = {
        'bad': b'invalid typed cursor layout code',
        'empty': b'empty typed cursor layout',
        'before': b'typed cursor has no current row',
        'type': b'typed cursor slot has wrong type or is null',
        'null': b'typed cursor slot has wrong type or is null',
        'out': b'typed cursor slot outside projection',
    }
    for mode, message in diagnostics.items():
        seen = subprocess.run([executable, mode, sock], env=env, capture_output=True, timeout=8)
        assert (seen.returncode, seen.stdout, seen.stderr) == (1, b'finally|', message + b'\n'), seen


def check_direct_cursor(executable, sock):
    trace = b'31/31 direct results 0 buffered 0 statement stores\n'
    assert run(executable, sock, stderr=trace,
               extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DIRECT_TRACE':'1'}) == b'streamed|counted|ranges|alias'


def check_direct_locale(executable, sock):
    trace = b'cannot create numeric locale\n2/2 direct results 0 buffered 0 statement stores\n'
    assert run(executable, sock, code=1, stderr=trace, extra_env={
        'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DIRECT_TRACE':'1', 'SCPP_MYSQLI_DIRECT_LOCALE':'1',
    }) == b'prior|retry'


def check_batch_row(executable, sock):
    trace = b'10 binds 10 executes 0 array-mode sets 0/0 text copies 0 denial\n'
    assert run(executable, sock, stderr=trace, extra_env={
        'LD_PRELOAD':str(batch_hook), 'SCPP_MYSQLI_BATCH_ROW':'trace',
    }) == b'snapshot|pending|alias|empty|detached|retry|retained'


def batch_denial(executable, sock):
    for reason, trace, prior in (
        ('column', b'1 binds 1 executes 0 array-mode sets 1/1 text copies 1 denial', b'prior-column|retry'),
        ('row', b'2 binds 2 executes 0 array-mode sets 0/0 text copies 1 denial', b'prior-row|retry'),
    ):
        assert run(executable, reason, sock, code=1, stderr=b'allocation_failed\n' + trace + b'\n',
                   extra_env={'LD_PRELOAD':str(batch_hook), 'SCPP_MYSQLI_BATCH_ROW':reason}) == prior


def check_batch_bulk(executable, sock):
    trace = b'3 enables 3 resets 0 nonzero resets 5 binds 5 executes 0 host denials 0 allocation denial\n'
    assert run(executable, sock, stderr=trace, extra_env={
        'LD_PRELOAD':str(bulk_hook), 'SCPP_MYSQLI_BATCH_BULK':'trace',
    }) == b'bulk|rollback|row|scalar'


def bulk_failures(executable, sock, native=False):
    for reason, resets, binds, executes in (
        ('bind', 2, 3, 2), ('execute', 2, 3, 3), ('bind-reset', 2, 3, 2), ('enable', 1, 2, 2),
    ):
        trace = (f'2 enables {resets} resets 0 nonzero resets {binds} binds {executes} executes '
                 '1 host denials 0 allocation denial\n').encode()
        assert run(executable, reason, sock, stderr=trace, extra_env={
            'LD_PRELOAD':str(bulk_hook), 'SCPP_MYSQLI_BATCH_BULK':reason,
        }) == b'diagnostic|retry|scalar'
    if not native:
        trace = (b'allocation_failed\n2 enables 2 resets 0 nonzero resets 3 binds 2 executes '
                 b'1 host denials 1 allocation denial\n')
        assert run(executable, 'diagnostic', sock, code=1, stderr=trace, extra_env={
            'LD_PRELOAD':str(bulk_hook), 'SCPP_MYSQLI_BATCH_BULK':'diagnostic',
        }) == b'retry|scalar'


sources = stage/'mysqli'
moved = sources.rename(work/'detached authoring source')
try:
    with database() as sock:
        cursor_trace = b'streamed|drained|alias|range|multi|final|counted'
        retained_trace = b'current|binary|rollback|rebind|retry|closed'
        slice_trace = b'frozen|ordered|released|null|bounds|retry|receiver|diagnostics|retained'
        if args.native_batch_bulk:
            check_batch_bulk(args.native_batch_bulk.resolve(), sock)
        returning = run(args.native_batch_bulk_returning.resolve(), sock) if args.native_batch_bulk_returning else None
        if args.native_batch_bulk_fault:
            bulk_failures(args.native_batch_bulk_fault.resolve(), sock, native=True)
        if args.native_batch_row:
            check_batch_row(args.native_batch_row.resolve(), sock)
        if args.native_id_slice:
            assert run(args.native_id_slice.resolve(), sock) == slice_trace
        if args.native_retained_slots:
            assert run(args.native_retained_slots.resolve(), sock) == retained_trace
        if args.native_direct_locale:
            check_direct_locale(args.native_direct_locale.resolve(), sock)
        if args.native_direct_cursor:
            check_direct_cursor(args.native_direct_cursor.resolve(), sock)
        if args.native_typed_cursor:
            assert run(args.native_typed_cursor.resolve(), sock) == cursor_trace
        if args.native_cursor_diagnostics:
            check_cursor_diagnostics(args.native_cursor_diagnostics.resolve(), sock)
        if args.native_cursor_allocation:
            assert run(args.native_cursor_allocation.resolve(), sock, code=1,
                       stderr=b'std::bad_alloc\n1 binds 1 drains 0 stores 1 allocation denials\n',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_CURSOR_ALLOCATION':'native'}) == b'prior|drained|retry'
        if args.native:
            assert run(args.native.resolve(), sock) == expected
        if args.native_transactions:
            transaction_run(args.native_transactions.resolve(), sock)
        if args.native_statements:
            statement_run(args.native_statements.resolve(), sock)
        if args.native_prepared_results:
            assert run(args.native_prepared_results.resolve(), sock) == prepared_output
        if args.native_prepared_cells:
            assert run(args.native_prepared_cells.resolve(), sock) == inspection_bytes
        if args.native_prepared_allocation:
            prepared_denial(args.native_prepared_allocation.resolve(), sock, native=True)
        for mode in ('debug', 'release'):
            check_batch_bulk(build(batch_bulk, archive, mode), sock)
            bulk_failures(build(batch_bulk_fault, archive, mode), sock)
            if returning is not None:
                assert run(build(batch_bulk_returning, archive, mode), sock) == returning
            check_batch_row(build(batch_row, archive, mode), sock)
            batch_denial(build(batch_fault, archive, mode), sock)
            assert run(build(id_slice, archive, mode), sock) == slice_trace
            assert run(build(retained, archive, mode), sock) == retained_trace
            executable = build(retained_fault, archive, mode)
            for reason, inspections in (('stage', b'2'), ('capture', b'1')):
                denial_trace = (b'1 retained pack released before connection close\nallocation_failed\n'
                                b'1/1 retained slots 2/2 captures 2 execute ' + inspections + b' count 1 denial\n')
                assert run(executable, reason, sock, code=1, stderr=denial_trace,
                           extra_env={'LD_PRELOAD':str(retained_hook), 'SCPP_MYSQLI_RETAINED_FAULT':reason}) == b'prior-row|retry'
            check_direct_cursor(build(direct_cursor, archive, mode), sock)
            check_direct_locale(build(direct_locale, archive, mode), sock)
            assert run(build(typed_cursor, archive, mode), sock) == cursor_trace
            check_cursor_diagnostics(build(cursor_diagnostics, archive, mode), sock)
            assert run(build(cursor_allocation, archive, mode), sock, code=1,
                       stderr=b'allocation_failed\n1 binds 1 drains 0 stores 1 allocation denials\n',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_CURSOR_ALLOCATION':'1'}) == b'prior|drained|retry'
            assert run(build(project, archive, mode), sock) == expected
            transaction_run(build(transactions, archive, mode), sock)
            statement_run(build(statements, archive, mode), sock)
            assert run(build(prepared_results, archive, mode), sock) == prepared_output
            assert run(build(inspection, inspection_archive, mode), sock) == inspection_bytes
            prepared_denial(build(prepared_allocation, archive, mode), sock)
            assert run(build(statement_allocation, archive, mode), sock, code=1,
                       stderr=b'allocation_failed\n2 statements 2 statement closes 1 connection closes 1 allocation denials\n',
                       extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_STATEMENT_ALLOCATION':'1'}) == b'prior'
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
$saved = db_transaction_status($db);
if (!$saved->available || !$saved->autocommit || !db_begin_transaction($db)) { return 36; }
$active = db_transaction_status($db);
if (!$active->available || !$active->autocommit || !$active->in_transaction || !db_rollback($db)) { return 37; }
$sql string = "SET @proof = 5";
if (db_query($db, $sql) !== true) { return 16; }
$sql = "SELECT FROM";
if (db_query($db, $sql) !== false) { return 17; }
$sql = "SELECT 1 UNION ALL SELECT 2";
$rows mysqli_result = db_query($db, $sql);
$stmt mysqli_stmt = db_prepare($db, $sql);
if (!db_statement_execute($stmt) || db_stmt_errno_code($stmt) !== 0) { return 19; }
$prepared mysqli_result = db_statement_get_result($stmt);
db_statement_close($stmt);
db_close($db);
if (db_result_num_rows($rows) !== 2 || db_result_num_rows($prepared) !== 2) { return 18; }
echo "detached";
''', dependencies={'runtime-mysqli':{'path':str(detached)}})
        assert run(build(client, detached/generation/archive.name), sock) == b'detached'
        detached_cursor = app('ordinary typed cursor client', '''
$cli = cli_arguments();
$host = "localhost";
$user = "root";
$empty = "";
$socket = $cli[1];
$db mysqli = db_connect($host, $user, $empty, $empty, 0, $socket);
$sql = "SELECT -12, CAST(1.25 AS DOUBLE), CONCAT(_binary 'a', 0x00, 0xff)";
$stmt mysqli_stmt = db_prepare($db, $sql);
if (!db_statement_execute($stmt)) { return 73; }
$codes = "ids";
$layout = db_cursor_layout($codes);
$cursor mysqli_cursor = db_statement_open_typed_cursor($stmt, $layout);
if (db_cursor_advance($cursor) !== 1 || db_cursor_get_int($cursor, 0) !== -12 || db_cursor_get_float($cursor, 1) !== 1.25) { return 74; }
$cell = db_cursor_get_string($cursor, 2);
if (db_cursor_is_null($cursor, 2) || strlen($cell) !== 3 || (int)$cell[1] !== 0 || (int)$cell[2] !== 255) { return 75; }
if (!db_cursor_close($cursor) || db_cursor_advance($cursor) !== 0) { return 76; }
$direct mysqli_cursor = db_open_typed_cursor($db, $sql, $layout);
if (db_cursor_advance($direct) !== 1 || db_cursor_get_float($direct, 1) !== 1.25 || !db_cursor_close($direct)) { return 77; }
echo "detached|typed";
''', dependencies={'runtime-mysqli':{'path':str(detached)}})
        assert run(build(detached_cursor, detached/generation/archive.name), sock) == b'detached|typed'

        detached_batch = app('ordinary typed batch client', '''
$cli = cli_arguments();
$host = "localhost";
$user = "root";
$empty = "";
$socket = $cli[1];
$database = "mysql";
$db mysqli = db_connect($host, $user, $empty, $database, 0, $socket);
$sql = "SELECT ?,?";
$stmt mysqli_stmt = db_prepare($db, $sql);
$batch = db_batch();
$floats vector<float> = [2.5];
$values vector<string> = ["binary\\0value"];
if (!db_batch_add_floats($batch, $floats) || !db_batch_add_blobs($batch, $values)
    || !db_execute_batch_row($stmt, $batch, 0)) { return 81; }
db_batch_clear($batch);
$rows mysqli_result = db_statement_get_result($stmt);
if (db_result_num_rows($rows) !== 1) { return 82; }
$ddl = "CREATE TEMPORARY TABLE scpp_bulk_detached (n BIGINT)";
$command = db_query($db, $ddl);
if (is_success($command) || db_errno_code($db) !== 0) { return 83; }
$insert_sql = "INSERT INTO scpp_bulk_detached VALUES (?)";
$insert mysqli_stmt = db_prepare($db, $insert_sql);
$ids vector<int> = [17,19];
if (!db_batch_add_ints($batch, $ids) || !db_execute_batch($insert, $batch) || db_stmt_affected_rows($insert) !== 2) { return 84; }
echo "detached|batch-row|bulk";
''', dependencies={'runtime-mysqli':{'path':str(detached)}})
        assert run(build(detached_batch, detached/generation/archive.name), sock) == b'detached|batch-row|bulk'

        if args.prior_batch_rows:
            prior = args.prior_batch_rows.resolve()
            old = (prior/'module.json').read_bytes()
            pin = json.loads(old)['publication']
            shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
            old_report = json.loads((package/pin/'interface.json').read_bytes())
            old_archive, = old_report['archives']
            try:
                selection.write_bytes(old)
                check_batch_row(build(batch_row, package/pin/(old_archive + '.a')), sock)
                run(launch, 'check', batch_bulk, code=1, stderr=b'Unknown method mysqli_stmt::execute_batch')
            finally:
                selection.write_bytes(selected)


        if args.prior_id_slices:
            prior = args.prior_id_slices.resolve()
            old = (prior/'module.json').read_bytes()
            pin = json.loads(old)['publication']
            shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
            old_report = json.loads((package/pin/'interface.json').read_bytes())
            old_archive, = old_report['archives']
            try:
                selection.write_bytes(old)
                assert run(build(id_slice, package/pin/(old_archive + '.a')), sock) == slice_trace
                run(launch, 'check', app('prior ID slices lack batch owner', 'db_batch();'),
                    code=1, stderr=b'Unknown function: db_batch')
            finally:
                selection.write_bytes(selected)


        if args.prior_retained_slots:
            prior = args.prior_retained_slots.resolve()
            old = (prior/'module.json').read_bytes()
            pin = json.loads(old)['publication']
            shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
            old_report = json.loads((package/pin/'interface.json').read_bytes())
            old_archive, = old_report['archives']
            try:
                selection.write_bytes(old)
                assert run(build(retained, package/pin/(old_archive + '.a')), sock) == retained_trace
                run(launch, 'check', id_slice, code=1, stderr=b'Unknown method mysqli_stmt::execute_id_slice')
            finally:
                selection.write_bytes(selected)


        if args.prior_direct_cursors:
            prior = args.prior_direct_cursors.resolve()
            old = (prior/'module.json').read_bytes()
            pin = json.loads(old)['publication']
            shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
            old_report = json.loads((package/pin/'interface.json').read_bytes())
            old_archive, = old_report['archives']
            try:
                selection.write_bytes(old)
                check_direct_cursor(build(direct_cursor, package/pin/(old_archive + '.a')), sock)
                run(launch, 'check', retained, code=1, stderr=b'Unknown method')
            finally:
                selection.write_bytes(selected)
finally:
    moved.rename(sources)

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
reject(lambda data: data['records']['mysqli_transaction_state']['fields'].reverse(),
       b'Incompatible Runtime 2 mysqli transaction fields')
reject(lambda data: data['records']['mysqli_transaction_state']['fields'][0].__setitem__(1, 'int64'),
       b'Incompatible Runtime 2 mysqli transaction fields')
reject(lambda data: data['functions']['db_transaction_status'].update(result='result<mysqli_transaction_state>'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_prepare'].update(result='result_or_bool<mysqli_stmt>'),
       b'Invalid exported signature')
reject(lambda data: data['functions']['db_statement_get_result'].update(result='result_or_false<mysqli_stmt>'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_cursor_get_float']['parameters'][0].update(type='opaque<mysqli_layout>'),
       b'Invalid exported signature')
reject(lambda data: data['functions']['db_open_typed_cursor']['parameters'][2].update(type='opaque<mysqli_cursor>'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['services'].remove('mysqli-retained-slot-proof-v1'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_retained_slot_bridge']['parameters'][2].update(name='address'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['services'].remove('mysqli-id-slice-v1'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_id_slice_bridge']['parameters'][1].update(name='address'),
       b'Incompatible Runtime 2 mysqli exports')
reject(lambda data: data['functions']['db_batch_add_ints']['parameters'][1].update(type='vector<float64>'),
       b'Invalid parameter in db_batch_add_ints')
reject(lambda data: data['functions']['db_batch_add_floats']['parameters'][1].update(type='vector<int64>'),
       b'Invalid exported signature')
reject(lambda data: data['functions']['db_batch_clear']['parameters'][0].update(name='other'),
       b'Invalid exported signature')
reject(lambda data: data['functions']['db_execute_batch']['parameters'][1].update(type='opaque<mysqli_cursor>'),
       b'Incompatible Runtime 2 mysqli exports')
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
build(batch_bulk, archive)

for name, text, failure, options in (
    ('private connector', 'db_native_init();', b'Unknown function: db_native_init', {}),
    ('deferred dynamic row', 'db_fetch_row();', b'Unknown function: db_fetch_row', {}),
    ('private typed cell probe', 'inspect_detached_prepared();', b'Unknown function: inspect_detached_prepared', {}),
    ('readonly property', '$db = new mysqli(); $db->errno = 5;', b'read-only', {}),
    ('readonly transaction state', '$db = new mysqli(); $state = $db->transaction_status(); $state->available = true;',
     b'readonly', {}),
    ('unknown PHP member', '$db = new mysqli(); $stmt mysqli_stmt = $db->prepare("SELECT 1"); $stmt->open_cursor();',
     b'Unknown method', {}),
    ('private direct reader', 'db_native_direct_reader(1);', b'Unknown function: db_native_direct_reader', {}),
    ('direct cursor missing layout', '$db = new mysqli(); $db->open_typed_cursor("SELECT 1");', b'Argument count mismatch', {}),
    ('deferred dynamic cursor advance', '$db = new mysqli(); $stmt mysqli_stmt = $db->prepare("SELECT 1"); $cursor mysqli_cursor = $stmt->open_typed_cursor(new mysqli_layout("i")); $row = 0; $cursor->next($row);',
     b'Unknown method', {}),
    ('private cursor check', 'db_cursor_require_nonempty(true);', b'Unknown function: db_cursor_require_nonempty', {}),
    ('readonly cursor property', '$db = new mysqli(); $stmt mysqli_stmt = $db->prepare("SELECT 1"); $cursor mysqli_cursor = $stmt->open_typed_cursor(new mysqli_layout("i")); $cursor->errno = 5;', b'read-only', {}),
    ('deferred packed execute', 'db_execute();', b'Unknown function: db_execute', {}),
    ('private bulk array size', 'db_native_batch_array_size(0,0);', b'Unknown function: db_native_batch_array_size', {}),
    ('private batch column', 'db_native_batch_column_new(105, 2);', b'Unknown function: db_native_batch_column_new', {}),
    ('wrong batch vector kind', '$batch = new mysqli_batch(); $values vector<int> = [1]; $batch->add_floats($values);',
     b'requires vector', {}),
    ('readonly statement property', '$db = new mysqli(); $stmt mysqli_stmt = $db->prepare("SELECT 1"); $stmt->errno = 5;',
     b'read-only', {}),
    ('general API required', 'db_connect();', b'Unknown function: db_connect', {'general_api':False}),
):
    run(launch, 'check', app(name, text, **options), code=1, stderr=failure)

origin = '$db = new mysqli(); $origin = $db->prepare("SELECT ?"); $s mysqli_stmt = $origin; '
escape = b'Bound owner must stay confined without aliases of unproven lifetime'
for name, suffix, diagnostic in (
    ('retained temporary', '$s->bind_param("i",17);', b'Retaining call requires a stable typed slot'),
    ('retained narrow slot', 'if (true) { $n = 7; $s->bind_param("i",$n); }', b'Bound parameter may expire'),
    ('retained early alias', '$alias = $s; $n = 7; $s->bind_param("i",$n);', escape),
    ('retained late alias', '$n = 7; $s->bind_param("i",$n); $alias = $s;', escape),
    ('retained nonfresh receiver', '$alias = $s; $n = 7; $alias->bind_param("i",$n);',
     b'Retaining call requires a fresh local owner'),
    ('retained wrong kind', '$n = true; $s->bind_param("i",$n);', b'Unsupported retained slot type'),
    ('retained empty tail', '$s->bind_param("");', b'requires at least one retained slot'),
):
    run(launch, 'check', app(name, origin + suffix), code=1, stderr=diagnostic)
run(launch, 'check', app('retained return statement', 'function leak(): mysqli_stmt { ' + origin +
                         '$n = 7; $s->bind_param("i",$n); return $s; } leak();'), code=1, stderr=escape)

build(app('PHP retained slots without general API',
          origin + '$n = 7; if ($s->bind_param("i",$n)) { $s->execute(); }', general_api=False), archive)

raw = 'db_retained_slot_bridge();'
run(launch, 'check', app('raw catalog bridge', raw), code=1, stderr=b'Unknown function: db_retained_slot_bridge')
run(launch, 'check', app('raw archive bridge', raw, dependencies={'runtime-mysqli':{'path':str(package)}}),
    code=1, stderr=b'Unknown function: db_retained_slot_bridge')
run(launch, 'check', app('raw native slot stage', 'db_native_retained_stage();'),
    code=1, stderr=b'Unknown function: db_native_retained_stage')

for name, suffix, diagnostic in (
    ('ID slice vector literal', '$s->execute_id_slice([1],0,1,"");', b'requires a named vector<int>'),
    ('ID slice temporary vector', 'function ids(): vector<int> { $v vector<int> = [2]; return $v; } '
     '$s->execute_id_slice(ids(),0,1,"");', b'requires a named vector<int>'),
    ('ID slice string vector', '$v vector<string> = ["2"]; $s->execute_id_slice($v,0,1,"");', b'requires vector'),
    ('ID slice bool tail', '$v vector<int> = [1]; $s->execute_id_slice($v,0,1,"i",false);',
     b'Unsupported scalar argument for execute_id_slice'),
    ('ID slice missing format', '$v vector<int> = [1]; $s->execute_id_slice($v,0,1);', b'Argument count mismatch'),
):
    run(launch, 'check', app(name, origin + suffix), code=1, stderr=diagnostic)
build(app('PHP ID slice without general API',
          origin + '$ids vector<int> = [7]; $s->execute_id_slice($ids,0,1,"");', general_api=False), archive)
raw_slice = 'db_id_slice_bridge();'
run(launch, 'check', app('raw catalog ID slice bridge', raw_slice), code=1, stderr=b'Unknown function: db_id_slice_bridge')
run(launch, 'check', app('raw archive ID slice bridge', raw_slice, dependencies={'runtime-mysqli':{'path':str(package)}}),
    code=1, stderr=b'Unknown function: db_id_slice_bridge')
run(launch, 'check', app('raw ID slice host staging', 'db_native_id_slice_execute();'),
    code=1, stderr=b'Unknown function: db_native_id_slice_execute')


build(app('PHP batch row without general API',
          origin + '$b = new mysqli_batch(); $ids vector<float> = [2.5]; if ($b->add_floats($ids)) '
          '{ $s->execute_batch_row($b,0); $s->execute_batch($b); } $b->clear();', general_api=False), archive)

php_only = app('mysqli PHP without general API', '''
$db = new mysqli();
if ($db->connect_errno !== 2002) { return 19; }
$db->close();
echo "php";
''', general_api=False)
assert run(build(php_only, archive), stderr=connection_defaults.splitlines(keepends=True)[0] +
           b'1 connects 1 closes 0/0 results 0 allocation denials\n',
           extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DEFAULTS':'1'}) == b'php'

if args.prior_lifecycle:
    prior = args.prior_lifecycle.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_report = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_report['archives']
    try:
        selection.write_bytes(old)
        old_exe = build(php_only, package/pin/(old_archive + '.a'))
        assert run(old_exe, stderr=connection_defaults.splitlines(keepends=True)[0] +
                   b'1 connects 1 closes 0/0 results 0 allocation denials\n',
                   extra_env={'LD_PRELOAD':str(hook), 'SCPP_MYSQLI_DEFAULTS':'1'}) == b'php'
        run(launch, 'check', transactions, code=1, stderr=b'Unknown or unsupported parameter type: mysqli_transaction_state')
        absent_role = app('prior lifecycle lacks transaction role', 'db_transaction_status();')
        run(launch, 'check', absent_role, code=1, stderr=b'Unknown function: db_transaction_status')
    finally:
        selection.write_bytes(selected)

if args.prior_transactions:
    prior = args.prior_transactions.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_report = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_report['archives']
    try:
        selection.write_bytes(old)
        build(transactions, package/pin/(old_archive + '.a'))
        absent_role = app('prior transactions lacks prepare role', 'db_prepare();')
        run(launch, 'check', absent_role, code=1, stderr=b'Unknown function: db_prepare')
    finally:
        selection.write_bytes(selected)

if args.prior_statements:
    prior = args.prior_statements.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_report = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_report['archives']
    try:
        selection.write_bytes(old)
        build(statements, package/pin/(old_archive + '.a'))
        absent_role = app('prior statements lacks buffered result role', 'db_statement_get_result();')
        run(launch, 'check', absent_role, code=1, stderr=b'Unknown function: db_statement_get_result')
    finally:
        selection.write_bytes(selected)

if args.prior_prepared_results:
    prior = args.prior_prepared_results.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_report = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_report['archives']
    try:
        selection.write_bytes(old)
        build(prepared_results, package/pin/(old_archive + '.a'))
        absent_role = app('prior prepared results lack cursor layout', 'db_cursor_layout("i");')
        run(launch, 'check', absent_role, code=1, stderr=b'Unknown function: db_cursor_layout')
    finally:
        selection.write_bytes(selected)

if args.prior_prepared_cursors:
    prior = args.prior_prepared_cursors.resolve()
    old = (prior/'module.json').read_bytes()
    pin = json.loads(old)['publication']
    shutil.copytree(prior/pin, package/pin, dirs_exist_ok=True)
    old_report = json.loads((package/pin/'interface.json').read_bytes())
    old_archive, = old_report['archives']
    try:
        selection.write_bytes(old)
        build(typed_cursor, package/pin/(old_archive + '.a'))
        absent_role = app('prior prepared cursor lacks direct role', 'db_open_typed_cursor();')
        run(launch, 'check', absent_role, code=1, stderr=b'Unknown function: db_open_typed_cursor')
    finally:
        selection.write_bytes(selected)

numeric = app('unrelated numeric client', 'echo 42;', dependencies={'runtime':{'modules':['numeric']}})
assert run(build(numeric)) == b'42'
print('mysqli detached results, typed cursors, retained slots, ID slices, batch rows, bulk and prior pins verified')
