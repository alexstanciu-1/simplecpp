"""Use-site overrides select a single concrete trait body through an inherited slot."""
from pathlib import Path
from tempfile import TemporaryDirectory

from app_namespace_native import artifacts, invoke, service
from extends_native import source_edit
from structs_native import build

# Match the mirror's weak_hash_type indexed writer, including both optional arguments.
PARAMETERS = ('ast_index_assignment $write, string $receiver, string $key, string $value, '
              '?Cpp_Adapters $adapters = null, ?string $rhs_steps = null')
STORE = f'public function lower_cpp_store({PARAMETERS}):string'
REPLACE = 'public function lower_cpp_replace(ast_expression $key, string $receiver, string $index, string $value):string'
MODEL = f'''
class ast_expression {{}}
class ast_index_assignment {{}}
class Cpp_Adapters {{}}
interface IndexedWriter {{ {STORE}; {REPLACE}; }}
'''
BODY = f'''
trait collection_keyed_store {{
    {STORE} {{
        if ($adapters === null) {{ return $key; }}
        return $rhs_steps ?? $value;
    }}
    {REPLACE} {{ return $value; }}
}}
'''
USES = '''
trait Left {use collection_keyed_store;}
trait Right {use collection_keyed_store;}
class weak_hash_type implements IndexedWriter {
    use Left { override lower_cpp_store; override lower_cpp_replace; }
    use Right;
}
'''
MAIN = '''
function exercise(IndexedWriter $writer):void {
    $write = new ast_index_assignment();
    echo $writer->lower_cpp_store($write, "r", "key", "value");
    echo $writer->lower_cpp_store($write, "r", "key", "value", new Cpp_Adapters());
    echo $writer->lower_cpp_store($write, "r", "key", "value", new Cpp_Adapters(), "steps");
    echo $writer->lower_cpp_replace(new ast_expression(), "r", "i", "replacement");
}
exercise(new weak_hash_type());
return 8;
'''
with TemporaryDirectory() as temp:
    root = Path(temp)
    app = root / 'app'
    app.mkdir()
    out = root / 'out'
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    for name, text in [('model', MODEL), ('body', BODY), ('uses', USES), ('main', MAIN)]:
        source_edit(app / (name + '.phs'), text)
    proc = service(app, out)
    try:
        reply = invoke(proc)
        assert 'error' not in reply, reply
        expected = artifacts(out)
        build(out, root / 'native', b'keyvaluestepsreplacement')
        competitor = 'trait Right {' + STORE + ' {return "other";}}'
        conflicting = USES.replace('trait Right {use collection_keyed_store;}', competitor)
        for text, error in [
            (conflicting, 'Conflicting trait method lower_cpp_store'),
            (conflicting.replace('    use Right;', '').replace('    use Left', '    use Right; use Left'),
             'Conflicting trait method lower_cpp_store'),
            (USES.replace('override lower_cpp_store;', ''), 'requires override'),
            (USES.replace('override lower_cpp_store;', 'override missing;'), 'No eligible trait method'),
            (USES.replace('override lower_cpp_store;', 'override lower_cpp_store; override lower_cpp_store;'),
             'Duplicate trait override'),
            (USES.replace('    use Right;', '    use Right; ' + STORE + ' { return "local"; }'),
             'Trait override conflicts with local method'),
            (USES.replace(' implements IndexedWriter', ''), 'no inherited virtual target'),
        ]:
            source_edit(app / 'uses.phs', text)
            reply = invoke(proc)
            assert error in reply.get('error', ''), reply
        source_edit(app / 'uses.phs', USES)
        source_edit(app / 'body.phs', BODY.replace('$write, string', '$write, int', 1))
        reply = invoke(proc)
        assert 'Override signature must match' in reply.get('error', ''), reply
        source_edit(app / 'body.phs', BODY)
        reply = invoke(proc)
        assert 'error' not in reply, reply
        fresh = root / 'fresh'
        clean = service(app, fresh)
        try:
            reply = invoke(clean)
            assert 'error' not in reply, reply
        finally:
            clean.stdin.close()
            clean.wait()
        assert artifacts(out) == expected == artifacts(fresh)
    finally:
        proc.stdin.close()
        proc.wait()
