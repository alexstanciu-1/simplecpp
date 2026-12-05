"""Erased callable targets retain moved captures through immediate calls, replacement and failure."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Item {
    public string $s;
    public function __destruct(){echo "D",strlen($this->s);}
}
function named():function<int()> {
    $v Item;$v->s=str_repeat("z",40);
    $f function<int()>=fn()=>strlen($v->s);echo "F";return $f;
}
function forward(function<int()> $f):function<int()> {echo "G";return $f;}
function prepared_return():function<int()> {try {return named();}finally{echo "Z";}}
function read_in_finally():function<int()> {$f=named();try{return $f;}finally{echo "Z",$f();}}
function choose(bool $b):function<int()> {$f=named();return $b ? $f : named();}
function pick(bool $b):function<int()> {$f=named();return match(true){$b=>$f,default=>named()};}
function invoke(function<int()> $f):int {echo "Q";return $f();}
class Handler {public function<int()> $run;}
struct Counted {public int $n;public function __destruct(){echo "C",$this->n;}}
class Holder {public Counted $item;public function __destruct(){echo "H";}}
function holder():Holder {$h=new Holder();$h->item->n=7;return $h;}
function saved():function<int()> {$v=holder()->item;return fn()=>$v->n;}
'''
entry = '''
echo saved()(),"|";
{
    $original=named();echo "A";$copy=forward($original);echo "B",$original(),$copy();
}
echo "|";
{
    $v Item;$v->s=str_repeat("z",40);$f function<int(int)>=fn($n)=>strlen($v->s)+$n;
    $replace=function() use (&$f):int {$f=fn($n)=>100+$n;echo "R";return 4;};
    echo $f($replace()),"A",$f(1);
}
echo "|";
{
    $w Item;$w->s=str_repeat("z",40);$g function<int(int)>=fn($n)=>strlen($w->s)+$n;
    $fail=function() use (&$g):int {$g=fn($n)=>200+$n;echo "X";throw new Exception("bad");};
    try {echo $g($fail());}catch(Exception $e){echo "F";}echo $g(1);
}
echo "|";
{
    $u Item;$u->s=str_repeat("z",40);$task function<int()>=fn()=>1;
    $task=fn()=>strlen($u->s);echo "A",$task();
}
echo "|";
{
    $h=new Handler();$h->run=named();echo "A",($h->run)();
}
echo "|";
{
    $tasks vector<function<int()>>=[named()];echo "A",$tasks[0]();
}
echo "|A",invoke(named());
echo "|";{ $f1=prepared_return();echo "A",$f1(); }
echo "|";{ $f2=read_in_finally();echo "A",$f2(); }
echo "|";{ $f3=choose(true);echo "A",$f3(); }
echo "|";{ $f4=pick(true);echo "A",$f4(); }
echo "|";{ $f5=pick(false);echo "A",$f5(); }
return 8;
'''
base = b'HC7C7C7C77|D0FD40AGB4040D40D40|D0D40RD4044A101D40|D0D40XD40F201D40'
base += b'|D0D0A40D40D40|D0FD40AD4040D40|D0FD40AD4040D40|AD0FD40Q40D40'
base += b'|D0FD40ZA40D40|D0FD40Z40D40A40D40|D0FD40D40A40D40|D0FD40A40D40|D0FD40D0FD40D40A40D40'
updated = base.replace(b'C7', b'K7')
# Two native C++ builds took 3.26 s in isolation. Keep the full byte oracle
# in the default C++ run and check the restarted provider edit in LLVM.
edits = [(None, None, base)]
if llvm or '--all-edits' in sys.argv:
    edits.append(('producer', api.replace('"C"', '"K"'), updated))
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'producer': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['producer'], 2: []}} if llvm else {}))
