"""Focused owner, snapshot and argument comparisons from the native compiler handoff."""
import argparse
from pathlib import Path
from tempfile import TemporaryDirectory

from writable_projections import run


MODEL = """
struct Meta { public int $n; }
struct Slot { public int $n; public string $text; public Meta $meta; }
class Session { public vector<Slot> $rows; }
function owner(Session $s):Session { echo "O"; return $s; }
function val():int { echo "V"; return 2; }
function read(const vector<Slot> &$v):Slot { return $v[0]; }
function accept_slot(Slot $v):string { return $v->text; }
$s=new Session();
$x Slot;
$x->n=1;
$x->text="A";
$s->rows[]=$x;
$a vector<Slot>=[$x];
"""


def comparisons():
    yield "selection", MODEL + """
owner($s)->rows[0]->n++;
echo $s->rows[0]->n;
$i=val();
$s->rows[0]->n=$i;
$copy=$s->rows[0];
$copy->n++;
echo $copy->n,$s->rows[0]->n,read($s->rows)->text;
echo accept_slot(read($a)),accept_slot($a[0]),accept_slot($x),accept_slot(true ? $x : $a[0]);
$z=2;
$a[0]->n=1 / $z;
echo $a[0]->n,$s->rows[0]->n;
return 8;""", b"O2V32AAAAA02"
    yield "retained-key", MODEL + """
function once(int &$calls):string { $calls++; return "key"; }
$h hash<Slot,string>=[];
$h["key"]=$x;
$calls=0;
$h[once($calls)]->n=$s->rows[0]->n+1;
echo $calls,$h["key"]->n,$h["key"]->text;
return 8;""", b"12A"


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    args = parser.parse_args()
    for name, source, expected in comparisons():
        print(name, flush=True)
        with TemporaryDirectory(prefix='storage-effects-') as tmp:
            run(Path(tmp), args.sdk.resolve() if args.sdk else None, source, expected)
