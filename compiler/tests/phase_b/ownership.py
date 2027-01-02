"""BP01 B07.A–E. Observe callers after independently owned arguments leave scope."""
from pathlib import Path
import sys

from support import run_case


TYPES = """
struct Row { public string $text="old"; }
class Node {
    public string $text="old";
    public function __destruct() {echo "D";}
}
"""
HELPERS = """
function identity<T>(T $x):T { return $x; }
function replace<T>(T &$target,T $value):void { $target=$value; }
function first<T>(const vector<T> &$items):T { return $items[0]; }
function accept<T>(T $x,int $n):void { echo "entered"; }
"""
PROGRAM = """
function selected():Node {
    $items vector<Node>=[new Node()];
    return first<Node>($items);
}
function fail():int {echo "X"; throw new Exception("stop");}
function observe():void {
    $x Row;
    $y=identity<Row>($x);
    $y->text="new";
    echo $x->text,"|",$y->text,";";
    $a=selected();
    $b=identity<Node>($a);
    $b->text="new";
    echo $a->text,"|",$b->text,";";
    $s="longer-than-an-inline-string-by-design";
    replace<string>($s,$s);
    echo $s,";";
    replace<string>($s,"next");
    echo $s,";";
    try {accept<Node>(new Node(),fail());}
    catch(Exception $e) {echo "C";}
    echo "E";
}
observe(); echo "!";
"""
EXPECTED = 'old|new;new|new;longer-than-an-inline-string-by-design;next;XDCED!'


def ordinary():
    helpers = []
    calls = PROGRAM
    for line in HELPERS.strip().splitlines():
        name = line.split()[1].partition('<')[0]
        for kind in ('Node', 'Row', 'string'):
            key = f'{name}<{kind}>'
            if key in calls:
                symbol = name + kind
                helpers.append(line.replace(name + '<T>', symbol).replace('T', kind))
                calls = calls.replace(key, symbol)
    return TYPES + '\n'.join(helpers) + '\n' + calls


if __name__ == '__main__':
    sdk = Path(sys.argv[1]).resolve()
    for mode, source in [('ordinary', ordinary()), ('shared', TYPES + HELPERS + PROGRAM),
                         ('explicit', TYPES + HELPERS.replace('function ', '#[Specialize]\nfunction ') + PROGRAM)]:
        run_case(sdk, source, EXPECTED)
        print(mode, EXPECTED)
