"""Ordered record snapshots, shared identity and cleanup on hash construction failures."""
from pathlib import Path
import tempfile
import sys

llvm = "--llvm" in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions, guard

model = r'''
struct Part { public int $n; public string $text="a heap backed string with NUL\0B"; }
class Box { public Part $part; }
function change(Box $box):Part { $box->part->n=9; return $box->part; }
class Item {
    public int $id;
    public function __construct(int $id) { $this->id=$id; echo "C",$id; }
    public function __destruct() { echo "D",$this->id; }
}
class Catalog { public vector<Part> $rows; }
function replace(Catalog &$catalog):int { $catalog=new Catalog(); return 8; }
function fail():Item { echo "X"; throw new Exception("incomplete"); }
function keyName():string { echo "K"; return "long duplicate key containing\0a zero"; }
'''
main = r'''
$box=new Box();
$box->part->n=1;
$parts hash<Part,int>=[1=>$box->part,2=>change($box)];
echo $parts[1]->n,$parts[2]->n,$parts[1]->text;
$item=new Item(4);
$items hash<?Item,string>=["item"=>$item,"empty"=>null];
$item->id=5;
echo $items["item"]->id;
try { $items=["first"=>new Item(1),"second"=>new Item(2),"missing"=>fail()]; }
catch(Exception $e) { echo $e->get_message(),$items["item"]->id; }
$parts->reserve(12); echo $parts[1]->n; $parts->clear(); echo count($parts);
$rows vector<Part>=[$box->part];
$rows->reserve(9); echo $rows->capacity();
$rows->compact(4); echo $rows->capacity(),$rows[0]->n;
$rows->clear(); echo $rows->capacity(),count($rows);
$rows->compact(); echo $rows->capacity();
$catalog=new Catalog(); $original=$catalog;
$catalog->rows->reserve(replace($catalog));
echo $original->rows->capacity(),$catalog->rows->capacity();
return 8;
'''
expected = b"19a heap backed string with NUL\0BC45C1C2XD2D1incomplete51094940080D5"
duplicate = model + '$items hash<Item,string>=[keyName()=>new Item(1),keyName()=>new Item(2),"last"=>new Item(3)];return 8;'
with tempfile.TemporaryDirectory() as work:
    prefix = memcheck_prefix(work) if llvm else ()
    case = Path(work) / "duplicate"
    if llvm:
        case.mkdir()
        revisions(case, "php", {"main": duplicate}, [(None, None, (1, b"KC1KC2C3D1D3D2", b"duplicate_initializer_key\n"))], executable_prefix=prefix)
    else:
        guard(Path(work), "php", "duplicate", duplicate, "duplicate_initializer_key", expected_stdout=b"KC1KC2C3D1D3D2", exception_type="std::invalid_argument")
    revisions(Path(work), "php", {"model": model, "main": main}, [
        (None, None, expected),
        ("model", model.replace("->n=9", "->n=7"), expected.replace(b"19", b"17").replace(b"949400", b"947400")),
        ("model", model, expected),
        (None, None, expected),
    ], **({"restart_before": (2,), "rebuilt": {1: ["model"], 2: ["model"], 3: []}, "executable_prefix": prefix} if llvm else {}))
