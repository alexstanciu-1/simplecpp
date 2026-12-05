"""Pattern 2. Change the quote ABI from direct to indirect without rebuilding the opaque entry."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions

sys.path.insert(0,str(Path(__file__).resolve().parents[2]/"tests/on_demand/llvm_patterns/02_bookings"))
from fixture import fixture

os.environ.setdefault("SCPP_LLVM_VERIFY_PLAN","1")
os.environ["SCPP_LLVM_BACKEND"]="fresh"
sys.argv[1:1]=["--llvm","all"]
with tempfile.TemporaryDirectory() as scratch:
    revisions(Path(scratch),"php",fixture(False),[(None,None,b"")])
sources=fixture(True)
rules=sources["rules"]
layout=rules.replace("struct Quote {","struct Quote { public int $revision=17;")
with tempfile.TemporaryDirectory() as scratch:
    revisions(Path(scratch),"php",sources,[(None,None,b""),("rules",layout,b""),
              ("rules",rules,b""),(None,None,b"")],restart_before=(2,),
              rebuilt={1:["booking","rules"],2:["booking","rules"],3:[]})

with tempfile.TemporaryDirectory() as scratch:
    provider = r"""
struct Stay { public string $code="long-enough-for-heap-storage\0X"; public int $nights=2; }
struct Price { public int $room = 3; }
struct Booking { public Stay $stay; public Price $price; }
function make_booking(): Booking { $b Booking; return $b; }
function revise(Booking $b): Booking { $b->stay->code="new"; $b->price->room=6; return $b; }
"""
    entry = r"""
$b = make_booking(); $copy=revise($b); $p=new Booking();
$p->stay=$b->stay; $copy->stay=$p->stay; echo $b->stay->code,$copy->stay->code;
return $copy->price->room+$p->stay->nights;
"""
    parts = b"long-enough-for-heap-storage\0X" * 2
    revisions(Path(scratch), "php", dict(provider=provider, main=entry), [(None,None,parts)])

if os.environ.get("SCPP_BOOKING_MATRIX"):
    order=rules.replace("public int $price = 0; public int $quantity = 1;",
                        "public int $quantity = 1; public int $price = 0;")
    with tempfile.TemporaryDirectory() as scratch:
        revisions(Path(scratch),"php",sources,[(None,None,b""),("rules",order,b""),("rules",rules,b"")],
                  restart_before=(2,),rebuilt={1:["booking","rules"],2:["booking","rules"]})
    # The provider also mutates its indirect by-value input. The caller's copy must survive.
    provider = """
struct Triple { public int $a=1; public int $b=2; public int $c=3; }
function make_triple():Triple { $t Triple; return $t; }
function alter(Triple $t):Triple { $t->a=7; return $t; }
"""
    for flavor,entry in {
        "php":"$p=make_triple(); $q=alter($p); return $p->a+$q->a+0;",
        "cpp":"auto p=make_triple(); auto q=alter(p); return p->a+q->a+0;",
        "js":"let p=make_triple(); let q=alter(p); return p.a+q.a+0;",
        "py":"p: Triple = make_triple()\nq: Triple = alter(p)\nreturn p.a+q.a+0\n",
    }.items():
        with tempfile.TemporaryDirectory() as folder:
            runs=[]
            for variant in ("edited","fresh"):
                work=Path(folder)/variant
                work.mkdir()
                edits=[(None,None,b"")]
                if variant=="edited":
                    edits += [("main",entry.replace("+0","+1"),(9,b"",b"")),
                              ("main",entry.replace("alter(","missing("),None),
                              ("main",entry,b""),(None,None,b"")]
                revisions(work,flavor,{"main":entry},edits,support_sources={"provider.phs":provider},
                          restart_before=(3,) if variant=="edited" else (),
                          rebuilt={1:["main"],3:["main"],4:[]})
                runs.append(sorted(p.read_bytes() for p in (work/(flavor+"-ir")).glob("*.ll")))
            assert runs[0]==runs[1]
