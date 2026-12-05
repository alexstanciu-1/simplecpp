"""By-value field inputs outlive the selected receiver on success and a later thrown argument."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Item {public string $s;public function __destruct(){echo "I",strlen($this->s);}}
class Probe {
    public Item $item;public vector<int> $ns;public hash<int,string> $hs;
    public function __destruct(){echo "D";}
}
class Cut extends Exception {}
function fresh():Probe {
    echo "F";$p=new Probe();$p->item->s="one";$p->ns[]=7;$p->hs["a"]=8;return $p;
}
function later():int {echo "L";return 4;}
function cut():int {echo "X";throw new Cut();}
function show(Item $v,int $i):void {echo $v->s,$i;}
function cutWith(int $n):int {echo "Y",$n;throw new Cut();}
function valueItem():Item {$i Item;$i->s="one";return $i;}
function triple(Item $v,int $i,int $j):void {}
function reverse(int $i,Item $v):void {}
function numbers(vector<int> $v,int $i):void {$v[0]+=1;echo $v[0],$i;}
function table(hash<int,string> $v,int $i):void {$v["a"]+=1;echo $v["a"],$i;}
'''
main = '''
show(fresh()->item,later());echo "|";
try {show(fresh()->item,cut());} catch(Cut $e){echo "C|";}
try {triple(fresh()->item,cut(),later());} catch(Cut $e){echo "C|";}
try {triple(fresh()->item,later(),cut());} catch(Cut $e){echo "C|";}
$n=2;try {show(fresh()->item,cutWith($n));} catch(Cut $e){echo "C|";}
try {show(fresh()->item,cutWith(later()+1));} catch(Cut $e){echo "C|";}
try {show(fresh()->item,cutWith(strlen(fresh()->item->s)));} catch(Cut $e){echo "C|";}
try {reverse(v:fresh()->item,i:cut());} catch(Cut $e){echo "C|";}
numbers(fresh()->ns,later());echo "|";table(fresh()->hs,later());echo "|";
$held=fresh();numbers($held->ns,0);table($held->hs,0);echo ":",$held->ns[0],$held->hs["a"];
$r=$held->item;echo "|";try {show($r,cut());} catch(Cut $e){echo "|";}
show($r,later());echo "|";reverse(later(),$r);echo "|";
try {triple(valueItem(),cut(),later());} catch(Cut $e){echo "|";}
try {triple(valueItem(),later(),cut());} catch(Cut $e){echo "|";}return 8;
'''
expected = b'FDI3Lone4I3I0|FDI3XI3I0C|FDI3XI3C|FDI3LXI3I0C|FDI3Y2I3I0C|FDI3LY5I3I0C|FDI3FY3DI3I3C|FDI3XI3C|FDI3L84|FDI3L94|F8090:78|XI3I0|Lone4I3I0|LI3I0|XI3|LXI3I0|I3DI3'
edited = expected.replace(b'I3', b'I4').replace(b'one', b'four').replace(b'FY3', b'FY4')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': main}, [
        (None, None, expected), ('ops', api.replace('"one"', '"four"'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
