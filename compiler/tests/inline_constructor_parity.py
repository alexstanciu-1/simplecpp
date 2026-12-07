"""Member initialization, argument effects and partial construction on the native backends."""
from pathlib import Path
import tempfile
import os
import sys

fresh = "--llvm" in sys.argv
if fresh:
    from llvm_writable_revisions import memcheck_prefix, revisions
    os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
else:
    from collection_goal_native import revisions

target = r"""
class Stamp {
    public int $id;
    public function __construct(int $id) { $this->id=$id; echo "S",$id; }
    public function __destruct() { echo "D",$this->id; }
}
data struct Ticket {
    public ?Stamp $stamp;
    public string $text="field-default-is-heap-backed\0A";
    public function __construct(Stamp $owner, int $value=5) {
        $this->stamp=$owner;
        if ($this->text !== "field-default-is-heap-backed\0A") { throw new Exception("member initialization"); }
        echo "B",$value;
        if ($value === 0) { throw new Exception("body"); }
        $this->text="constructed-heap-backed\0B";
    }
}
function number(int $value):int {
    echo "N"; if ($value < 0) { throw new Exception("argument"); } return $value;
}
data class Envelope {
    public int $id;
    public function __construct(int $serial=7) { $this->id=$serial; }
}
function named_ticket():Ticket {
    $result Ticket={value:number(4),owner:new Stamp(2)};
    return $result;
}
function make_ticket(int $value):Ticket {
    $result Ticket(new Stamp(3),number($value)); return $result;
}
"""
entry = 'try { $t=make_ticket(4); echo $t->text; } catch (Exception $e) { echo "F"; } return 8;'
with tempfile.TemporaryDirectory() as work:
    options = dict(restart_before=(2,), rebuilt={1:["main"], 2:["main"], 3:["main"], 4:["main"]}) if fresh else {}
    if fresh:
        options["executable_prefix"] = memcheck_prefix(work)
    revisions(Path(work), "php", dict(main=entry, target=target), [
        (None, None, b"S3NB4constructed-heap-backed\0BD3"),
        ("main", entry.replace("(4)", "(0)"), b"S3NB0D3F"),
        ("main", entry.replace("(4)", "(-1)"), b"S3ND3F"),
        ("main", entry, b"S3NB4constructed-heap-backed\0BD3"),
        ("main", '$e Envelope={serial:9}; $t=named_ticket(); echo $e->id,$t->text; return 8;',
         b"NS2B49constructed-heap-backed\0BD2"),
    ], **options)
