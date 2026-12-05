"""Collection field lifetimes, checked mutations and cross-file value copies."""
from pathlib import Path
import tempfile
import os
import sys
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
with tempfile.TemporaryDirectory() as temp:
    provider = r"""
struct Itinerary { public vector<string> $nights; }
function extend(Itinerary $trip): Itinerary {
    $trip->nights[]="second"; return $trip;
}
"""
    entry = r"""
$a Itinerary; $a->nights[]="first"; $b=extend($a);
echo count($a->nights),$a->nights[0],count($b->nights),$b->nights[1]; return 8;
"""
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [(None,None,b"1first2second")])

with tempfile.TemporaryDirectory() as temp:
    provider = r"""
struct Room { public string $name="west"; }
class Ledger { public hash<Room,string> $rooms; }
function populate(Ledger $book): void { $room Room; $book->rooms["key"]=$room; }
"""
    entry = r"""
$book=new Ledger(); populate($book);
if ($book->rooms->has("key")) { $room=$book->rooms["key"]; echo $room->name; }
foreach ($book->rooms as $code=>$r) {
    echo $code,$r->name; $book->rooms["later"]=$r; $r->name="changed";
}
foreach ($book->rooms as $r) { echo $r->name; }
if ($book->rooms->remove("key")) { echo "removed"; }
if ($book->rooms->has("key")) { return 1; }
return 8;
"""
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [(None,None,b"westkeywestwestwestremoved")])

with tempfile.TemporaryDirectory() as temp:
    provider = r"""
class Calendar { public hash<int,int> $rooms; }
function update(Calendar $c): void { $c->rooms[41]--; $c->rooms[42]++; }
"""
    entry = r"""
$c=new Calendar(); $c->rooms[-5]=3; $c->rooms[41]=9; $c->rooms[42]=2; update($c);
$c->rooms->remove(-5);
foreach ($c->rooms as $night=>$rooms) { echo $night,"=", $rooms,";"; }
if ($c->rooms->has(-5)) { return 1; } return $c->rooms[41];
"""
    expected = b"41=8;42=3;"
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [
        (None,None,expected),
        ("main",entry.replace("return $c->rooms[41];","$c->rooms[99]++; return 8;"),(1,expected,b"hash_missing_key\n")),
    ], rebuilt={1:["main"]})
