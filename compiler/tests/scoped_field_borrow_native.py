"""Explicit field borrows, retained receivers, snapshot timing and preparation recovery."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

if "--llvm" in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

holder = """
class Batch {
    public vector<int> $owners;
    public dynamic $bindings;
    public function __construct() { $this->bindings = []; $this->owners = []; }
    public function fill(Binder $binder,int $size):void {
        for ($i=0;$i<$size;$i++) { $binder->bind_fields($i,$this->bindings); }
    }
}
"""
helpers = """
class Binder {
    public function bind_fields(int $id,dynamic &$values):void { $values[]=$id; }
}
function inspect(const vector<int> &$view):int { return count($view); }
function append(vector<int> &$out,int $v):void { $out[]=$v; }
class LastOwner {
    public int $n = 0;
    public function __destruct() { echo "D",$this->n; }
}
function rebind(LastOwner &$h):int { $h=new LastOwner();return 5; }
function fail(int &$n,int $v):void { $n=$v;throw new Exception("done"); }
function lifetime():void {
    $h=new LastOwner();
    try { fail($h->n,rebind($h)); } catch (Exception $e) { echo $e->get_message(); }
}
function replace(Batch &$b):int { $b=new Batch();return 7; }
function update(vector<int> &$out,int $v):void { $out[]=$v;throw new Exception("stop"); }
function snapshot(vector<int> $before,vector<int> &$out):int { clean($out);return count($before); }
"""
main = """
$b=new Batch();$binder=new Binder();$b->fill($binder,500);$b->fill($binder,500);
$x int=$b->bindings[499];$y int=$b->bindings[500];$z int=$b->bindings[999];echo $x,":",$y,":",$z,";";
for ($i=0;$i<500;$i++) { append($b->owners,$i); }
echo inspect($b->owners),":",snapshot($b->owners,$b->owners),":",inspect($b->owners),";";
$old=$b;
try { update(out:$b->owners,v:replace($b)); } catch (Exception $e) { echo $e->get_message(); }
echo inspect($b->owners),inspect($old->owners),$old->owners[0];
append(v:replace($b),out:$b->owners);
echo $b->owners[0];lifetime();
return 8;
"""
trace = b'499:0:499;500:500:0;stop0177D5doneD0'


def prove(work):
    edits = [(None, None, trace),
             ('holder', holder.replace('public vector<int> $owners;', 'public readonly vector<int> $owners;'),
              'Cannot modify readonly property'),
             ('holder', holder, trace),
             ('main', main.replace('append($b->owners,$i);', 'append($b->owners[0],$i);'), 'stable variable storage'),
             ('main', 'function &escape(vector<int> &$x):vector<int> {return $x;} $b=new Batch();$ref =& escape($b->owners);return 8;',
              'stable variable storage'),
             ('main', 'function leak(int &$x):function<int()> {return function() use (&$x):int {return $x;};} '
                      '$h=new LastOwner();$f=leak($h->n);return 8;', 'borrowed environment'),
             ('main', """
                 function replace_owner(LastOwner &$h):LastOwner {$h=new LastOwner();return $h;}
                 async function delay(LastOwner $next,bool $reject):int {
                     await async_sleep_ms(1);echo "R";if($reject){throw new Exception("skip");}return 7;
                 }
                 async function check():int {
                     $h=new LastOwner();
                     try{fail($h->n,await delay(replace_owner($h),false));}
                     catch(Exception $e){echo $e->get_message();}
                     echo $h->n,":";
                     try{fail($h->n,await delay(replace_owner($h),true));}
                     catch(Exception $e){echo $e->get_message();}
                     echo $h->n;return 8;
                 }
                 return await check();
             """, b'RD7done0:RD0skip0D0'),
             ('main', main, trace)]
    revisions(work, 'php', dict(main=main, holder=holder, helpers=helpers), edits)


if __name__ == '__main__':
    with TemporaryDirectory(prefix='scpp-field-borrow-') as directory:
        prove(Path(directory))
