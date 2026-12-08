"""Qualify optional collection storage in the PHP-flavor declaration mirror."""
import json
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from app_namespace_native import artifacts, invoke, service
from application_vectors_native import measure
from extends_native import source_edit


# Each declaration has its own run so a failed field cannot mask a local or a parameter.
def declaration(payload, position):
    declarations = 'class ast_node {} class ast_field_assignment extends ast_node {} class ast_function_declaration extends ast_node {}'
    if position == 'instance field':
        return declarations + f'class Holder {{ public ?{payload} $saved = null; }} return 8;'
    if position == 'parameter':
        return declarations + f'function check(?{payload} $saved = null):bool {{ return $saved === null; }} return 8;'
    return declarations + f'$saved ?{payload} = null; return 8;'


def program(hash_type, first_value, second_value):
    field_checks = """
if (vectorCount($holder->names) !== -1) { return 10; }
$source vector<string> = [];
$holder->names = $source;
$source[] = "first";
if (vectorCount($holder->names) !== 0) { return 11; }
$holder->names = $source;
$source[] = "second";
if (vectorCount($holder->names) !== 1) { return 12; }
$holder->names = null;
if (vectorCount($holder->names) !== -1) { return 13; }
"""
    source = """
class Holder { public ?HASH_TYPE $saved = null; VECTOR_FIELD }
function hashCount(?HASH_TYPE $saved = null):int {
    if ($saved === null) { return -1; }
    $values HASH_TYPE = $saved;
    return count($values);
}
function vectorCount(?vector<string> $saved = null):int {
    if ($saved === null) { return -1; }
    $values vector<string> = $saved;
    return count($values);
}
$holder = new Holder();
$local ?HASH_TYPE = null;
$items HASH_TYPE = [];
if (hashCount() !== -1 || hashCount($holder->saved) !== -1 || hashCount($local) !== -1) { return 1; }
$holder->saved = $items;
$local = $items;
$items["x"] = FIRST_VALUE;
if (hashCount($holder->saved) !== 0 || hashCount($local) !== 0) { return 2; }
$holder->saved = $items;
$local = $items;
$items["x"] = SECOND_VALUE;
$items["y"] = SECOND_VALUE;
if (hashCount($holder->saved) !== 1 || hashCount($local) !== 1) { return 9; }
$fieldSnapshot HASH_TYPE = $holder->saved;
$localSnapshot HASH_TYPE = $local;
if ($fieldSnapshot["x"] !== FIRST_VALUE || $localSnapshot["x"] !== FIRST_VALUE) { return 14; }
$local = null;
if (hashCount($local) !== -1) { return 15; }
$holder->saved = null;
if (hashCount($holder->saved) !== -1 || hashCount($items) !== 2) { return 3; }
$words vector<string> = [];
$optional ?vector<string> = null;
if (vectorCount() !== -1 || vectorCount($optional) !== -1) { return 4; }
$optional = $words;
$words[] = "value";
if (vectorCount($optional) !== 0 || vectorCount($words) !== 1) { return 5; }
$optional = $words;
$words[] = "next";
if (vectorCount($optional) !== 1) { return 6; }
$optional = null;
if (vectorCount($optional) !== -1) { return 7; }
VECTOR_FIELD_CHECKS
return 8;
"""
    return (source.replace('HASH_TYPE', hash_type).replace('FIRST_VALUE', first_value).replace('SECOND_VALUE', second_value)
            .replace('VECTOR_FIELD_CHECKS', field_checks)
            .replace('VECTOR_FIELD', 'public ?vector<string> $names = null;'))


