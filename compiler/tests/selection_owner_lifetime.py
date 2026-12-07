"""Destructor boundaries for branch conditions, match guards and switch subjects."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

api = r'''
class Probe {
    public int $n;
    public string $text="x";
    public function __destruct(){echo "D",$this->n;}
}
function item(int $n):Probe {$p=new Probe();$p->n=$n;return $p;}
function ok(Probe $p):bool {return $p->n>0;}
function arm():int {echo "A";return 4;}
function fail_arm():int {echo "F";throw new Exception("caught");}
function picked(nullable<string> $key):string {
    return match ($key) {default=>throw new Exception("missing"), "a\0b","alias"=>"chosen-long-string-with-NUL\0Z"};
}
function buffer(int $n):vector<int> {
    $a vector<int>=[3];$b vector<int>=[];$a->reserve(12);return match($n){1=>$a,default=>$b};
}
'''
entry = r'''
if(ok(item(0))){echo "wrong";}else if(ok(item(2))){echo "B";}else{echo "wrong";}
echo "|",ok(item(1)) ? arm():9,"|";
echo match(true){ok(item(0))=>9,ok(item(2))=>arm(),default=>9},"|";
switch(item(3)->text){case "x":echo "S";break;default:echo "wrong";}
echo "|",match(item(4)->text){"x"=>arm(),default=>9},"|";
switch(item(5)->n){case 0:echo "wrong";break;default:echo "F";}
echo "|",match(item(6)->n){0=>9,default=>arm()};
echo picked("alias"),picked("a\0b");
try {echo picked(null);} catch (Exception $e) {echo $e->get_message();}
$v=buffer(1); echo $v->capacity();
try {echo ok(item(7)) ? fail_arm() : 0;} catch (Exception $e) {echo $e->get_message();}
return 8;
'''
base = b'D0D2B|A4D1|D0D2A4|D3S|D4A4|D5F|D6A4' + b'chosen-long-string-with-NUL\0Z'*2 + b'missing12FD7caught'
updated = base.replace(b'A', b'K')
edits = [(None, None, base), ('ops', api.replace('"A"', '"K"'), updated), ('ops', api, base), (None, None, base)]
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              **({'restart_before': (2,), 'rebuilt': {1: ['ops'], 2: ['ops'], 3: []}, 'executable_prefix':memcheck_prefix(work)} if llvm else {}))
