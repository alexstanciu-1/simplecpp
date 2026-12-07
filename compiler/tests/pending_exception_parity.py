"""Finalizer entry, exception replacement and root/native matching in nested regions."""
from pathlib import Path
import tempfile
import sys

llvm = "--llvm" in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions, guard

api = r'''class Tag {
    public int $n;
    public function __construct(int $n) { $this->n=$n; }
    public function __destruct() { echo "D",$this->n; }
}
function once(int $mode):void {
    try {
        try {
            $inside=new Tag(1);
            if ($mode===1) { throw new Exception("old"); }
            if ($mode>=2) { echo 7/($mode-$mode); }
            echo "N";
        } catch (Exception $e) { echo "C"; throw; }
        finally {
            $insideFinal=new Tag(2);
            echo "I";
            if ($mode===3) { throw new Exception("new"); }
        }
    } finally { echo "O"; }
}
function pending(bool $fail):hash<Tag,string> {
    $items hash<Tag,string>=["key"=>new Tag(4)];
    try {
        try { return $items; }
        finally { $items->clear(); echo "A"; }
    } finally { echo "B"; if ($fail) { throw new Exception("replaced"); } }
}
function transfers():void {
    $i=0;
    while ($i<3) {
        $i++;
        try {
            while (true) { break; }
            if ($i===1) { continue; }
            break;
        } finally { echo $i; }
    }
}
'''
entry = '''once(0);
try { once(1); } catch (Exception $e) { echo $e->get_message(); }
try { once(3); } catch (Exception $e) { echo $e->get_message(); }
{ $h=pending(false); echo $h["key"]->n; }
try { $discard=pending(true); } catch (Exception $e) { echo $e->get_message(); }
transfers(); return 8;'''
expected = b"ND1ID2OD1CID2OoldD1ID2OnewAB4D4ABD4replaced12"
with tempfile.TemporaryDirectory() as work:
    prefix = memcheck_prefix(work) if llvm else ()
    native = api + 'once(2); return 8;'
    if llvm:
        case = Path(work) / "native"
        case.mkdir()
        revisions(case, "php", {"main":native}, [(None,None,(1,b"D1ID2O",b"division_by_zero\n"))], executable_prefix=prefix)
    else:
        guard(Path(work), "php", "native", native, "division_by_zero", expected_stdout=b"D1ID2O")
    revisions(Path(work), "php", {"api":api,"main":entry}, [
        (None,None,expected),
        ("api",api.replace('echo "I"', 'echo "i"'),expected.replace(b"I",b"i")),
        ("api",api,expected),
        (None,None,expected),
    ], **({"restart_before": (2,), "rebuilt": {1:["api"], 2:["api"], 3:[]}, "executable_prefix":prefix} if llvm else {}))
