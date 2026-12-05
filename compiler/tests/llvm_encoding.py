"""Both emitters observe an owner cycle on each branch and preserve exact bytes."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = r'''
data class Node { public string $label; public ?Node $next=null; }
data struct Point {public int $x;}
data struct Pair { public Node $left; public Node $right; }
function once(int &$calls):int {$calls++;return 7;}
$calls=0;var_dump(once($calls));var_dump($calls);
$n Node={label:"A\0B"};$n->next=$n;
$p Pair={left:$n,right:$n};var_dump($p);$n->next=null;var_dump($n);
$x ?int=null;var_dump($x);$x=0;var_dump($x);
$v vector<int>=[9,2];var_dump($v);
$t hash<int,int>=[];$t[19]=3;var_dump($t);
$point Point={x:42};$points vector<Point>=[$point];$a=(mixed)$points;$b=(dynamic)$point;
$point->x=1;var_dump($a);var_dump($b);
$index hash<Point,string>=[];$index["a"]=$point;$index["gone"]=$point;$index->remove("gone");$index["01"]=$point;var_dump($index);
$u=stable_hash_string_u64("");var_dump($u);
$small int16=-27000;var_dump($small);
$digits hash<int,uint32>=[];$key uint32=4000000000;$digits[$key]=10;var_dump($digits);
$wrapped ?vector<string>=null;var_dump($wrapped);$words vector<string>=["ok"];$wrapped=$words;var_dump($wrapped);
return 0;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    (work/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}')
    (work/'main.phs').write_text(source)
    result = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', work, facts, work/'main.ll', work/'main.cpp'],
                            input='build\n', text=True, capture_output=True, check=True)
    assert json.loads(result.stdout).get('emitted') == 1, (result.stdout, result.stderr)
    outputs = []
    for suffix in ['.cpp', '.ll']:
        exe = work/'program'
        subprocess.run([clang, '-O2', '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                        work/('main'+suffix), archive, '-o', exe], check=True)
        outputs.append(subprocess.check_output([exe], timeout=5))
    assert outputs[0] == outputs[1], outputs
    out = outputs[1]
    assert out.startswith(b'int(7)\nint(1)\nobject(Pair)(2)') and out.count(b'*RECURSION*') == 2, out
    assert out.count(b'string(3) "A\x00B"') == 3 and b'NULL\nint(0)\narray(2)' in out, out
    assert b'["01"]=>' in out and b'["gone"]=>' not in out and b"int(42)" in out, out
    assert b"int(14695981039346656037)\nint(-27000)\narray(1) {\n  [4000000000]=>" in out, out
