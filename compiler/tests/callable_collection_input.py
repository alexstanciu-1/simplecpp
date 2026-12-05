"""Direct, borrowed, and owned calls destroy a by-value collection at their own boundaries."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Item {public string $s;public function __destruct(){echo "D",strlen($this->s);}}
class Cut extends Exception {}
function width(vector<Item> $items):int {return count($items);}
function keyed(hash<Item,string> $items):int {return count($items);}
function halt(hash<Item,string> $items):int {echo "X";throw new Cut();}
function relay(callback<int,vector<Item>> $f,vector<Item> &$v):void {echo $f($v);}
function passthrough(hash<vector<Item>,string> $h):hash<vector<Item>,string> {return $h;}
'''
entry = '''
$x Item;$x->s="one";$v vector<Item>=[$x];echo "|",width($v),"|";
relay(width(...),$v);echo "|";$f function<int(vector<Item>)>=width(...);echo $f($v),"|";
$h hash<Item,string>=["a"=>$x];$g function<int(hash<Item,string>)>=keyed(...);echo $g($h),"|";
$g=halt(...);try {echo $g($h);}catch(Cut $e){echo "C|";}
$nest hash<vector<Item>,string>=["a"=>$v];
$op function<hash<vector<Item>,string>(hash<vector<Item>,string>)>=passthrough(...);
$new=$op($nest);$nest->clear();echo count($new),"|";return 8;
'''
base = b'D0|1D3|1D3|D31|D0D31|XD3C|D31|D3D3D3D3'
changed = base.replace(b'XD3', b'YD3')
# The C++ harness also compiles a fresh binary on the final unchanged revision (3.95 s
# in isolation). LLVM checks native reuse there. Keep the third C++ run on demand.
edits = [(None, None, base), ('ops', api.replace('"X"', '"Y"'), changed)]
if llvm or '--full' in sys.argv:
    edits.append((None, None, changed))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
