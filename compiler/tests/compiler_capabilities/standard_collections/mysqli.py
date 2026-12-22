"""MySQLi SDK checks without a server, using fields.py's installed provider layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/mysqli.py WORK --sanitize

Build with SCPP_ENABLE_MYSQLI=ON or use --disabled for an SDK without MySQLi.
"""
from hashlib import sha256
import json
from pathlib import Path
import sys
import tempfile

from fields import clients
from modules import generated
from run import execute, run

MODULES = ('mysqli',)
DEP = 'mysqli-deps/libmariadb.so'
BATCH = r'''
$batch = db_batch();
$alias = $batch;
$ids vector<int> = [17,41];
if (!db_batch_add_ints($batch,$ids)) { return 1; }
if (!db_batch_add_floats($batch,[1.25,2.50])) { return 2; }
if (!db_batch_add_strings($alias,["one","two"]) || !db_batch_add_blobs($batch,["A\0B",""])) { return 3; }
if (db_batch_add_strings($batch,["wrong size"]) || db_batch_set_null($alias,4,0)) { return 4; }
if (!db_batch_set_null($alias,2,1) || db_batch_set_null($batch,1,2)) { return 5; }
db_batch_clear($alias);
if (db_batch_set_null($batch,0,0) || !db_batch_add_ints($batch,[9])) { return 6; }
echo "batch";
$columns = new mysqli_batch();
if (!$columns->add_ints([1,2]) || !$columns->add_strings(["x","y"])) { return 1; }
if (!$columns->add_floats([2.5, 0.25]) || !$columns->add_blobs(["A\0B",""])) { return 2; }
if (!$columns->set_null(3,0)) { return 3; }
$columns->clear();
if ($columns->add_strings([])) { return 4; }
echo "methods";
$stmts hash<mysqli_stmt,string>=[]; echo count($stmts);
'''
# Embedded NUL is rejected before mysql_init. The successful-statement paths
# exercise compilation and linking of retained slots and typed variadic tails.
STATEMENT = r'''
$db = new mysqli("invalid\0host");
// Indirect calls publish a callable signature, without a direct callee declaration.
$read function<mysqli()> = fn() => $db;
$copy = $read();
if ($copy->connect_error !== "invalid connection arguments") { return 7; }
if ($db->connect_errno === 0) {
    $stmt mysqli_stmt = $db->prepare("SELECT ?, ?");
    $ids vector<int> = [2,3];
    if (!$stmt->execute_id_slice($ids,0,2,"")) { return 1; }
    if (!$stmt->execute_id_slice($ids,1,1,"isds",7,"A\0B",1.25,null)) { return 2; }
}
echo $db->connect_error;
take($rows,$got_rows) = $db->query("SELECT 1");
take($rejected,$prepared) = $db->prepare("SELECT 1");
take($cursor,$opened) = $db->open_typed_cursor("SELECT 1", new mysqli_layout("i"));
if ($got_rows || $prepared || $opened) { return 4; }
$status = $db->transaction_status();
if ($status->available) { return 3; }
if (db_connect_errno($db) === 0) {
    $statement mysqli_stmt = db_prepare($db,"SELECT ?,?,?,?");
    $a int=1; $b float=2.0; $c string="x"; $box mixed=10;
    if (!$statement->bind_param("idsi",$a,$b,$c,$box)) { return 1; }
    if (!$statement->execute()) { return 2; }
}
echo db_connect_error($db);
'''
# C++ and JS flavors admit strict comparisons with the declared literal
# alternatives of an opaque handle result. PHP requires explicit observation.
SENTINELS = r'''
$db = new mysqli("invalid\0host");
echo failed_db_js($db), failed_db_cpp($db);
'''
HELPERS = (
    ('checks.cpp', '''
bool failed_db_cpp(mysqli db) {
    return !(db_prepare(db, "SELECT 1") !== false) && !(false !== db_prepare(db, "SELECT 1"))
        && true !== db_query(db, "SELECT 1") && db_query(db, "SELECT 1") === false;
}
'''),
    ('checks.js', '''
function failed_db_js(db: mysqli): bool {
    return false === db_prepare(db, "SELECT 1") && db_prepare(db, "SELECT 1") === false
        && false === db_query(db, "SELECT 1") && db_query(db, "SELECT 1") !== true;
}
'''),
)
REJECTIONS = (
    (r'$db = new mysqli("invalid\0host"); echo db_prepare($db,"SELECT 1") === false;', 'Unsupported binary operands or operator'),
    (r'$db = new mysqli("invalid\0host"); echo db_query($db,"SELECT 1") === true;', 'Unsupported binary operands or operator'),
    (r'$db = new mysqli("invalid\0host"); take($s,$ok) = $db->prepare("SELECT 1"); $v vector<int> = [2,3]; echo $s->execute_id_slice($v,0,2,"i",2);', 'Check take success before using fresh output'),
    (r'$s mysqli_stmt; $v vector<int>=[1]; echo $s->execute_id_slice($v,0,1,"");', 'Local type requires an initializer'),
    (r'function bind_now(mysqli_stmt $s):bool { return $s->bind_param("i",17); } echo 1;', 'Retaining call requires a fresh local owner'),
    (r'function issue(mysqli_stmt $s):bool { $ids vector<int> = [2]; return $s->execute_id_slice($ids,0,1,"i",false); } echo 1;', 'Unsupported scalar argument for execute_id_slice'),
    (r'$batch = db_batch(); $v vector<string> = ["1"]; db_batch_add_ints($batch,$v);', 'db_batch_add_ints requires vector<int64>'),
    (r'$db = new mysqli("invalid\0host"); $db->connect_error = "";', 'Runtime properties are read-only'),
)


