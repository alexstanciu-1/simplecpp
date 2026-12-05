"""A pending hash return owns its values until delivery or replacement by a finalizer failure."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = '''
class Item {
    public int $n=7;
    public function __destruct(){echo "D",$this->n;}
}
class Failure extends Exception {}
'''
provider = '''
function saved(bool $fail):hash<Item,string> {
    $items hash<Item,string>=["key"=>new Item()];
    try {
        try {return $items;}
        finally {echo "I"; $items->clear();}
    } finally {echo "O"; if ($fail) {throw new Failure();}}
}
'''
recovery = """
function recovered():hash<Item,string> {
    $items hash<Item,string>=["key"=>new Item()];
    try {
        try {return $items;}
        finally {$items->clear();echo "F";throw new Failure();}
    } catch (Failure $e) {echo "C";return [];}
}
"""
provider += recovery
provider += recovery.replace('function recovered', 'async function suspended').replace(
    'echo "F";', 'await async_sleep_ms(1); echo "F";')
provider += '''
function reserved():vector<int> {$v vector<int>=[5];$v->reserve(12);return $v;}
function protectedFresh():vector<int> {
    try {try {return reserved();} finally {echo "N";}} finally {echo "F";}
}
function protectedLocal():vector<int> {
    $v=reserved();try {return $v;} finally {echo $v->capacity(),":";$v->clear();}
}
'''
entry = '''
{ $items=saved(false); echo $items["key"]->n; }
try { $discard=saved(true); echo "bad"; } catch (Failure $e) {echo "C";}
echo count(recovered()),count(async_wait(suspended()));
$a=protectedFresh();$b=protectedLocal();echo $a->capacity(),":",$b->capacity(),":",$b[0];return 8;
'''
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'api':provider, 'main':entry}, [
        (None,None,b'IO7D7IOD7CFD7C0FD7C0NF12:12:1:5'),
        ('api',provider.replace('echo "I"', 'echo "i"'),b'iO7D7iOD7CFD7C0FD7C0NF12:12:1:5'),
        (None,None,b'iO7D7iOD7CFD7C0FD7C0NF12:12:1:5')], **({'restart_before': (1,), 'rebuilt': {1: ['api'], 2: []}} if llvm else {}))
