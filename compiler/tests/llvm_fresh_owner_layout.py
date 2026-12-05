"""An opaque forwarding unit must survive edits to the owner's payload."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions
sys.path.insert(0,str(Path(__file__).resolve().parents[2]/"tests/on_demand/llvm_patterns/02_bookings"))
from fixture import fixture

sys.argv[1:1]=["--llvm","all"]
os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
for variant in ("reuse","cycle"):
    with tempfile.TemporaryDirectory() as scratch:
        revisions(Path(scratch),"php",fixture(variant),[(None,None,b"")])
with tempfile.TemporaryDirectory() as scratch:
    original="class Item { public int $n=8; } function create_item():Item { return new Item(); }"
    changed=original.replace("public int", "public int $prefix=42; public int")
    sources=dict(main="$p=relay(create_item()); return $p->n;",
                 relay="function relay(Item $item):Item { return $item; }", provider=original)
    revisions(Path(scratch),"php",sources,[(None,None,b""),("provider",changed,b""),
              ("provider",original,b""),(None,None,b"")],restart_before=(2,),
              rebuilt={1:["main","provider"],2:["main","provider"],3:[]})

# The caller owns independent aggregate slots, each retaining the same original payload.
with tempfile.TemporaryDirectory() as scratch:
    rules="""
class Tag {
    public int $n=2;
    public function __destruct() { echo $this->n; }
}
struct Packet { public ?Tag $tag; public int $n=1; public int $m=8; }
function revise_packet(Packet $p):Packet {
    $p->tag=new Tag();
    $p->n=3;
    return $p;
}
"""
    main="""
$p Packet; $t=new Tag(); $t->n=4; $p->tag=$t;
$q=revise_packet($p);
echo $p->n,$q->n;
return $p->m;
"""
    revisions(Path(scratch),"php",dict(main=main,rules=rules),[(None,None,b"1324"),
        ("rules",rules.replace("return $p;", "$zero int=0; $p->n=1/$zero; return $p;"),
         (1,b"24",b"division_by_zero\n"))],rebuilt={1:["rules"]})

with tempfile.TemporaryDirectory() as scratch:
    bare="class Flag { public int $n=8; }"
    observed=bare.replace("}",'public function __destruct() { echo "D"; } }')
    revisions(Path(scratch),"php",dict(main="$p=new Flag(); return $p->n;",provider=bare),
              [(None,None,b""),("provider",observed,b"D"),("provider",bare,b"")],restart_before=(2,))
