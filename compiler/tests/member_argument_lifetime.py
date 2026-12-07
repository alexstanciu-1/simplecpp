"""Observe temporary receivers around nullsafe lookup, coalescing, and argument staging."""
import sys
import tempfile
from pathlib import Path

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
class Probe {
    public int $n=7; public ?int $missing; public string $text="A\\0B";
    public function __destruct(){echo "D";}
}
function fresh():?Probe {echo "F";return new Probe();}
function required():Probe {echo "R";return new Probe();}
function opt(?int $x):void {echo "O";}
function one(int $x):void {echo "S";}
class Cut extends Exception {}
function fail_opt(?int $x):void {echo "T";throw new Cut();}
function cut():int {echo "X";throw new Cut();}
function later():int {echo "L";return 4;}
function show(int $x,int $y):void {echo $x,$y;}
function text(string $s,int $y):void {echo $s,$y;}
function optional(?int $x,int $y):void {echo $x ?? 0,$y;}
'''
main = '''
try {fail_opt(fresh()?->n);} catch(Cut $e){echo "C|";}
opt(fresh()?->n);echo "|";one(fresh()?->n ?? 0);echo "|";
show(required()->n,later());echo "|";show(fresh()?->n ?? 0,later());echo "|";
text(required()->text,later());echo "|";optional(fresh()?->n,later());echo "|";
show(fresh()?->missing ?? later(),9);echo "|";
try {text(required()->text,cut());} catch(Cut $e){echo "C";}return 8;
'''
base = b'FTDC|FOD|FDS|RDL74|FDL74|RDLA\x00B4|FDL74|FDL49|RDXC'
edited = base.replace(b'74', b'84')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': main}, [
        (None, None, base), ('ops', api.replace('$n=7', '$n=8'), edited), (None, None, edited),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
