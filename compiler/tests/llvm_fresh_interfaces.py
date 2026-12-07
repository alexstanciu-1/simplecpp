"""Indirect calls use the selected allocation across argument effects and source edits."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
contract = """
interface Rate { public function charge(int $n): int; public function base(): int; }
function total(Rate $rate): int { return $rate->charge($rate->base()); }
"""
provider = """
class Standard implements Rate {
    public int $price=3;
    #[\\Override] public function base(): int { return $this->price; }
    #[\\Override] public function charge(int $n): int { return $n+1; }
}
class Premium implements Rate {
    #[\\Override] public function base(): int { return 7; }
    #[\\Override] public function charge(int $n): int { return $n*2; }
}
function replace_rate(Rate &$slot, int $n): int { $slot=new Premium(); return 4/$n; }
function select_rate(int $n): Rate {
    if ($n===1) { return new Standard(); } return new Premium();
}
"""
entry = """
$a=select_rate(1); $b=select_rate(2); echo total($a),",",total($b); return 8;
"""
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), "php", dict(main=entry, provider=provider, contract=contract), [
        (None,None,b"4,14"),
        ("provider",provider.replace("$n*2","$n*3"),b"4,21"),
        (None,None,b"4,21"),
        ("main", "$a=select_rate(1); echo $a->charge(replace_rate($a,1)), total($a); return 8;", b"521"),
        ("main", "$a=select_rate(1); echo $a->charge(replace_rate($a,0)); return 8;", (1,b"",b"division_by_zero\n")),
        ("main", "struct Choice { public ?Rate $policy; } $c Choice; if ($c->policy !== null) { return 1; } $c->policy=new Standard(); $copy=$c; $c->policy=null; if ($copy->policy === null || $c->policy !== null) { return 7; } echo total($copy->policy); return 8;", b"4"),
    ], rebuilt={1:["provider"],2:[],3:["main"],4:["main"]}, restart_before=(1,))