def check(client, sanitized):
    sdk = client.pkg
    api = json.loads((sdk / 'interface.json').read_text())
    manifest = sdk / 'mysqli.module.json'
    dep = sdk / DEP
    if '--disabled' in sys.argv:
        assert 'mysqli' not in api['modules'] and not manifest.exists() and not dep.exists()
        client.build('disabled', BATCH, modules=MODULES, error='Unknown submodule: runtime::mysqli')
        print(client.name, 'MySQLi absent', flush=True)
        return
    archive = sdk / 'modules/mysqli/provider.a'
    assert json.loads(manifest.read_text())['artifacts'] == ['modules/mysqli/provider.a', DEP]
    assert not dep.is_symlink() and sha256(dep.read_bytes()).hexdigest() == api['files'][DEP]
    assert len(api['modules']['mysqli']) == 106
    imports = run('nm', '-uC', archive).stdout
    assert 'scpp::vector_' not in imports and 'scpp::hash_' not in imports
    client.build('db', 'db_batch();', error='requires module runtime-mysqli')
    for source, error in REJECTIONS:
        client.build('rejected', source, modules=MODULES, error=error)
    out, _, paths = client.build('sentinels', SENTINELS, modules=MODULES, helpers=HELPERS)
    execute(out / 'bin/program', 'truetrue')
    if sanitized:
        client.sanitize(out, paths, sanitized, 'truetrue')
    for i, (source, expected) in enumerate(((BATCH, 'batchmethods0'), (STATEMENT, 'invalid connection arguments' * 2))):
        out, _, paths = client.build('db', source, modules=MODULES)
        assert archive in paths and dep in paths
        execute(out / 'bin/program', expected)
        if sanitized:
            client.sanitize(out, paths, sanitized, expected)
            (out / 'instrument').rename(out / f'instrument-{i}')
        _, report, _ = client.build('db', source, modules=MODULES)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
    fresh, _, _ = client.build('fresh', STATEMENT, modules=MODULES)
    assert generated(fresh) and generated(fresh) == generated(out)
    original = dep.read_bytes()
    try:
        dep.unlink()
        client.build('db', STATEMENT, modules=MODULES, error='Incompatible string SDK artifact')
        dep.write_bytes(original + b' ')
        client.build('db', STATEMENT, modules=MODULES, error='Incompatible string SDK artifact')
    finally:
        dep.write_bytes(original)
    _, _, links = client.build('db', 'echo "ordinary";')
    assert archive not in links and dep not in links
    execute(out / 'bin/program', 'ordinary')
    print(client.name, 'MySQLi columns, statement binding, pins and edits passed', flush=True)


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='mysqli-', dir=work))
    for client, sanitized in clients(work, trial):
        check(client, sanitized)


if __name__ == '__main__':
    main()