def check_owner_collections(work):
    app = work / 'nodes'
    app.mkdir()
    source_edit(app / 'module.json', json.dumps({'entry': 'main.phs'}))
    source_edit(app / 'nodes.phs', 'abstract class ast_node { public int $value = 7; } '
                'class ast_field_assignment extends ast_node {} class ast_function_declaration extends ast_node {}')
    producer = app / 'producer.phs'
    producers = []
    calls = []
    layouts = [
        ('ast_node', 'vector<ast_node>', 'ast_field_assignment', '0'),
        ('ast_field_assignment', 'vector<ast_field_assignment>', 'ast_field_assignment', '0'),
        ('ast_function_declaration', 'hash<ast_function_declaration,string>', 'ast_function_declaration', '"func:helper"'),
    ]
    for name, payload, concrete, key in layouts:
        insert = '[]' if payload.startswith('vector<') else f'[{key}]'
        producers.append(f"""
function snapshot_{name}(bool $known, {payload} &$source):?{payload} {{
    if (!$known) {{ return null; }}
    return $source;
}}
""")
        calls.append(f"""
function verify_{name}():bool {{
    $items {payload} = [];
    if (snapshot_{name}(false, $items) !== null) {{ return false; }}
    $empty = snapshot_{name}(true, $items);
    if ($empty === null) {{ return false; }}
    $node = new {concrete}();
    $items{insert} = $node;
    $saved = snapshot_{name}(true, $items);
    $items[{key}] = new {concrete}();
    $node->value = 23;
    $snapshot {payload} = $saved;
    $old = $snapshot[{key}];
    $replacement = $items[{key}];
    $emptyItems {payload} = $empty;
    return count($emptyItems) === 0 && $old->value === 23 && $replacement->value === 7;
}}
""")
    source_edit(app / 'local.phs', 'class LocalNode {} function checkLocal():bool { '
                '$local ?vector<LocalNode> = null; return $local === null; }')
    text = ''.join(producers)
    source_edit(producer, text)
    source_edit(app / 'main.phs', ''.join(calls) +
                'if (checkLocal() && verify_ast_node() && verify_ast_field_assignment() && verify_ast_function_declaration()) { return 8; } return 1;')
    out = work / 'node-out'
    resident = service(app, out)
    try:
        built = invoke(resident)
        assert 'error' not in built, built
        expected = artifacts(out)
        measure(out, work / 'node-native', b'')
        for _, payload, _, _ in layouts:
            signature = f'):?{payload}'
            edited = text.replace(signature + ' {\n    if (!$known) { return null; }\n    return $source;',
                                  '):?vector<string> { return null;')
            assert edited != text
            source_edit(producer, edited)
            failed = invoke(resident)
            assert 'error' in failed and artifacts(out) == expected, failed
            source_edit(producer, text)
            restored = invoke(resident)
            assert 'error' not in restored and artifacts(out) == expected, restored
        fresh_out = work / 'node-fresh'
        fresh = service(app, fresh_out)
        try:
            built = invoke(fresh)
            assert 'error' not in built and artifacts(fresh_out) == expected, built
        finally:
            fresh.stdin.close()
            fresh.wait()
        measure(out, work / 'node-recovered', b'')
    finally:
        resident.stdin.close()
        resident.wait()


def check(work):
    app = work / 'app'
    app.mkdir()
    source_edit(app / 'module.json', json.dumps({'entry': 'main.phs', 'dependencies': {'runtime': {'modules': ['numeric']}}}))
    main = app / 'main.phs'
    native = program('hash<string,string>', '"value"', '"next"')
    source_edit(main, native)
    out = work / 'out'
    process = service(app, out)
    try:
        initial = invoke(process)
        assert 'error' not in initial, initial
        before = artifacts(out)
        measure(out, work / 'native', b'')
        source_edit(main, program('hash<int,string>', '7', '9'))
        promoted = invoke(process)
        assert 'error' not in promoted, promoted
        measure(out, work / 'integer-native', b'')
        for name, first, second in [('bool', 'false', 'true'), ('uint16', '(uint16)65535', '(uint16)0')]:
            payload = f'hash<{name},string>'
            text = program(payload, first, second)
            source_edit(main, text)
            built = invoke(process)
            assert 'error' not in built, built
            expected = artifacts(out)
            measure(out, work / f'{name}-native', b'')
            source_edit(main, text.replace(f'public ?{payload} $saved', 'public ?hash<int,int> $saved'))
            failed = invoke(process)
            assert 'Unavailable runtime specialization: nullable<hash<int,int>>' in failed.get('error', ''), failed
            assert artifacts(out) == expected
            source_edit(main, text)
            restored = invoke(process)
            assert 'error' not in restored and artifacts(out) == expected, restored
            measure(out, work / f'{name}-recovered', b'')
        for payload in ('hash<bool,string>', 'hash<uint16,string>', 'hash<int,string>',
                        'vector<ast_node>', 'vector<ast_field_assignment>', 'hash<ast_function_declaration,string>',
                        'vector<string>', 'hash<string,string>'):
            for position in ('local', 'instance field', 'parameter'):
                source_edit(main, declaration(payload, position))
                result = invoke(process)
                assert 'error' not in result, (payload, position, result)
        source_edit(main, native)
        restored = invoke(process)
        assert 'error' not in restored and artifacts(out) == before, restored
    finally:
        process.stdin.close()
        process.wait()


if __name__ == '__main__':
    with TemporaryDirectory() as work:
        check_owner_collections(Path(work))
        check(Path(work))
