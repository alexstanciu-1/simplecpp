"""Native integers and binary strings through collection construction, calls and element operations."""
from pathlib import Path
import tempfile
import os
import sys
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = r"""
function clear_amounts(vector<int> &$xs):int { $xs=[]; echo "cleared"; return 5; }
function replace_amounts(vector<int> &$xs):int { $xs=[99,2]; return 5; }

function offer_names(): vector<string> { $a vector<string> = ["north", "south"]; return $a; }
function rename_offer(vector<string> $a): vector<string> { $a[0] = "A\0B"; $a[] = "west"; return $a; }
"""
entry = r"""
$a = offer_names(); $b = rename_offer($a);
echo $a[0], $b[0], $b[count($b)-1], count(cli_arguments());
$amounts vector<int>=[3]; $amounts[0] += replace_amounts($amounts);
if ($amounts[0] !== 8 || $amounts[1] !== 2) { return 7; }
$codes vector<int> = [2,3]; $codes[] = 5; return $codes[1]+$codes[2];
"""
with tempfile.TemporaryDirectory() as temp:
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [
        (None, None, b"northA\0Bwest1"),
        ("provider", provider.replace("west", "east"), b"northA\0Beast1"),
        (None, None, b"northA\0Beast1"),
        ("main", entry.replace("$amounts[0] += replace_amounts($amounts);", "$amounts[0] += clear_amounts($amounts);"),
         (1,b"northA\0Beast1cleared",b"sequence_index_out_of_range\n")),
    ], support_sources={"module.json": '{"entry":"main.phs","general_api":true}'}, restart_before=(1,), rebuilt={1: ["provider"], 2: [], 3: ["main"]})

with tempfile.TemporaryDirectory() as temp:
    entry = r"""
$a vector<string> = ["x","y","z"];
foreach ($a as $k => $word) {
    if ($k === 0) { $a[]="late"; continue; }
    echo $k,$word;
    if ($word === "z") { break; }
}
foreach (offer_names() as $name) { echo $name; }
return 8;
"""
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [(None,None,b"1y2znorthsouth")])

with tempfile.TemporaryDirectory() as temp:
    provider = r"""
struct Room { public string $code; public int $price; }
function rooms(): vector<Room> {
    $items vector<Room> = []; $room Room; $room->code = "large-record-value-in-vector\0Z";
    $i int=0; while($i<10) { $room->price=$i; $items[]=$room; $i++; }
    return $items;
}
function change(vector<Room> $items): vector<Room> {
    $r=$items[2]; $r->price=8; $items[2]=$r; return $items;
}
"""
    entry = r"""
$a=rooms(); $b=change($a); $r=$a[2]; echo $r->price;
foreach($b as $key=>$room) { if($key===2) { echo $room->code; return $room->price; } }
return 1;
"""
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [(None,None,b"2large-record-value-in-vector\0Z")])

with tempfile.TemporaryDirectory() as temp:
    provider = r"""
struct Stay { public string $roomCode = "initial"; public int $nights = 2; }
struct Reservation { public Stay $stay; }
function update(hash<Reservation,string> $book): hash<Reservation,string> {
    $b=$book["R\0one"]; $b->stay->roomCode="long-enough-for-a-different-heap-value";
    $book["R\0one"]=$b; return $book;
}
"""
    entry = r"""
$book hash<Reservation,string> =[]; $b Reservation; $book["R\0one"]=$b;
$i int=0; while($i<10) { $s=(string)$i; $book[$s]=$b; $i++; }
$copy=update($book); $old=$book["R\0one"]; $new=$copy["R\0one"];
echo $old->stay->roomCode,$new->stay->roomCode; return 8;
"""
    expected = b"initiallong-enough-for-a-different-heap-value"
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [
        (None,None,expected),
        ("main", entry.replace('return 8;', '$bad=$book["missing"]; return 8;'), (1,expected,b"hash_missing_key\n")),
    ], rebuilt={1:["main"]})
