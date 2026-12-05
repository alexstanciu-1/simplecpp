"""Projected owners finish staging in written order; method receivers survive their call."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''class Child {public int $n;public function __destruct(){echo "D",$this->n;}}
function fresh(int $n):?Child {echo "F",$n;$p=new Child();$p->n=$n;return $p;}
class Holder {public ?Child $child; public function __destruct(){echo "H";}}
function group(int $n):Holder {$h=new Holder();$h->child=fresh($n);return $h;}
function read_pair(?Child $a,?Child $b):int {echo "P";return $a->n+$b->n;}
function change(?Child $a,?Child $b):int {echo "P";$a=fresh(7);$b=fresh(8);echo "V";return 5;}
data struct Named {public ?Child $a; public ?Child $b;}
function namedPair():void {
    $p Named={a:group(1)->child,b:group(2)->child}; echo $p->a->n,$p->b->n;
}
function integers(int ...$items):int {echo "P";return count($items);}
function children(?Child ...$items):int {echo "P";return count($items);}
function apply(callback<int,?Child,?Child> $op):int {return $op(group(1)->child,group(2)->child);}
function changeFirst(?Child &$child):?Child {$child=fresh(7);return $child;}
function fail():?Child {echo "T";throw new Exception("fail");}
class Reader {
    public function scalar(int $v):int {echo "S";return $v;} public function zero():int {echo "Z";return 6;} public function pair(?Child $a,?Child $b):int {echo "P";return $a->n+$b->n;}
    public function single(?Child $a):int {echo "P";return $a->n;}
    public function __destruct(){echo "U";}
}
function reader():Reader {echo "M";return new Reader();}
struct Value {
    public int $n;public string $s;
    public function __destruct(){echo "D",$this->n,strlen($this->s),":";}
}
function makeValue(int $n):Value {echo "F",$n;$v Value;$v->n=$n;$v->s=str_repeat("x",30);return $v;}
function sum(Value $a,Value $b):int {echo "P";return $a->n+$b->n;}
function pass(Value $a,Value $b):Value {echo "P";return $b;}
data struct Values {public Value $a; public Value $b;}
function reversedValues():void {
    $p Values={b:makeValue(2),a:makeValue(1)};echo $p->a->n,$p->b->n;
}
class Tagged extends Exception {
    public int $n;public function __construct(Value $a){echo "B";$this->n=$a->n;}
}
class Failed {
    public function __construct(Value $a, Value $b){echo "C",$a->n,$b->n;throw new Exception("X");}
}
function failValue():Value {echo "X";throw new Exception("stop");}
'''

entry = '''
echo read_pair(fresh(1),fresh(2)), read_pair(b:fresh(2),a:fresh(1)), "|";
echo change(group(1)->child,group(2)->child), "|";
try {echo read_pair(group(1)->child,fail());}catch(Exception $e){echo "Z|";}
$f function<int(?Child,?Child)>=change(...);echo $f(group(1)->child,group(2)->child), "|";
echo reader()->pair(group(1)->child,group(2)->child), "|";
echo reader()->single(fresh(1)),reader()->single(group(2)->child), "|";
echo reader()->zero(),reader()->scalar(5),reader()->scalar(group(1)->child->n);
echo "|",sum(makeValue(1),makeValue(2)),"|",sum(b:makeValue(1),a:makeValue(2));
echo "|",pass(makeValue(1),makeValue(2))->n,"|";
try {echo sum(makeValue(1),failValue());}catch(Exception $e){echo "Z";}
echo "|",apply(change(...)),"|",apply(read_pair(...));
echo "|",(int)(fresh(1) === fresh(2)),"|",(int)(group(1)->child === group(2)->child),"|";
echo (int)(group(1)->child !== null),"|";
try {echo (int)(group(1)->child === fail());}catch(Exception $e){echo "Z|";}
$map hash<int,Child>=[];$ints hash<int,int>=[];
echo (int)$map->has(fresh(1)),(int)$map->remove(group(1)->child),(int)$ints->has(group(1)->child->n),"|";
echo str_repeat("x",group(1)->child->n),"|";
echo integers(group(1)->child->n,group(2)->child->n),"|",children(group(1)->child,group(2)->child),"|";
try {echo children(group(1)->child,fail());}catch(Exception $e){echo "Z|";}
echo children(fresh(1),fresh(2)),"|";
namedPair();echo "|";
try {$p Named={a:group(1)->child,b:fail()};}catch(Exception $e){echo "Z|";}
reversedValues();echo "|",(new Tagged(makeValue(1)))->n,"|";
try {$obj=new Failed(makeValue(1),makeValue(2));}catch(Exception $e){echo "Z|";}
$a=fresh(1);echo (int)($a === changeFirst($a));$alias=$a;echo (int)($a === $alias);
return 8;
'''
base = (b'F1F2PD2D13F2F1PD2D13|F1HF2HPF7D1F8D2VD8D75|F1HTD1Z|'
        b'F1HF2HPF7D1F8D2VD8D75|MF1HF2HPD2D1U3|MF1PD1U1MF2HPD2U2|MZU6MSU5MF1HD1SU1')
base += b'|F1F2PD230:D130:D20:D10:3|F1F2PD130:D230:D20:D10:3|F1F2PD20:D130:D20:D10:2D230:|F1XD130:Z'
base += b'|F1HF2HPF7D1F8D2VD8D75|F1HF2HPD2D13'
base += b'|F1F2D2D10|F1HF2HD2D10|F11HD1|F1HTD1Z|F1D10F1HD10F10HD1|F1HD1x|'
base += b'F1HD1F2HD2P2|F1HF2HPD2D12|F1HTD1Z|F1F2PD2D12|F1HF2H12D2D1|F1HTD1Z|'
base += b'F2F1D20:D10:D10:D20:12D230:D130:|F1BD130:D10:D10:1D10:|'
base += b'F1F2C12D230:D130:D20:D10:D20:D10:D20:D10:Z|F1F7D101D7'
edits = [(None, None, base)]
if llvm:
    changed = base.replace(b'H', b'K')
    edits.extend([('ops', api.replace('echo "H"', 'echo "K"'), changed), (None, None, changed)])
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': entry, 'ops': api}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
