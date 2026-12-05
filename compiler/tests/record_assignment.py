"""Assignment distinguishes independently owned RHS values from named record storage."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = """
struct R {
    public string $s; public vector<int> $v;
    public function __destruct(){echo "D",strlen($this->s),":",count($this->v),";";}
}
class Box {public R $r;}
"""
ops = """
function fresh():R {$r R;$r->s="four";$r->v[]=7;$r->v->reserve(9);return $r;}
function traverse():void {
    $v vector<R>=[];$v[]=fresh();$r=fresh();echo "|";
    foreach($v as &$x){$x=$r;echo "A";$x=fresh();echo "B";}echo "|";
}
function traverse_hash():void {
    $h hash<R,string>=[];$h["one"]=fresh();$r=fresh();echo "|";
    foreach($h as &$x){$x=$r;echo "A";$x=fresh();echo "B";}echo "|";
}
function read_entries():void {
    $v vector<R>=[];$v[]=fresh();$h hash<R,string>=[];$h["a"]=fresh();echo "|";
    $a=$v[0];$b R;$b=$h["a"];echo "V",$a->v->capacity(),$b->v->capacity();
    $a->s="x";echo "R",strlen($v[0]->s),strlen($h["a"]->s);
}
function exercise():void {
    $r R;$b=new Box();$r=fresh();echo "A",$r->v->capacity();
    $b->r=fresh();echo "B",$b->r->v->capacity();$r=$b->r;echo "C",$r->v->capacity();
    $b->r=$r;echo "E",$b->r->v->capacity();
}
"""
trace = b'D0:0;A9D0:0;B9D0:0;C1E1D4:1;D4:1;'
trace += b'D0:0;D0:0;D0:0;|D0:0;V11R4D4:1;4D4:1;D4:1;D1:1;D4:1;D4:1;'
trace += b'D0:0;|D0:0;AD0:0;B|D4:1;D4:1;'
trace += b'D0:0;D0:0;|D0:0;D0:0;AD0:0;D0:0;B|D4:1;D4:1;'
edited = trace.replace(b'4', b'5')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': ops, 'model': model, 'main': 'exercise();read_entries();traverse();traverse_hash();return 8;'}, [
        (None, None, trace), ('ops', ops.replace('"four"', '"four!"'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
