"""Cross-file boxed snapshots, key presence and partial-list cleanup."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

api = """
function number():int {echo "N";return 7;}
class Cut extends Exception {}
function failure():int {echo "F";throw new Cut();}
"""
main = ''
for family in ('mixed', 'dynamic'):
    api += """
function typed_TYPE(TYPE $value):string {return $value;}
function keyed_TYPE():TYPE {return ["head" => "heap-owned temporary string", 0 => number()];}
function nested_TYPE():void {
    $child TYPE=["qty" => 1]; $root TYPE=["child" => $child];
    $root["child"]["qty"]=5;
    try {$root["child"]["qty"]+=failure();} catch (Cut $e) {echo (int)$root["child"]["qty"];}
    $root["child"]["qty"]+=2; --$root["child"]["qty"];
    echo (int)$root["child"]["qty"],(int)$child["qty"];
}
function make_TYPE():TYPE {return [null, number(), "A\\0B"];}
function replace_TYPE(TYPE &$box):int {echo "K";$empty TYPE=[];$box=$empty;return 0;}
function writes_TYPE(TYPE &$input):int {echo "W";$empty TYPE=[];$input=$empty;return 3;}
function test_TYPE(TYPE $input):void {
    $n int=$input[1];$text string="";$text=$input[2];
    echo $n,(int)$input["1"],typed_TYPE($input[2]),$text;
    echo (int)is_array($input), (int)($input["0"] !== undefined), (int)($input[8] === undefined);
    echo (int)($input[replace_TYPE($input)] !== undefined), (int)($input[0] === undefined);
    $input["17"]=writes_TYPE($input); echo count($input), (int)($input[17] !== undefined);
}
function fails_TYPE():TYPE {return ["head" => "heap-owned temporary string", 0 => failure()];}
""".replace('TYPE', family)
    main += f'nested_{family}();test_{family}(make_{family}());echo (int)keyed_{family}()[0];try {{fails_{family}();}} catch(Cut $e){{echo "C";}}'
main += """
$d dynamic=[];$d["label"]="Z\\0K"; echo (string)$d->label;
return 8;
"""
trace = b'N77A\x00BA\x00B111K11W11N7FC'
base = b'F561' + trace + b'F566' + trace + b'Z\x00K'
edited = base.replace(b'N', b'X')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': main}, [
        (None, None, base), ('ops', api.replace('"N"', '"X"'), edited),
        ('ops', api, base), (None, None, base),
    ], **({'restart_before': (2,), 'executable_prefix': memcheck_prefix(work),
           'rebuilt': {1: ['ops'], 2: ['ops'], 3: []}} if llvm else {}))

    if llvm:
        # A failed normalization prevents the chosen key-first evaluation from reaching number().
        bad = Path(work) / 'bad'
        bad.mkdir()
        revisions(bad, 'php', {'ops': api, 'main': '$v mixed=[];echo "K";$v["2147483648"]=number();return 8;'},
                  [(None, None, (1, b'K', b'packed_integer_key_limit\n'))])

    guard(Path(work), 'php', 'extraction_failure',
          'function pick():mixed {echo "P";return [7];} $n int=pick();echo "bad";return 8;',
          'boxed_scalar_kind', expected_stdout=b'P')

    # A Python subscript keeps its receiver across a key call that replaces the source local.
    support = 'function integer_value(mixed $v):int {return (int)$v;} function first():mixed {return [7];} function key(mixed &$v):int {$v=[9];echo "K";return 0;}'
    py = 'v: mixed = first()\nif integer_value(v[key(v)]) == 7 and integer_value(v[0]) == 9:\n    return 8\nreturn 1'
    revisions(Path(work), 'py', {'main': py}, [(None, None, b'K')], support_sources={'ops.phs': support})

    guard(Path(work), 'php', 'duplicate_keys',
          'function k():string {echo "K";return "1";} function v():int {echo "V";return 7;} '
          '$box mixed=[k()=>v(),1=>v(),"tail"=>v()];return 8;',
          'duplicate_initializer_key', expected_stdout=b'KVVV')
