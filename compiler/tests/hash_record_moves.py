"""Destructor traces for hash insertion, relocation, replacement, deletion holes and clear."""
from pathlib import Path
import tempfile
import sys

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, revisions
else:
    from collection_goal_native import guard, revisions

record = 'struct R {public string $s;public function __destruct(){echo "D",strlen($this->s);}}'
ops = '''
function fresh():R {$r R;$r->s="four";return $r;}
function exercise():void {
    $h hash<R,string>=[];$r R;$r->s="one";$h["a"]=$r;
    echo "|";$r->s="twoo";$h["b"]=$r;echo "|";$h->reserve(12);
    echo "|";$r->s="three";$h["a"]=$r;echo "|";$h->remove("b");
    echo "|";$h["c"]=$r;echo "|";$h->clear();echo "|";
    $a hash<R,int>=[];$a[]=$r;echo "|";$a[]=fresh();echo "|";$a->clear();
    echo "|";$b hash<R,int>=[1=>$r,2=>fresh()];echo "|";$b->clear();echo "|";
}
'''
trace = b'D0D0|D0D0|D0D0|D0D0|D4|D0D0|D5D5|D0D0D0|D0D0D0|D5D4|D0D0|D5D4|D5'
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': ops, 'model': record, 'main': 'exercise();return 8;'}, [
        (None, None, trace),
        ('ops', ops.replace('"three"', '"three!"'), trace.replace(b'D5', b'D6')),
        (None, None, trace.replace(b'D5', b'D6')),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
    overflow = record + """
    $h hash<R,int>=[];$r R;$r->s="one";$h[9223372036854775807]=$r;
    echo "|";$r->s="four";$h[]=$r;return 8;
    """
    guard(Path(work), 'php', 'overflow', overflow, 'hash_append_key_overflow',
          expected_stdout=b'D0D0|D4D0D4D3')
