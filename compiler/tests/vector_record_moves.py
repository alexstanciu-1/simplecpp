"""Destructors observe the payload left in vector arguments, relocated elements and shifts."""
from pathlib import Path
import tempfile
import sys

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

record = 'struct R {public string $s;public function __destruct(){echo "D",strlen($this->s);}}'
record += """
struct Inner {public string $s;public vector<int> $items;}
struct Outer {
    public Inner $inner;
    public function __destruct(){echo "N",strlen($this->inner->s),":",count($this->inner->items),";";}
}
"""
ops = '''
function nested():void {
    $r Outer;$r->inner->s="one";$r->inner->items[]=7;
    $v vector<Outer>=[];$v->reserve(2);$v[]=$r;echo "|";
    $r->inner->s="four";$r->inner->items[]=9;$v[]=$r;echo "|";
    $v->reserve(6);echo "|";$v->remove(0);echo "|";$v[0]=$r;echo "|";
    $v->clear();echo "|";
}
function exercise():void {
    $v vector<R>=[]; $v->reserve(2); $r R;
    $r->s="one";$v[]=$r; $r->s="twoo";$v[]=$r;
    echo "|";$r->s="three";$v[]=$r;
    echo "|";$v->remove(0);echo "|";$v->clear();echo "|";
}
'''
trace = b'D0D0|D0D0D0|D0|D5D4|D5'
trace += b'N0:0;|N0:0;|N0:0;N0:0;|N0:0;|N0:0;|N4:2;|N4:2;'
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': ops, 'model': record, 'main': 'exercise();nested();return 8;'}, [
        (None, None, trace),
        ('ops', ops.replace('"three"', '"three!"'), trace.replace(b'D5', b'D6')),
        (None, None, trace.replace(b'D5', b'D6')),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
