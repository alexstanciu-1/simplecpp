"""Named data fields, source-order capture and ownership through partial construction."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = r"""
struct Line {
    public int $units=2;
    public string $description;
    public function extend(int $count=3):int { $this->units += $count; return $this->units; }
}
function change_copy(Line $line):int { return $line->extend(count:7); }
data class Desk { public string $name="open"; public int $rooms=5; }
class Tag {
    public int $id;
    public function __construct(int $id) { $this->id=$id; echo "T",$id; }
    public function __destruct() { echo "D",$this->id; }
}
data struct Part { public Tag $tag; public string $text="default-long-text"; }
data class Order { public Part $part; public int $id=5; }
function make_id(int $d):int { echo "I"; return 8/$d; }
function make_order(int $d):Order {
    $part Part={tag:new Tag(3)};
    $o Order={id:make_id($d),part:$part}; return $o;
}
"""
entry=r"""
$line Line; $line->description="retained-binary-description\0A";
if (change_copy($line) !== 9 || $line->units !== 2 || $line->extend() !== 5 || $line->units !== 5
    || $line->description !== "retained-binary-description\0A") { return 7; }
$desk=new Desk(); $other Desk={name:"closed",rooms:3};
if ($desk->rooms !== 5 || $other->rooms !== 3 || $desk->name !== "open" || $other->name !== "closed") { return 7; }
$desks hash<Desk,string>=[]; $maybe ?Desk=$desk; $desks["A"]=$maybe; $saved=$desks;
$desks["A"]=$other; $saved["A"]->rooms=7;
if ($desks["A"] !== $other || $saved["A"] !== $desk || $desk->rooms !== 7) { return 7; }
$byPosition hash<Desk,int>=[]; $byPosition[-2]=$desk; $byPosition[8]=$other;
$snapshot=$byPosition; $byPosition[-2]=$other; $byPosition->remove(8);
if (!hash_contains($snapshot,8) || hash_contains($byPosition,8) || $snapshot[-2] !== $desk) { return 7; }
foreach ($byPosition as $k => $v) { if ($k !== -2 || $v !== $other) { return 7; } }
$flags hash<bool,int>=[]; $flags[-7]=false; $flags[0]=true;
if (!hash_contains($flags,-7) || $flags[-7] || !$flags[0] || hash_contains($flags,7)) { return 7; }
$attempts hash<int,string>=[]; $attempts["A"]=-48; if ($attempts["A"] !== -48) { return 7; }
$seen hash<bool,string>=[]; $seen["A"]=false; $prior=$seen; $seen["A"]=true;
if (!hash_contains($prior,"A") || $prior["A"] || !$seen["A"]) { return 7; }
$o=make_order(1); echo $o->part->text,$o->id; return 8;
"""
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), "php", dict(main=entry,provider=provider), [
        (None,None,b"T3Idefault-long-text8D3"),
        ("main",entry.replace("(1)","(0)"),(1,b"T3ID3",b"division_by_zero\n")),
        ("main",entry,b"T3Idefault-long-text8D3"),
        ("provider",provider.replace("default-long-text","changed"),b"T3Ichanged8D3"),
    ], rebuilt={1:["main"],2:["main"]}, restart_before=(1,))
