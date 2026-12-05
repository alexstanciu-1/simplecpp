"""Follow record and collection parameter cleanup through the enclosing echo."""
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
function readItem(Item $v,int $i=8):int {$v->s.="!";return $i;}
function readVec(vector<Item> $v,int $i):int {return count($v)+$i;}
function readHash(hash<Item,string> $h,int $i):int {return count($h)+$i;}
function vecResult(vector<Item> $v,int $i):vector<Item> {echo "V";return $v;}
function tick():int {echo "T";return 4;}
'''
entry = '''
$x Item;$x->s="x";$v vector<Item>=[$x];$h hash<Item,string>=["x"=>$x];
echo "|",readItem($x,8),"|",readItem($x,tick()),"|",readVec($v,8),"|",readVec($v,tick()),"|";
echo readHash($h,8),"|",readHash($h,tick()),"|",readItem($x),"|",readItem(i:8,v:$x),"|";
echo count(vecResult($v,tick())),"|",count(vecResult($v,8)),"|",$x->s;return 8;
'''
base = b'D0D0|8D2|TD2D04|9D1|TD15|9D1|TD15|8D2|8D2|TV1D1|V1D1|xD1D1D1'
updated = base.replace(b'T', b'S')
edits = [(None, None, base), ('api', api.replace('"T"', '"S"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'api': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['api'], 2: []}} if llvm else {}))
