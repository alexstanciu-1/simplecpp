"""Scalar and string snapshots retire a temporary receiver at the staged operand boundary."""
from pathlib import Path
import json
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = r'''
enum Code:string {case A="a";case B="b";}
class Probe {
    public int $n; public string $text; public Code $code=Code::A;public ?int $v;public mixed $m;public bool $b;
    public function __destruct(){echo "D",$this->n;}
}
function item(int $n):Probe {$p=new Probe();$p->n=$n;$p->m=$n;$p->b=$n>0;return $p;}
function textItem(int $n):Probe {$p=item($n);$p->text=str_repeat("A\0B",16);return $p;}
function number(Probe $p):int {return $p->n;}
class Sample {
    public float $x;public int32 $n;
    public function __destruct(){echo "D";}
}
function fresh():Sample {return new Sample();}
class Cut extends Exception {}
function cut():int {echo "X";throw new Cut();}
function arm():int {echo "A";return 4;}
'''
entry = """
echo item(1)->n,"|",item(2)->n===2 ? 1:0,"|",(item(3)->n+arm()),"|";
echo number(item(4))===4 ? arm():9,"|",item(5)->n==5 ? arm():9,"|";
echo item(6)->n+1,"|",item(7)->n+item(8)->n;
echo "|";try {echo item(9)->n+cut();}catch(Cut $e){echo "C";}
echo "|";try {echo cut()+item(7)->n;}catch(Cut $e){echo "K";}
echo "|",fresh()->x===fresh()->x ? arm():9,"|",fresh()->n===fresh()->n ? arm():9;
echo "|",fresh()->x+fresh()->x,"|",fresh()->n+fresh()->n;
echo "|",textItem(1)->text===textItem(2)->text ? arm():9;
echo "|",textItem(3)->text==textItem(4)->text ? arm():9;
echo "|",textItem(5)->text.textItem(6)->text;
echo "|",textItem(1)->text!==item(2)->n ? arm():9,"|",item(3)->n===textItem(4)->text ? 9:arm();
echo "|",item(1)->code===item(2)->code ? arm():9,"|",item(3)->code===Code::A ? arm():9;
echo "|",item(4)->v===null ? arm():9,"|",item(5)->v===item(6)->v ? arm():9;
echo "|",(item(1)->b xor item(0)->b) ? arm():9,"|",(int)(item(4)->m+5);
echo "|",(item(7)->b && item(8)->b) ? arm():9;
echo "|",item(5)->m!==null ? arm():9,"|",null===item(6)->m ? 9:arm();
return 8;
"""
base = b'1D1|D21|D3A7|D4A4|A4D5|7D6|D7D815|D9XC|XK|DDA4|DDA4|DD0|DD0'
base += b'|D1D2A4|D3D4A4|D5D6' + b'A\0B' * 32 + b'|D1D2A4|D3D4A4'
base += b'|D1D2A4|D3A4|A4D4|D5D6A4|D1D0A4|D49|A4D8D7|D5A4|D6A4'
updated = base.replace(b'A4', b'K4').replace(b'A7', b'K7')
edits = [(None, None, base), ('ops', api.replace('"A"', '"K"'), updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits,
              support_sources={'module.json': json.dumps({'entry':'main.phs','dependencies':{'runtime':{'modules':['numeric']}}})},
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
