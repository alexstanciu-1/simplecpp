"""Observe the last owner and the independent inline copy across direct and erased calls."""
from pathlib import Path
import tempfile
import sys

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Value {
    public string $s;public function __destruct(){echo "V",strlen($this->s);}
}
class Item {
    public string $s;public function __destruct(){echo "D",strlen($this->s);}
}
class Cut extends Exception {}
function updateValue(Value $v):int {$v->s.="!";return strlen($v->s);}
function fresh():Item {echo "F";return new Item();}
function update(Item $v):int {$v->s.="!";return strlen($v->s);}
function blank(?Item $v):int {$v=null;echo "B";return 8;}
function optionalFresh():?Item {echo "O";return new Item();}
function blankPicked(bool $pick,?Item $held):void {
    echo blank($pick ? optionalFresh():$held),"|";
    echo blank(match(1){1=>$held,default=>optionalFresh()}),"|";
    echo blank(match(1){1=>optionalFresh(),default=>$held}),"|";
}
function blankCoalesced(?Item $held,Item $named):void {
    $none ?Item=null;
    echo blank($held ?? optionalFresh()),"|",blank($none ?? optionalFresh()),"|";
    echo blank(optionalFresh() ?? $held),"|",blank($none ?? $held),"|";
    $rows hash<Item,string>=["found"=>new Item()];
    echo blank($rows["found"] ?? fresh()),"|",blank($rows["missing"] ?? fresh()),"|";
    echo blank($rows["missing"] ?? $named),"|",count($rows),"|";
}
function blankPair(?Item $v,int $i):int {$v=null;echo "B";return $i;}
function forget(?Item &$v):int {$v=null;echo "R";return 4;}
function readPair(?Item $v,int $i):int {echo $v !== null ? "P":"E";return $i;}
function pairs():void {
    $local=optionalFresh();echo blankPair(optionalFresh(),forget($local)),"|";
    $local=optionalFresh();echo blankPair(optionalFresh(),8),"|",blankPair($local,4),"|";
    echo readPair($local,forget($local)),"|";
    $local=optionalFresh();$weak=weak($local);
    echo blankPair(lock($weak),forget($local)),"|",lock($weak) === null ? 1:0,"|",blank(lock($weak)),"|";
}
function table():hash<Item,string> {return ["x"=>new Item()];}
function emptyTable(hash<Item,string> &$rows):int {$rows->clear();echo "X";return 4;}
function replaceItem(Item $v,int $i):int {$v=new Item();echo "C";return $i;}
function indexedPairs():void {
    $rows=table();echo replaceItem($rows["x"],emptyTable($rows)),"|",replaceItem(table()["x"],8),"|";
}
function fail(Item $v):int {echo "X";$v->s.="!";throw new Cut();}
function relay(callback<int,Item> $f):void {echo $f(fresh());}
'''
entry = '''
$v Value;$v->s="one";echo updateValue($v),":",$v->s,"|";
echo update(fresh()),"|";relay(update(...));echo "|";
$f function<int(Item)>=update(...);echo $f(fresh()),"|",$f(new Item()),"|";
$x=new Item();echo $f($x),":",$x->s,"|";
echo blank(optionalFresh()),"|",blank(fresh()),"|",blank($x),":",$x->s,"|";
blankPicked(true,$x);blankPicked(false,$x);blankCoalesced($x,$x);pairs();indexedPairs();echo $x->s,"|";$f=fail(...);try {echo $f(fresh());} catch(Cut $e){echo "C|";}return 8;
'''
base = b'4V4:one|F1D1|F1D1|FD11|D11|1:!|OD0B8|FD0B8|B8:!|OD0B8|B8|OD0B8|B8|B8|OD0B8|B8|OD0B8|OD0B8|B8|B8|FD0B8|B8|1|D0OOD0RD0B4|OOD0B8|B4|RPD04|ORD0B4|1|B8|XD0CD04|C8D0D0|!|FXD1C|D1V3'
updated = base.replace(b'FX', b'FY')
# C++ rebuilds a separate binary for an unchanged revision (3.27 s in isolation).
# Its default run checks both distinct outputs. LLVM checks the restarted edit and no-op.
edits = [(None, None, base), ('ops', api.replace('echo "X";$v', 'echo "Y";$v'), updated)]
if llvm or '--full' in sys.argv:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
