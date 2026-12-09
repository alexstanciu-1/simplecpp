"""Cross-file receiver ownership, borrowed forwarding and constructor rejection."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

contract = '''
interface Node { public function cycle_callee(): ?Node; public function tag(): int; }
abstract class Base implements Node {
    public int $id;
    public function __construct(set:$id) {}
    public abstract override function cycle_callee(): ?Node;
    public function forward(): ?Node { return $this->cycle_callee(); }
    public override function tag(): int { return $this->id; }
}
'''
model = 'class Leaf extends Base { public override function cycle_callee(): ?Node { return null; } }'
owned = model.replace('return null;', 'return $this;')
main = '''
function dispatch(Node $node): ?Node {return $node->cycle_callee();}
function check(?Node $node): int {return $node?->tag() ?? 0;}
$a=new Leaf(73);
$observer=weak($a);
$x=dispatch($a);
$y=$a->forward();
$a=new Leaf(91);
echo check($x), ":", check($y);
if ($x !== null && lock($observer) === null) {return 1;}
unset($x); unset($y);
if (lock($observer) !== null) {return 2;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'contract':contract, 'model':model, 'main':main}, [
        (None, None, b'0:0'),
        ('model', owned, b'73:73'),
        ('model', owned.replace('public override', 'public function __construct(int $id) {parent::__construct($id); $this->forward();} public override'), 'established receiver owner'),
        ('model', owned, b'73:73'),
        ('model', model, b'0:0'),
    ])
