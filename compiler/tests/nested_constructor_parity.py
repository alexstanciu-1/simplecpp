"""Embedded constructors run once in field order and unwind completed members in reverse."""
import os
from pathlib import Path
import sys
import tempfile

fresh = "--llvm" in sys.argv
if fresh:
    from llvm_writable_revisions import memcheck_prefix, revisions
    os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
else:
    from collection_goal_native import revisions

parts = r"""
class Stamp {
    public int $id;
    public function __construct(int $id) { $this->id=$id; echo "S",$id; }
    public function __destruct() { echo "D",$this->id; }
}
struct First {
    public ?Stamp $stamp;
    public function __construct(int $id=1) { $this->stamp=new Stamp($id); echo "A"; }
}
struct Second {
    public string $text="nested-field-with-heap-storage\0B";
    public ?Stamp $stamp;
    public function __construct() {
        $this->stamp=new Stamp(2);
        if ($this->text !== "nested-field-with-heap-storage\0B") { throw new Exception("field default"); }
        echo "B";
    }
}
"""
host = 'struct Bundle { public First $a; public Second $b; public function __construct() { echo "C"; } }'
entry = 'try { $bundle Bundle; $copy=$bundle; echo $copy->b->text; } catch (Exception $e) { echo "F"; } return 8;'
normal = b"S1AS2BCnested-field-with-heap-storage\0BD2D1"

with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), "php", dict(parts=parts, host=host, main=entry), [
        (None, None, normal),
        ("parts", parts.replace('echo "B";', 'echo "B"; throw new Exception("partial");'), b"S1AS2BD2D1F"),
        ("parts", parts.replace('int $id=1', 'int $id=7'), normal.replace(b"S1", b"S7").replace(b"D1", b"D7")),
        ("parts", parts.replace('int $id=1', 'int $id=9'), normal.replace(b"S1", b"S9").replace(b"D1", b"D9")),
        (None, None, normal.replace(b"S1", b"S9").replace(b"D1", b"D9")),
        ("main", '$rows vector<Bundle>=[]; foreach ($rows as $item) { echo "unexpected"; } return 8;', b""),
        ("main", '$bundle Bundle; $rows vector<Bundle>=[]; $rows[]=$bundle; foreach ($rows as $item) { echo $item->b->text; } return 8;',
         normal.replace(b"S1", b"S9").replace(b"D1", b"D9")),

    ], **(dict(restart_before=(2,), rebuilt={1:["parts"], 2:["host","parts"], 3:["host"], 4:[], 5:["main"], 6:["main"]}, executable_prefix=memcheck_prefix(work)) if fresh else {}))
