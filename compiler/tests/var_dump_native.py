"""PHP diagnostic output through the published structural Encoder, with JSON optional."""
from pathlib import Path
import json
import subprocess
from tempfile import TemporaryDirectory

from app_namespace_native import service, invoke, artifacts, write_build


with TemporaryDirectory() as directory:
    work = Path(directory)
    app, out = work / 'app', work / 'out'
    app.mkdir()
    (app / 'module.json').write_text('{"dependencies":{"runtime":{"modules":["numeric"]}}}')
    model = app / 'model.phs'
    source = ('struct Plain { public int $x; }data struct Point { public int $x; }data struct Snapshot { public int $count; }'
              'data struct Boxes { public mixed $m; public dynamic $d; }'
              'data class Node { public int $id; public ?Node $next=null; }'
              'data struct Pair { public Node $a; public Node $b; public vector<int> $xs; }')
    model.write_text(source)
    (app / 'unsigned.phs').write_text('function show_unsigned(uint64 $v): void { var_dump($v); }')
    entry = app / 'main.phs'
    entry.write_text(r'''
function showSnapshot(Snapshot $v): void { var_dump($v); }

function forward_unsigned(uint64 $v): void { show_unsigned($v); }
function once(): int { echo "!"; return 7; }
function zero_result(int &$calls): result<int> { $calls++; return 0; }
function failed_result(Exception $error, int &$calls): result<int> { $calls++; return $error; }
class DumpFailure extends Exception {}

var_dump([]); var_dump(once()); var_dump(null); var_dump(false); var_dump("a\0b"); var_dump(1.25);
$x ?int=null; var_dump($x); $x=0; var_dump($x);
$m mixed=["hello"=>false]; var_dump($m);
$d dynamic={a:2}; var_dump($d);
$v vector<int>=[3]; var_dump($v);
$pt Point={x:5}; $points vector<Point>=[$pt]; var_dump($points);
$table hash<Point,string>=[]; $table["z"]=$pt; $pt->x=9; $table["01"]=$pt; var_dump($table);
$numbers hash<int,int>=[]; $numbers[19]=7; var_dump($numbers);
$boxes Boxes={m:$m,d:$d}; var_dump($boxes);
$wrapped ?vector<string>=null; var_dump($wrapped); $words vector<string>=["ok"]; $wrapped=$words; var_dump($wrapped);
$n Node={id:4}; $n->next=$n;
$p Pair={a:$n,b:$n,xs:[8]}; var_dump($p);
$n->next=null;

$calls = 0;
var_dump(zero_result($calls));
if ($calls !== 1) { return 20; }
$zero = zero_result($calls);
var_dump($zero);
take($value, $error, $ok) = $zero;
if (!$ok) { return 21; }
if ($error || $value !== 0 || $calls !== 2) { return 21; }
$reason = new DumpFailure();
$failure_calls = 0;
$failed = failed_result($reason, $failure_calls);
var_dump($failed);
if (is_success($failed)) { return 22; }
try { throw $failed->error(); }
catch (DumpFailure $stored) {
    if ($stored !== $reason) { return 23; }
} catch (Exception $wrong_type) { return 24; }
$plain = new Exception("bad data");
var_dump(failed_result($plain, $failure_calls));
if ($failure_calls !== 2) { return 25; }
return 0;
''')
    proc = service(app, out)
    try:
        def native():
            manifest = json.loads((out / 'manifest.json').read_text())
            assert all('scpp_json' not in item for item in manifest['link_inputs'])
            units = [out / unit for unit in manifest['translation_units']]
            observer = work / 'observer.cpp'
            entry = out / 'entry.cpp'
            observer.write_text('#include <cstdint>\n#include <limits>\n'
                                'namespace scpp_scalar { void fn_show_unsigned(std::uint64_t); int entry(); }\n'
                                'int main() { scpp_scalar::fn_show_unsigned(std::numeric_limits<std::uint64_t>::max()); '
                                'return scpp_scalar::entry(); }')
            units = [observer if unit == entry else unit for unit in units]
            subprocess.run(write_build(work, units, optimization='O0'), cwd=work, check=True)
            return subprocess.check_output([work/'program'])
        result = invoke(proc)
        assert 'error' not in result, result
        node = b'  object(Node)(2) {\n    ["id"]=>\n    int(4)\n    ["next"]=>\n    *RECURSION*\n  }\n'
        expected = (b'int(18446744073709551615)\narray(0) {\n}\n!int(7)\nNULL\nbool(false)\nstring(3) "a\0b"\nfloat(1.25)\nNULL\nint(0)\n'
                    b'array(1) {\n  ["hello"]=>\n  bool(false)\n}\n'
                    b'object(dynamic)(1) {\n  ["a"]=>\n  int(2)\n}\narray(1) {\n  [0]=>\n  int(3)\n}\n'
                    b'array(1) {\n  [0]=>\n  object(Point)(1) {\n    ["x"]=>\n    int(5)\n  }\n}\n'
                    b'array(2) {\n  ["z"]=>\n  object(Point)(1) {\n    ["x"]=>\n    int(5)\n  }\n'
                    b'  ["01"]=>\n  object(Point)(1) {\n    ["x"]=>\n    int(9)\n  }\n}\n'
                    b'array(1) {\n  [19]=>\n  int(7)\n}\n'
                    b'object(Boxes)(2) {\n  ["m"]=>\n  array(1) {\n    ["hello"]=>\n    bool(false)\n  }\n'
                    b'  ["d"]=>\n  object(dynamic)(1) {\n    ["a"]=>\n    int(2)\n  }\n}\n'
                    b'NULL\narray(1) {\n  [0]=>\n  string(2) "ok"\n}\n'
                    b'object(Pair)(3) {\n  ["a"]=>\n' + node + b'  ["b"]=>\n' + node +
                    b'  ["xs"]=>\n  array(1) {\n    [0]=>\n    int(8)\n  }\n}\n')
        zero = b'object(result)(1) {\n  ["success"]=>\n  int(0)\n}\n'

        def dumped_failure(type_name, message, construction):
            line_number = next(i for i, line in enumerate(entry.read_text().splitlines(), 1)
                               if line.startswith(construction))
            return (b'object(result)(1) {\n  ["failure"]=>\n  object(%s)(3) {\n'
                    b'    ["message"]=>\n    string(%d) "%s"\n'
                    b'    ["file"]=>\n    string(12) "app/main.phs"\n'
                    b'    ["line"]=>\n    int(%d)\n  }\n}\n' % (type_name, len(message), message, line_number))

        expected += zero + zero + dumped_failure(b'DumpFailure', b'Exception', '$reason = new DumpFailure')
        expected += dumped_failure(b'Exception', b'bad data', '$plain = new Exception')
        actual = native()
        assert actual == expected, actual
        baseline = artifacts(out)
        model.write_text(source.replace('int $count;', 'Plain $count;'))
        error = invoke(proc).get('error', '')
        assert 'No var_dump encoder for Snapshot::$count' in error, error
        model.write_text(source)
        assert 'error' not in invoke(proc)
        assert artifacts(out) == baseline
        fresh = work / 'fresh'
        clean = service(app, fresh)
        try:
            assert 'error' not in invoke(clean) and artifacts(fresh) == baseline
        finally:
            clean.stdin.close()
            clean.wait()
    finally:
        proc.stdin.close()
        proc.wait()
