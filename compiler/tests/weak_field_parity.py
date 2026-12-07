"""Copy and expire weak record fields across a provider boundary."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

provider = """
class Tag {
    public int $id;
    public function __construct(int $id) {$this->id=$id;}
    public function __destruct() {echo "D",$this->id;}
}
struct Observer {public weak<Tag> $seen;}
function snapshot(Observer $value):Observer {return $value;}
function take_id(Tag $value):int {return $value->id;}
"""
main = """
$record Observer; if (!$record->seen->is_empty()) {return 1;}
$a ?Tag=new Tag(4); $record->seen=weak($a); $copy=snapshot($record);
$record->seen=weak(new Tag(6)); $via ?Tag=lock($copy->seen); echo take_id($via);
$a=null; echo $via->id; $via=null;
if ($copy->seen->is_empty() || $record->seen->is_empty()) {return 2;}
if (lock($copy->seen) !== null || lock($record->seen) !== null) {return 3;}
return 8;
"""
with tempfile.TemporaryDirectory() as work:
    edits = [(None, None, b'D644D4'), ('provider', provider.replace('return $value->id;', 'return $value->id+1;'), b'D654D4'),
             ('provider', provider, b'D644D4'), (None, None, b'D644D4')]
    revisions(Path(work), 'php', dict(main=main, provider=provider), edits,
              **(dict(rebuilt={1: ['provider'], 2: ['provider'], 3: []}, restart_before=(2,),
                      executable_prefix=memcheck_prefix(work)) if llvm else {}))
