"""Qualify optional collection storage in the PHP-flavor declaration mirror."""
import json
from pathlib import Path
import shutil
import subprocess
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


def program(hash_type, first_value, second_value, *, vector_field=False):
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
$items["y"] = SECOND_VALUE;
if (hashCount($holder->saved) !== 1) { return 9; }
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
            .replace('VECTOR_FIELD_CHECKS', field_checks if vector_field else '')
            .replace('VECTOR_FIELD', 'public ?vector<string> $names = null;' if vector_field else ''))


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
        for payload in ('hash<bool,string>', 'hash<uint16,string>', 'hash<int,string>',
                        'vector<ast_node>', 'vector<ast_field_assignment>', 'hash<ast_function_declaration,string>',
                        'vector<string>', 'hash<string,string>'):
            for position in ('local', 'instance field', 'parameter'):
                source_edit(main, declaration(payload, position))
                result = invoke(process)
                if payload == 'hash<string,string>' or (payload == 'vector<string>' and position != 'instance field'):
                    assert 'error' not in result, (payload, position, result)
                    continue
                message = ('Unsupported instance field type: nullable<vector<string>>' if payload == 'vector<string>'
                           else f'Unavailable runtime specialization: nullable<{payload}>')
                assert message in result.get('error', ''), (payload, position, result)
        source_edit(main, native)
        restored = invoke(process)
        assert 'error' not in restored and artifacts(out) == before, restored
    finally:
        process.stdin.close()
        process.wait()


def publication_candidate(work):
    # Qualify two existing publication options without replacing the checkout's generated bindings.
    compiler = work / 'compiler'
    shutil.copytree(repo / 'compiler', compiler, ignore=shutil.ignore_patterns('generated'))
    (work / 'runtime').symlink_to(repo / 'runtime', target_is_directory=True)
    (work / 'tools').symlink_to(repo / 'tools', target_is_directory=True)
    (work / 'build').symlink_to(repo / 'build', target_is_directory=True)
    publication = json.loads((repo / 'build/clang/runtime-publication.json').read_text())
    carrier, = [c for c in publication['carriers']['specializations']
                if c['family'] == 'nullable' and c['payload'] == 'vector_string']
    carrier['instance_field'] = True
    integer_hash, = [h for h in publication['hashes']['specializations']
                     if h['value'] == 'int64' and h['key'] == 'string']
    integer_hash['nullable'] = True
    candidate = work / 'candidate.json'
    candidate.write_text(json.dumps(publication))
    layout = repo / 'build/clang/native-layout'
    runtime = work / 'candidate-runtime'
    for mode, output in [('emit-compiler', compiler / 'generated'), ('emit-runtime', runtime)]:
        subprocess.run(['php', repo / 'tools/api_generator/generate.php', mode,
                        repo / 'runtime/metadata/runtime.json', candidate, layout / 'facts.json',
                        layout / 'context.json', output], check=True, stdout=subprocess.DEVNULL)
    app = work / 'candidate-app'
    app.mkdir()
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    source_edit(app / 'main.phs', program('hash<int,string>', '7', '9', vector_field=True))
    out = work / 'candidate-out'
    subprocess.run(['php', compiler / 'main.php', 'project', app, layout / 'facts.json', out, '--force'],
                   check=True, stdout=subprocess.DEVNULL)
    # Link the candidate hash implementation ahead of the published runtime archive.
    units = [out / u for u in json.loads((out / 'manifest.json').read_text())['translation_units']]
    binary = work / 'candidate-native'
    subprocess.run(['clang++', '-std=c++23', '-stdlib=libc++', '-O0', '-I', runtime / 'public',
                    '-I', runtime / 'private', '-I', repo / 'runtime/src/hash', '-I', repo / 'runtime/src/numeric',
                    '-I', repo / 'runtime/src/sequence', *units, runtime / 'src/hash.cpp',
                    repo / 'build/clang/libscpp_runtime.a', '-o', binary], check=True)
    run = subprocess.run([binary], capture_output=True)
    assert (run.returncode, run.stdout, run.stderr) == (8, b'', b''), run


if __name__ == '__main__':
    with TemporaryDirectory() as work:
        check(Path(work))
        publication_candidate(Path(work))
