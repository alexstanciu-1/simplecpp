"""Checked lookup moves a hit into its result and evaluates the fallback only on a miss."""
from pathlib import Path
import tempfile
import sys

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = 'struct R {public string $s;public function __destruct(){echo "D",strlen($this->s);}}'
model += 'class Box {public hash<R,string> $h;public function __destruct(){echo "B";}}'
ops = """
function fresh():R {$r R;$r->s="four";echo "F";return $r;}
function holder():Box {$b=new Box();$r R;$r->s="one";$b->h["hit"]=$r;return $b;}
function literal(bool $flag):void {
    $r R;$r->s="one";$v vector<R>=[$r];echo "|";
    $h hash<R,string>=["checked"=>$v[0],"choice"=>$flag?$r:fresh()];
    echo "|";$h->clear();
}
function temporary(string $key):void {$x=holder()->h[$key] ?? fresh();echo "V";}
function reserved():vector<int> {$v vector<int>=[4];$v->reserve(12);echo "F";return $v;}
function buffers(string $key):void {
    $v vector<int>=[1,2];$v->reserve(9);$h hash<vector<int>,string>=["hit"=>$v];
    $x=$h[$key] ?? reserved();$x[0]=7;echo "V",$x->capacity(),$v[0],$h["hit"][0];
    try {$y=$h[$key] ?? throw new Exception("absent");echo "Y",$y->capacity();}catch(Exception $e){echo "C";}
}
function show(bool $use_factory,string $key):void {
    $r R;$r->s="one";$h hash<R,string>=["hit"=>$r];echo "|";
    if($use_factory){$x=$h[$key] ?? fresh();echo "V",strlen($x->s),"|";}
    else {$y=$h[$key] ?? $r;echo "V",strlen($y->s),"|";}
}
"""
main = 'show(true,"hit");show(true,"miss");show(false,"hit");show(false,"miss");temporary("hit");echo "|";temporary("miss");buffers("hit");buffers("miss");literal(true);literal(false);return 8;'
hit = b'D0|D0V3|D3D3D3'
trace = hit + b'D0|FV4|D4D3D3' + hit + b'D0|V3|D3D3D3'
trace += b'D0D0D3BD3D0VD3|D0D0D3BD3FVD4V211Y2FV1211C'
trace += b'D0|D0D0|D3D3D3D3D0|FD0D0|D3D4D3D3'
edited = trace.replace(b'4', b'5')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': ops, 'model': model, 'main': main}, [
        (None, None, trace), ('ops', ops.replace('"four"', '"four!"'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
