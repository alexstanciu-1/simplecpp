"""Fresh class defaults and their cross-file constructor contract in PHS."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

model = '''
class Item {
    public static bool $fail = false;
    public function __construct(int $marker = 0) {
        echo "N", $marker;
        if (self::$fail) { throw new Exception("default failed"); }
    }
}
'''
model += 'class Derived extends Item {}'
api = '''
function pick(int $a, Item $item = new Item(), int $b = 0): Item {echo "B";return $item;}
function inherited(Derived $d = new Derived()): Derived { return $d; }
function arg(int $n): int {echo $n;return $n;}
class Holder {
    public Item $item;
    public function __construct(Item $item = new Item()) {$this->item=$item;}
}
'''
main = '''
$x = pick(b: arg(2), a: arg(1));
$y = pick(0);
if ($x === $y) {return 1;}
Item::$fail=true;
if (pick(item: $x,a: 0) !== $x) {return 2;}
try { $ignored=pick(a: arg(3)); return 3; }
catch(Exception $error) {if ($error->get_message() !== "default failed") {return 4;} echo "C";}
Item::$fail=false;
$d=inherited();
$h=new Holder();
if ($h->item === $x) {return 5;}
return 8;
'''
expected=b'21N0BN0BB3N0CN0N0'
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'api':api, 'main':main}, [
        (None, None, expected),
        ('model', model.replace('int $marker = 0', 'int $marker'), 'callable without arguments'),
        ('model', model.replace('int $marker = 0', 'int $marker = 9'), expected.replace(b'N0', b'N9')),
        ('model', model, expected),
        ('api', api.replace('new Derived()', 'new Item()'), 'Derived'),
        ('api', api, expected),
    ])
