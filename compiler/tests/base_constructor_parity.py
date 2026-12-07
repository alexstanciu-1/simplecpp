"""Check inherited construction, base arguments and cleanup before derived field initialization."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

base = """
class Tag {public function __destruct() {echo "D";}}
struct Mark {public function __construct() {echo "M";}}
class Base {
    public ?Tag $held;
    public int $n;
    protected function __destruct() {echo "Z";}
    public function __construct(int $n=4) {
        echo "B"; $this->held=new Tag(); $this->n=$n;
        if ($n===0) {throw Exception::make("stop");}
    }
}
function arg(int $n):int {echo "A";return $n;}
"""
child = """
class Child extends Base {
    public Mark $mark;
    public function __construct(int $n) {parent::__construct(arg($n)); echo "C"; if ($n===1) {throw Exception::make("child");}}
    public function __destruct() {echo "Y";}
}
class Leaf extends Child {public Mark $last;}
class DefaultChild extends Base {public function __construct() {echo "I";}}
"""
main = """
function run():void {$ok=new Leaf(7); echo $ok->n;}
run(); try {$bad=new Leaf(0);} catch(Exception $e) {echo $e->get_message();}
try {$partial=new Leaf(1);} catch(Exception $e) {echo $e->get_message();}
$other=new DefaultChild(); echo $other->n; return 8;
"""
with tempfile.TemporaryDirectory() as work:
    initial = b'ABMCM7YZDABDstopABMCZDchildBI4ZD'
    edits = [(None, None, initial), ('child', child.replace('echo "C"', 'echo "X"'), initial.replace(b'C', b'X')),
             ('child', child, initial), (None, None, initial),
             ('base', base.replace('protected function __destruct() {echo "Z";}', ''), initial.replace(b'Z', b'')),
             ('base', base, initial)]
    revisions(Path(work), 'php', dict(base=base, child=child, main=main), edits,
              **(dict(rebuilt={1: ['child'], 2: ['child'], 3: [], 4: ['base', 'child', 'main'], 5: ['base', 'child', 'main']}, restart_before=(2, 5),
                      executable_prefix=memcheck_prefix(work)) if llvm else {}))
