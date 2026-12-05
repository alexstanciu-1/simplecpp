"""Inspect the stored child by reference so a checked read cannot hide capacity loss."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, revisions
else:
    from collection_goal_native import guard, revisions

sources = {'model': 'struct Point {public int $n;}'}
calls = []
for number, (element, value, key) in enumerate([('int', '9', 'string'), ('Point', '$p', 'int'), ('string', '"z"', 'string'), ('Point', '$p', 'string')]):
    unit = 'shape' + str(number)
    first, second = ('"a"', '"b"') if key == 'string' else ('1', '2')
    sources[unit] = f'''
function fresh{number}():vector<{element}> {{
    $p Point;$v vector<{element}>=[{value}];$v->reserve(12);return $v;
}}
function cap{number}(vector<{element}> &$v):void {{echo $v->capacity(),",";}}
function exercise{number}():void {{
    $v=fresh{number}();$h hash<vector<{element}>,{key}>=[{first}=>fresh{number}(),{second}=>$v];
    foreach($h as &$row){{cap{number}($row);}}
    $h[{second}]=fresh{number}();foreach($h as &$row){{cap{number}($row);}}
    $list vector<vector<{element}>>=[];$list[]=fresh{number}();$list[]=$v;
    foreach($list as &$row){{cap{number}($row);}}
    $list[1]=fresh{number}();foreach($list as &$row){{cap{number}($row);}}
    $index hash<vector<{element}>,int>=[];$index[]=fresh{number}();$index[]=$v;
    foreach($index as &$row){{cap{number}($row);}}
    $literal vector<vector<{element}>>=[fresh{number}(),$v];echo $literal->capacity(),":";
    foreach($literal as &$row){{cap{number}($row);}}echo $v->capacity(),";";
}}
'''
    calls.append(f'exercise{number}();')
sources['main'] = ''.join(calls) + 'return 8;'
base = b'12,1,12,12,12,1,12,12,12,1,4:12,1,12;'
edited = base * 3 + base.replace(b'12', b'18')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', sources, [
        (None, None, base * 4), ('shape3', sources['shape3'].replace('reserve(12)', 'reserve(18)'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['shape3'], 2: []}} if llvm else {}))
    duplicate = """
    struct R {public string $s;public function __destruct(){echo "D",$this->s;}}
    function make(string $s):vector<R> {
        $r R;$r->s=$s;$v vector<R>=[];$v[]=$r;echo "M",$s;return $v;
    }
    function keyOf():string {echo "K";return "x";}
    $h hash<vector<R>,string>=[keyOf()=>make("a"),keyOf()=>make("b"),keyOf()=>make("c")];return 8;
    """
    guard(Path(work), 'php', 'duplicate', duplicate, 'duplicate_initializer_key',
          expected_stdout=b'KDMaDaKDMbDbKDMcDcDaDcDb')
