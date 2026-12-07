"""Keep the base layout, owner identity and private fields across source units."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

base = """
class Base {
    public string $label="base";
    private int $id=4;
    public function base_id():int {return $this->id;}
}
"""
child = """
class Middle extends Base {public int $rooms=8;}
class Child extends Middle {
    private int $id=7;
    public function child_id():int {return $this->id;}
    public function __destruct() {echo "D",$this->id;}
}
function widen(Child $value):Base {return $value;}
"""
main = """
$c=new Child(); $b=widen($c);
echo $c->label,$c->base_id(),$c->rooms,$c->child_id();
$c->label="edited"; echo $b->label;
if ($c !== $b) {return 1;} return 8;
"""
with tempfile.TemporaryDirectory() as work:
    initial = b'base487editedD7'
    changed = base.replace('public string', 'public int $before=2; public string').replace('="base"', '="next"')
    edits = [(None, None, initial), ('base', changed, b'next487editedD7'), ('base', base, initial), (None, None, initial)]
    revisions(Path(work), 'php', dict(base=base, child=child, main=main), edits,
              **(dict(rebuilt={1: ['base', 'child', 'main'], 2: ['base', 'child', 'main'], 3: []}, restart_before=(2,), executable_prefix=memcheck_prefix(work)) if llvm else {}))
