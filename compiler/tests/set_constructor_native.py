"""Property-backed constructor parameters bind once and inherit field defaults across builds."""
from pathlib import Path
from tempfile import TemporaryDirectory
from collection_goal_native import revisions

BASE = """struct Point { public int $x; public function __construct(set:$x) {} }
final class Holder { public Point $p; public function __construct(set:$p) {} }
readonly class Base {
    public function __construct(set:$n) {}
    public int $n = 3;
}"""
CHILD = """final readonly class Child extends Base {
    private int $offset = 7;
    public vector<int> $items = [START];
    public int $seen;
    public function __construct(int $base = 2, set:$items, set:$offset = 9) {
        parent::__construct($base);
        $items[0] = 4;
        $this->seen = $this->offset + $items[0];
    }
}"""
MAIN = """$p Point(42); $h = new Holder($p); echo $h->p->x,":"; $b = new Base(); $c = new Child(); $d = new Child(offset:1,items:[6]);
echo $b->n,":",$c->n,":",$c->items[0],":",$c->seen,":",$d->items[0],":",$d->seen;
return 8;"""

with TemporaryDirectory() as work:
    initial = b'42:3:2:5:13:6:5'
    revisions(Path(work), 'php', {'base': BASE, 'child': CHILD, 'main': MAIN, 'constants': 'const int START = 5;'}, [
        (None, None, initial),
        ('constants', 'const int START = 7;', b'42:3:2:7:13:6:5'),
        ('base', BASE.replace('= 3', '= 8'), b'42:8:2:7:13:6:5'),
        ('base', BASE.replace(' = 3', ''), None),
        ('base', BASE, b'42:3:2:7:13:6:5'),
        ('child', CHILD.replace('set:$items,', 'set:$items = [8],').replace('= 9)', '= -1)'), b'42:3:2:8:3:6:5'),
        ('child', CHILD.replace('set:$items,', 'set:$missing,'), 'declared instance field'),
        ('child', CHILD.replace('$items[0] = 4;', '$this->offset = 4;'), 'exactly once'),
        ('child', CHILD, b'42:3:2:7:13:6:5'),
    ])
