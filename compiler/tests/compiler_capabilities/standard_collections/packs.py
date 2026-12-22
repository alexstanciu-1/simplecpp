"""Variadic vectors, hidden calls and incremental recovery on the pinned SDK."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from modules import generated
from run import TESTS, TARGETS, execute

COMMON = (TESTS / 'packs.phs').read_text()
# These cases exercise both directions of the dependency between late-bound
# static methods and generic record operations, including an otherwise unused body.
HELPER = '''
class Late {
    public static function sum(int ...$items):int {
        $n=0;
        foreach ($items as $item) { $n+=$item; }
        return $n;
    }
}
function collect(callback<int,string...> $op):int { return $op("ab","c"); }
function labels(string ...$items):int { return count($items); }
function resetSource(vector<int> &$source, int &...$snapshot):int {
    clean($source);
    return $snapshot[0]+count($snapshot);
}
struct Row { public int $n=7; }
struct Pair {
    public int $n=0;
    public function __construct(int $base=7,int ...$xs) { $this->n=$base+count($xs); }
}
struct Wrap { public Pair $pair; }
interface Score { public function add(int ...$xs):int; }
class Scorer implements Score {
    public override function add(int ...$xs):int { $xs[]=8; return count($xs); }
}
function dispatch(Score $s):int { return $s->add(4,5); }
'''
ENTRY = '''
$v vector<int> = [4,5];
if (Late::sum(...$v)!==9 || resetSource($v,...$v)!==6 || count($v)!==0) {return 1;}
$h function<int(string...)> = labels(...);
if ($h()!==0 || $h("hi")!==1 || collect(labels(...))!==2) {return 2;}
$delta=3;
$f function<int(string...)> = function(...$items) use ($delta):int {return count($items)+$delta;};
if ($f("a","b")!==5) {return 3;}
$x Row;
$size function<int(Row...)> = fn(&...$xs)=>count($xs);
if ($size($x,$x)!==2) {return 4;}
$wrap Wrap;
if ($wrap->pair->n!==7 || dispatch(new Scorer())!==3) {return 5;}
echo "pass";
'''


def verify(c, sanitized):
    def build(label, entry=ENTRY, helper=HELPER, expected='pass', instrument=False):
        out, _, paths = c.build(label, entry, helpers=[('helper.phs', helper)])
        execute(out/'bin/program', expected)
        if sanitized and instrument:
            c.sanitize(out, paths, sanitized, expected)
        return generated(out)

    out, _, paths = c.check('direct', COMMON, 'ok')
    if sanitized:
        c.sanitize(out, paths, sanitized, 'ok')
    original = build('pack', instrument=True)
    changed = HELPER.replace('$n=0;', '$n=1;')
    entry = ENTRY.replace('!==9', '!==10')
    assert build('pack', entry, changed) == build('fresh', entry, changed)
    c.build('pack', ENTRY.replace('...$v', '...$v[0]', 1), helpers=[('helper.phs', HELPER)],
            error='Unpacked argument requires')
    assert build('pack') == original
    c.build('type', 'function f(int ...$xs):void {} f("bad");', error='int')
    c.build('readonly', 'function f(int &...$xs):void {$xs[]=1;} f();', error='read.only|writable')
    print(c.name, 'packs, snapshots, dispatch and recovery passed', flush=True)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='packs-', dir=root))
    for target in TARGETS:
        _, rows = census(work, {'direct': COMMON}, 'production', target, None)
        assert rows['direct'] == ['run', 0, '6f6b', ''], rows
    for client, sanitized in clients(root, work):
        verify(client, sanitized)
