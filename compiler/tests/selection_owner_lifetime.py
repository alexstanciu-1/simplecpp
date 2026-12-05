"""Destructor boundaries for branch conditions, match guards and switch subjects."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
class Probe {
    public int $n;
    public string $text="x";
    public function __destruct(){echo "D",$this->n;}
}
function item(int $n):Probe {$p=new Probe();$p->n=$n;return $p;}
function ok(Probe $p):bool {return $p->n>0;}
function arm():int {echo "A";return 4;}
'''
entry = '''
if(ok(item(0))){echo "wrong";}else if(ok(item(2))){echo "B";}else{echo "wrong";}
echo "|",ok(item(1)) ? arm():9,"|";
echo match(true){ok(item(0))=>9,ok(item(2))=>arm(),default=>9},"|";
switch(item(3)->text){case "x":echo "S";break;default:echo "wrong";}
echo "|",match(item(4)->text){"x"=>arm(),default=>9},"|";
switch(item(5)->n){case 0:echo "wrong";break;default:echo "F";}
echo "|",match(item(6)->n){0=>9,default=>arm()};
return 8;
'''
base = b'D0D2B|A4D1|D0D2A4|D3S|D4A4|D5F|D6A4'
updated = base.replace(b'A', b'K')
edits = [(None, None, base), ('ops', api.replace('"A"', '"K"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
