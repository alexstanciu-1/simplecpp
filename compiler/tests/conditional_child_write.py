"""A conditional hash write stages only the selected fallback and preserves its value category."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Item {public string $s;public function __destruct(){echo "D",strlen($this->s);}}
function item(string $s):Item {$r Item;$r->s=$s;echo "M";return $r;}
function numbers():vector<int> {echo "M";$v vector<int>=[5];$v->reserve(12);return $v;}
class Missing extends Exception {}
function failed():vector<int> {echo "X";throw new Missing();}
function capacityOf(vector<int> &$v):void {echo $v->capacity(),":";}
'''
entry = '''
{
    $rows hash<vector<int>,string>=[];
    $rows["a"] ??= numbers();$rows["a"] ??= numbers();$v=numbers();$rows["b"] ??= $v;
    $rows["a"] ??= failed();
    try {$rows["absent"] ??= failed();} catch(Missing $e){echo count($rows);}
    foreach($rows as &$row){capacityOf($row);}capacityOf($v);
}
{
    $records hash<Item,string>=[];
    $records["a"] ??= item("one");echo "|";$records["a"] ??= item("skip");
    $value=item("four");$records["b"] ??= $value;echo "|",$value->s;
}
return 8;
'''
base = b'MMX212:1:12:MD0D0|MD0D0|fourD4D3D4'
edited = base.replace(b'12:', b'18:')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, [
        (None, None, base), ('ops', api.replace('reserve(12)', 'reserve(18)'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
