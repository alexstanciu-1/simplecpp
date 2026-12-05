"""Erased calls preserve the independent argument, its temporary receiver and the replacement."""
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
function table():hash<Probe,string> {return ["x"=>new Probe()];}
function replaceOwner(?Probe $p,int $i):int {$p=new Probe();echo "C";return $i;}
function forget(?Probe &$p):int {$p=null;echo "X";return 4;}
function tick():int {echo "T";return 4;}
async function later():int {await async_sleep_ms(1);return tick();}
async function suspended():int {return replaceOwner(fresh(),await later());}
function borrowOne(callback<int,?Probe> $f):void {echo $f(fresh()),"|";}
function borrow(callback<int,?Probe,int> $f):void {
    $k=fresh();echo $f(fresh(),forget($k)),"|",$f(table()["x"],8),"|";
}
'''
entry = '''
$f function<int(?Probe,int)>=replaceOwner(...);$kept=fresh();
echo $f(fresh(),forget($kept)),"|",$f(table()["x"],8),"|";borrow(replaceOwner(...));
echo replaceOwner(table()["x"],tick()),"|",async_wait(suspended()),"|";
$local=function(?Probe $p):int {$p=new Probe();echo "I";return 8;};echo $local(fresh()),"|";
borrowOne(function(?Probe $p):int {$p=new Probe();echo "B";return 8;});
$owned function<int(?Probe)>=$local;echo $owned(fresh());return 8;
'''
base = b'DXDCD4|DCD8|DXDCD4|C8DD|TDCD4|TDCD4|DI8D|DB8D|DID8'
changed = base.replace(b'C', b'K')
edits = [(None, None, base), ('ops', api.replace('"C"', '"K"'), changed)]
if llvm:
    edits.append((None, None, changed))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
