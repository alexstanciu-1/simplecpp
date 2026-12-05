"""Vector and hash foreach publish copied records, with a persistent optional output slot."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Row {public int $n;public function __destruct(){echo "D",$this->n;}}
class Ticket {public int $n;public function __destruct(){echo "D",$this->n;}}
struct Owners implements Iterator<Ticket> {
    public int $n;public function next(Ticket &$out):bool {
        $this->n++;echo "N",$this->n;if($this->n>2){return false;}$out=ticket($this->n);return true;
    }
}
struct Boxes implements Iterator<mixed> {
    public int $n;public function next(mixed &$out):bool {
        $this->n++;echo is_null($out) ? "E":"L";if($this->n>2){return false;}$out=str_repeat("z",40);return true;
    }
}
struct Watches implements Iterator<weak<Ticket>> {
    public ?Ticket $owner;public int $n;public function next(weak<Ticket> &$out):bool {
        $this->n++;$p=lock($out);echo $p!==null ? "L":"E";if($this->n>2){return false;}$out=weak($this->owner);return true;
    }
}
struct Texts implements Iterator<string> {
    public int $n;public function next(string &$out):bool {
        $this->n++;echo "N",$this->n,":",strlen($out),";";if($this->n>2){return false;}$out=str_repeat("s",40);return true;
    }
}
function row(int $n):Row {$r Row;$r->n=$n;return $r;}
function ticket(int $n):Ticket {$t=new Ticket();$t->n=$n;return $t;}
'''
visits = '''
function fresh():void {
    $xs vector<Row>=[];$xs[]=row(1);$xs[]=row(2);echo "|";
    foreach($xs as $v){echo "K",$v->n;}echo "X";
}
function existing():void {
    $xs vector<Row>=[];$xs[]=row(1);$xs[]=row(2);$v=row(8);echo "|";
    foreach($xs as $v){echo "K",$v->n;}echo "X",$v->n;
}
function mapped(bool $keyed):void {
    $xs hash<Row,string>=[];$xs["a"]=row(1);$xs["b"]=row(2);$v=row(8);echo "|";
    if($keyed){foreach($xs as $k=>$v){echo $k,$v->n;}}else{foreach($xs as $v){echo "K",$v->n;}}echo "X",$v->n;
}
function owners():void {
    $xs vector<Ticket>=[];$xs[]=ticket(1);$v=ticket(8);
    foreach($xs as $v){$xs->clear();$v=ticket(3);echo "K",$v->n;}echo "X",$v->n;
}
function user_outputs():void {
    $s Owners;$v=ticket(8);foreach($s as $v){echo "K",$v->n;$v=ticket(9);echo "Z";}echo "X",$v->n;
}
function user_text():void {
    $s Texts;$v string="init";foreach($s as $v){echo "K",strlen($v);$v="body";}echo "X",$v;
}
function user_box():void {$s Boxes;$v mixed=1;foreach($s as $v){echo strlen((string)$v);}}
function user_watch():void {
    $s Watches;$s->owner=ticket(7);$v weak<Ticket>=weak($s->owner);
    foreach($s as $v){$p=lock($v);echo $p!==null ? "V":"Z";}
}
function empty_rows():void {$xs vector<Row>=[];foreach($xs as $v){echo "bad";}echo "empty";}
'''
entry = 'fresh();echo "/";existing();echo "/";mapped(false);echo "/";mapped(true);echo "/";owners();echo "/";empty_rows();echo "/";user_outputs();echo "/";user_text();echo "/";user_box();echo "/";user_watch();return 8;'
base = (b'D1D2|D1D1K1D2D2K2D2XD2D1/D1D2|D1D1K1D2D2K2D2X2D2D2D1/'
        b'D1D1D2D2|D1K1D2K2D2X2D2D1D2/D1D1D2D2|D1D1a1D2D2b2D2X2D2D1D2/D8D1K3X3D3/empty/'
        b'N1D8K1D1ZN2D9K2D2ZN3X9D9/N1:0;K40N2:0;K40N3:0;Xbody/E40E40E/EVEVED7')
updated = base.replace(b'D', b'P')
edits = [(None, None, base), ('types', api.replace('"D"', '"P"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'types': api, 'visits': visits, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['types'], 2: []}} if llvm else {}))
