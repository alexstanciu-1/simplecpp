"""Compare two JSON-enabled compiler publications: python3 json_metadata.py BASE CANDIDATE."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

keys = r'''
require $argv[1] . '/compiler/boot.php';
$encoders = \scpp\compiler\runtime_functions::resolve('php:func:json_encode');
$decoder = \scpp\compiler\runtime_functions::resolve('php:func:json_decode_as');
foreach ($encoders->by_arity[1] as $key => $function) {
    $payload = $function->parameters[0];
    if ($key !== $payload::class || $payload !== $key::instance()) throw new LogicException($key);
    $bindings[$key] = $function->header;
}
echo json_encode([$bindings, $decoder->sequences], JSON_THROW_ON_ERROR);
'''
source = '''
data struct Child { public int $id; }
data struct Packet { public vector<int> $numbers; public vector<string> $words; public vector<Child> $children; }
$p Packet=json_decode_as('{"numbers":[2],"words":["ab"],"children":[{"id":7}]}', Packet::class);
$record string=json_encode($p);
$a string=json_encode(true);
$b string=json_encode(42);
$c string=json_encode(1.25);
$d string=json_encode("abc");
return $p->children[0]->id;
'''
invalid = '''
data struct Unsupported { public hash<int,string> $items; }
function encodeUnsupported(Unsupported $record):string { return json_encode($record); }
return 0;
'''


def check(root, app, out):
    published = json.loads(subprocess.check_output(['php', '-r', keys, root]))
    bindings, readers = published
    assert readers == {r'scpp\compiler\type_vector_int64': 'read_integers',
                       r'scpp\compiler\type_vector_string': 'read_strings'}, readers
    leaves = ('bool_t', 'dynamic', 'float64', 'int64', 'mixed', 'nullable_bool_t',
              'nullable_float64', 'nullable_int64', 'nullable_string', 'string')
    expected = [(f'scpp\\compiler\\type_{"bool" if leaf == "bool_t" else leaf}', f'scpp/json/encode_{leaf}.hpp')
                for leaf in leaves]
    assert list(bindings.items()) == expected, bindings
    main = app / 'main.phs'
    main.write_text(source)
    cmd = ['php', root / 'compiler/main.php', 'project', app, root / 'build/clang/native-layout/facts.json',
           out, '--force', '--diagnostics=json']
    subprocess.run(cmd, stdout=subprocess.DEVNULL, check=True)
    files = {p.relative_to(out): p.read_bytes() for p in out.rglob('*') if p.suffix in ('.hpp', '.cpp')}
    code = b'\n'.join(files.values())
    for op in ('read_integers', 'read_strings'):
        assert f'd.{op}('.encode() in code, op
    assert b'while (d.next_element())' in code and b'.append(scpp_records::Child::decode(d))' in code
    for scalar in ('bool_t', 'int64', 'float64', 'string'):
        assert f'#include <scpp/json/encode_{scalar}.hpp>'.encode() in code, scalar
    for argument in ('true', '42L', '0x1.4000000000000p0', 'scpp::string{"abc", 3}'):
        assert f'::scpp::json::encode({argument})'.encode() in code, argument
    main.write_text(invalid)
    failed = subprocess.run(cmd, capture_output=True)
    assert failed.returncode != 0
    diagnostics = json.loads(failed.stderr)['diagnostics']
    assert [d['message'] for d in diagnostics] == ['No JSON encoder for Unsupported::$items (hash<int64,string>)']
    return files, diagnostics


if __name__ == '__main__':
    base, candidate = [Path(arg).resolve() for arg in sys.argv[1:]]
    with TemporaryDirectory() as temp:
        work = Path(temp)
        app = work / 'app'
        app.mkdir()
        (app / 'module.json').write_text(json.dumps({'entry': 'main.phs', 'dependencies': {'runtime': {'modules': ['json']}}}))
        before = check(base, app, work / 'before')
        after = check(candidate, app, work / 'after')
        assert before == after
        print(f'{len(after[0])} identical C++ files; published keys, scalar headers, decoder paths and diagnostic passed')
