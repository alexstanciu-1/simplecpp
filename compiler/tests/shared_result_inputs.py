"""Last-owner checks on synchronous, erased, suspended and guarded result paths."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
class Probe {public function __destruct(){echo "D";}}
function fresh():?Probe {return new Probe();}
class Box {
    public ?Probe $item;
    public function create():?Probe {return fresh();}
}
function clearOwner(?Probe $p):int {$p=null;echo "C";return 8;}
async function task():?Probe {await async_sleep_ms(1);return fresh();}
async function consumeTask():int {return clearOwner(await task());}
function consumeFactory(callback<?Probe> $f):int {return clearOwner($f());}
'''
nominal = """
interface Named {}
class Base {}
class Left extends Base implements Named {public function __destruct(){echo "L";}}
class Right extends Base implements Named {public function __destruct(){echo "R";}}
function makePair():Left|Right {return new Left();}
function changePair(Left|Right $p):int {$p=new Right();echo "U";return 8;}
function changeBoth(Base&Named $p,int $i):int {$p=new Right();echo "I";return $i;}
function nominalInputs():void {
    $held=new Left();echo changePair(makePair()),"|",changePair($held),"|",changeBoth(new Left(),8),"|",changeBoth($held,8);
}
"""
entry = '''
nominalInputs();echo "|";
$f function<?Probe()>=fresh(...);echo clearOwner($f()),"|",consumeFactory(fresh(...)),"|";
$alias function<?Probe&(?Probe&)> = fn&(&$v)=>$v;
$held=fresh();echo clearOwner($alias($held)),"|",$held !== null ? 1:0,"|";
$box ?Box=new Box();$box->item=fresh();
echo clearOwner($box?->create()),"|",clearOwner($box?->item),"|",$box->item !== null ? 1:0,"|";
$box=null;echo clearOwner($box?->create()),"|";
echo clearOwner(async_wait(task())),"|",await consumeTask();return 8;
'''
base = b'LU8R|U8R|LI8R|I8RL|DC8|DC8|C8|1|DC8|C8|1|DC8|DC8|DC8D'
updated = base.replace(b'C', b'K')
edits = [(None, None, base), ('ops', api.replace('"C"', '"K"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'nominal': nominal, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
