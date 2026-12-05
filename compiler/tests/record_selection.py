"""Only the selected arm contributes a record. Later arguments can mutate the original."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = """
struct R {public string $s;public function __destruct(){echo "D",strlen($this->s);}}
class Holder {public R $r;}
"""
ops = """
function pick():R {$r R;$r->s="four";return $r;}
function edit(Holder $h):int {$h->r->s="longer";return 1;}
function show(R $a,int $n):void {echo "V",strlen($a->s);}
function matched(int $n):void {
    $h=new Holder();$h->r->s="one";show(match($n){1=>$h->r,default=>pick()},edit($h));
}
function conditional(int $n):void {
    $h=new Holder();$h->r->s="one";show($n===1?$h->r:pick(),edit($h));
}
function local_choice(int $n):R {
    $r R;$r->s="one";$other R;$other->s="seven77";
    return match($n){1=>$r,default=>$other};
}
function same(int $n):R {
    $r R;$r->s="one";return match($n){1=>$r,default=>$r};
}
function reserved():vector<int> {$v vector<int>=[8];$v->reserve(12);return $v;}
function match_buffer(int $n):vector<int> {
    $v vector<int>=[1,2];$v->reserve(9);return match($n){1=>$v,default=>reserved()};
}
function conditional_buffer(int $n):vector<int> {
    $v vector<int>=[1,2];$v->reserve(9);return $n===1?$v:reserved();
}
function result(int $n):R {
    $h=new Holder();$h->r->s="one";return match($n){1=>$h->r,default=>pick()};
}
"""
main = 'matched(1);matched(2);conditional(1);conditional(2);result(1);result(2);local_choice(1);local_choice(2);same(2);'
main += """
$a=match_buffer(1);$b=match_buffer(2);$c=conditional_buffer(1);$d=conditional_buffer(2);
echo "|",$a->capacity(),":",$b->capacity(),":",$c->capacity(),":",$d->capacity();return 8;
"""
trace = b'V3D3D0D6V4D4D0D6' * 2 + b'D3D3D3D4D7D0D3D0D3D7D3|9:12:2:12'
edited = trace.replace(b'4', b'5')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': ops, 'model': model, 'main': main}, [
        (None, None, trace), ('ops', ops.replace('"four"', '"four!"'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
