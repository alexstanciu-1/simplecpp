"""Cross-file nullable field snapshots and binary payloads through native calls."""
from pathlib import Path
import tempfile
import os
import sys
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = r"""
struct Offer { public ?int $price; public ?string $code; public ?bool $open; public hash<string,string> $tags; }
class Row { public ?int $price; }
class Ledger { public vector<Row> $rows; }
struct Balance { public float $rate=2.5; public ?float $paid; }
function spread(int $whole):float {
    $value float=(float)$whole; $value++; return -$value+0.5;
}
function half(float $amount):float { return $amount / 2.0; }
function add_fee(float &$amount):void { $amount=$amount+1.25; }
function settle(Balance $balance):Balance {
    $balance->paid=half($balance->rate); $rate=$balance->rate; add_fee($rate); $balance->rate=$rate; return $balance;
}
function mark(const vector<Row> &$rows): string {
    $out string="";
    foreach ($rows as $item) { $item->price=8; $out .= (string)$item->price; }
    return $out;
}
function make_offer(): Offer {
    $o Offer; $o->tags["x"]="binary-tag"; $o->price=8; $o->code="long-allocated-code-A\0B"; $o->open=false; return $o;
}
function reset_offer(Offer $o): Offer { $o->tags["x"]="copy"; $o->price=null; $o->code=null; $o->open=null; return $o; }
function read_price(?int $price): int { if ($price === null) { return 1; } return $price; }
function active(bool $flag): string { if ($flag) { return "yes"; } return "no"; }
function label(?bool $flag): string {
    if ($flag === false) { return "F"; } if (true === $flag) { return "T"; } return "-";
}
function name(string $s): string { return $s; }
"""
entry = r"""
$base Balance; $revised=settle($base);
if ($base->paid !== null || $revised->paid === null || $base->rate !== 2.5 || $revised->rate !== 3.75) { return 7; }
if (spread(2) !== -2.5) { return 7; }
echo (string)$revised->paid;
$ledger=new Ledger(); $row=new Row(); $ledger->rows[]=$row;
echo mark($ledger->rows),read_price($row->price);
$o=make_offer(); $b=reset_offer($o);
if (!hash_contains($o->tags,"x") || hash_contains($o->tags,"none")) { return 7; }
if ($o->price !== $o->price || $o->open === $b->open || $o->code === $b->code || $b->price !== $b->price) { return 3; }
if ($b->code !== null || $b->open !== null) { return 2; }
echo (string)$o->price,$o->tags["x"],$b->tags["x"],read_price($b->price), name($o->code), active($o->open),label($o->open),label($b->open);
return read_price($o->price);
"""
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), "php", dict(main=entry, provider=provider), [
        (None,None,b"1.25888binary-tagcopy1long-allocated-code-A\0BnoF-"),
        ("provider",provider.replace("open=false","open=true"),b"1.25888binary-tagcopy1long-allocated-code-A\0ByesT-"),
        (None,None,b"1.25888binary-tagcopy1long-allocated-code-A\0ByesT-"),
    ], rebuilt={1:["provider"],2:[]}, restart_before=(1,))
