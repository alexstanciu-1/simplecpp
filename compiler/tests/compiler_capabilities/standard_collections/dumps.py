"""Structural output on production and all installed SDK pairings, without optional modules."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients, observe
from run import TARGETS


BODY = r'''
data struct Point { public int $n; public bool $ok; }
data class Base { public int $a; }
data class Child extends Base { public int $b; }
data struct Packet { public vector<string> $words; }
data class Node { public int $id; public ?Node $next=null; }
function once():int { echo "!"; return 7; }
var_dump(once());
var_dump(1.25);
var_dump(false);
var_dump(null);
$optional ?int=null;
var_dump($optional);
$optional=0;
var_dump($optional);
$packet Packet={words:["a\0b","a longer string beyond inline capacity"]};
var_dump($packet);
$n Node={id:4};
$n->next=$n;
var_dump($n);
$n->next=null;
$child Child={a:1,b:2};
var_dump($child);
$maybe ?Point=null;
var_dump($maybe);
$p Point={n:12,ok:true};
$maybe=$p;
var_dump($maybe);
$points vector<Point> = [$p];
var_dump($points);
$labels hash<Point,string> = [];
$labels["second"]=$p;
$p->n=13;
$labels["first"]=$p;
var_dump($labels);
$keys hash<int,int> = [17=>20,5=>30];
var_dump($keys);
'''


def verify(work, trial):
    expected = None
    for target in TARGETS:
        _, rows = census(trial, {'dump': BODY}, 'production', target, None)
        row = rows['dump']
        assert row[:2] == ['run', 0] and row[3] == '', row
        current = (0, bytes.fromhex(row[2]), b'')
        if expected is not None:
            assert current == expected, (target, current, expected)
        expected = current
    text = expected[1]
    assert text.startswith(b'!int(7)\nfloat(1.25)\nbool(false)\nNULL\nNULL\nint(0)\n'), text
    assert b'string(3) "a\0b"' in text and text.count(b'*RECURSION*') == 1, text
    assert text.count(b'object(Point)(2)') == 4 and text.count(b'bool(true)') == 4, text
    assert text.index(b'["a"]') < text.index(b'["b"]'), text
    assert text.index(b'["second"]') < text.index(b'["first"]') and text.index(b'[17]') < text.index(b'[5]'), text
    print('production C++ and LLVM matched', flush=True)
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('dump', BODY)
        assert observe(out/'bin/program') == expected, client.name
        if sanitized:
            probe = client.instrument(out, paths, sanitized)
            assert observe(probe) == expected, client.name
        _, report, _ = client.build('dump', BODY)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        print(client.name, 'structural dumps passed', flush=True)


if __name__ == '__main__':
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='dumps-', dir=work))
    print(trial, flush=True)
    verify(work, trial)
