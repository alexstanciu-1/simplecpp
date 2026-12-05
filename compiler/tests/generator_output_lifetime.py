"""A foreach output survives the next producer resume, replacement, failure and break."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
class Ticket {
    public int $n;
    public function __destruct(){echo "D",$this->n;}
}
function ticket(int $n):Ticket {$t=new Ticket();$t->n=$n;return $t;}
function stream():Iterator<Ticket> {echo "S";yield ticket(3);echo "R";$v=ticket(4);yield $v;echo "E";}
function fail_now():void {throw new Exception("bad");}
function keyed(bool $fail):Iterator<Ticket,Ticket> {
    yield ticket(1)=>ticket(2);echo "R";if($fail){fail_now();}yield ticket(3)=>ticket(4);echo "E";
}
function batch():vector<Ticket> {$v vector<Ticket>=[];$v[]=ticket(5);$v->reserve(9);return $v;}
class Holder {
    public Ticket $child;public int $n;
    public function __construct(Ticket $v){$this->child=$v;}
    public function __destruct(){echo "H",$this->n;}
}
function holder(int $n):Holder {echo "F",$n;$h=new Holder(ticket($n));$h->n=$n;return $h;}
function failed_ticket():Ticket {echo "T";throw new Exception("bad");}
function parts(bool $fail):Iterator<Ticket,Ticket> {
    yield holder(1)->child=>holder(2)->child;
    if($fail){yield holder(3)->child=>failed_ticket();}
    yield holder(3)->child=>holder(4)->child;
}
function clear_amount(shared<int> &$v):void {$v=null;}
function amounts():Iterator<shared<int>> {
    $v shared<int>=make_shared(7);$w weak<int>=weak($v);yield $v;clear_amount($v);
    $held shared<int>=lock($w);echo isset($held) ? "L":"E";yield make_shared(8);
}
function unique_keys():Iterator<int,unique<int>> {
    $v unique<int>=make_unique(7);yield move($v)=>1;yield make_unique(8)=>2;
}
function batches():Iterator<vector<Ticket>> {yield batch();echo "B";yield batch();echo "C";}
'''
entry = '''
foreach(stream() as $v){echo "K",$v->n;}echo "X|";
foreach(stream() as $v){echo "K",$v->n;break;}echo "X|";
foreach(keyed(false) as $k=>$v){echo "K",$k->n,$v->n;}echo "X|";
try {foreach(keyed(true) as $v){echo "V",$v->n;}}catch(Exception $e){echo "F|";}
foreach(amounts() as $amount){echo $amount->get();}echo "|";
foreach(unique_keys() as $key=>$value){echo $key->get(),$value;}echo "|";
foreach(batches() as $b){echo "V",$b[0]->n,$b->capacity();}echo "X|";
foreach(parts(false) as $k=>$v){echo "K",$k->n,$v->n;}echo "X|";
try {foreach(parts(true) as $k=>$v){echo "K",$k->n,$v->n;}}catch(Exception $e){echo "Z|";}
$t=ticket(8);foreach(stream() as $t){echo "K",$t->n;$t=ticket(9);echo "Z";}echo $t->n;
return 8;
'''
base = b'SK3RD3K4ED4X|SK3D3X|K12RD2D1K34ED3D4X|V2RD1D2F|7L8|7182|V59BD5V59CD5X|F1H1F2H2K12F3H3F4H4D2D1K34D3D4X|F1H1F2H2K12F3H3TD3D1D2Z|SD8K3D3ZRD9K4ZED49D9'
updated = base.replace(b'R', b'P')
edits = [(None, None, base), ('producer', api.replace('echo "R"', 'echo "P"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'producer': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['producer'], 2: []}} if llvm else {}))
