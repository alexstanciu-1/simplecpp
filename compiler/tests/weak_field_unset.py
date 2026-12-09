"""Owner-authorized weak field reset and observable lifetime across reset and expiry."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

MODEL = '''
class Target {public function __destruct(){echo "D";}}
class Node {
    public private(set) weak<Target> $observer;
    public function watch(Target $target):void {$this->observer = weak($target);}
    public static function clear(Node $node):void {unset($node->observer);}
    public function clear_self():void {unset($this->observer);}
}
class Derived extends Node {}
'''
MAIN = '''
$node = new Node();
$other = new Node();
$target ?Target = new Target();
$node->watch($target);
$other->watch($target);
Node::clear($node);
$node->clear_self();
if (!$node->observer->is_empty() || lock($other->observer) !== $target) {return 1;}
echo "A";
unset($target);
echo "B";
if ($other->observer->is_empty() || lock($other->observer) !== null) {return 2;}
$other->clear_self();
Node::clear($other);
if (!$other->observer->is_empty()) {return 3;}
return 8;
'''
with TemporaryDirectory() as temp:
    revisions(Path(temp), 'php', {'model': MODEL, 'main': MAIN}, [
        (None, None, b'ADB'),
        ('main', MAIN.replace('$node->clear_self();', 'unset($node->observer);'), 'Cannot modify private(set) property observer'),
        ('main', MAIN, b'ADB'),
        ('model', MODEL.replace('extends Node {}', 'extends Node {public function bad():void {unset($this->observer);}}'),
         'Cannot modify private(set) property observer'),
        ('model', MODEL.replace('weak<Target> $observer', '?Target $observer').replace('= weak($target)', '= $target'),
         'Field unset requires a weak instance field'),
        ('model', MODEL, b'ADB'),
    ])
