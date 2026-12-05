"""Exact cleanup on construction, return and receiver invalidation."""
import os
import tempfile
from pathlib import Path
os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
from llvm_cleanup_loop import revisions, provider

provider = provider.replace("public function __destruct", """
    public function add(int $n):int { return $this->id+$n; }
    public function __destruct""") + """
class Pair {
    public ?Tag $first;
    public ?Tag $second;
    public function __construct(int $n) {
        $this->first=new Tag(1);
        $v=2/$n;
        $this->second=new Tag($v);
    }
    public function __destruct() { echo "P"; }
}
function forward_tag(Tag $a):Tag { return $a; }
function replace_tag(Tag &$a,int $n):int { $a=new Tag(9); return 4/$n; }
function consume(Tag $a,int $n):int { return $a->id+$n; }
"""
with tempfile.TemporaryDirectory() as scratch:
    helper = provider + r"""
function fail(string $suffix):void {
    $first=new Tag(1); $second=new Tag(2);
    throw new Exception("long-heap-backed-error:" . $suffix);
}
"""
    main = r'$outer=new Tag(3); fail("A\0B"); return 8;'
    revisions(Path(scratch), "php", dict(main=main,provider=helper), [
        (None,None,(1,b"D2D1D3",b"long-heap-backed-error:A\0B\n")),
        ("provider",helper.replace("long-heap-backed-error:", "edited:"),(1,b"D2D1D3",b"edited:A\0B\n")),
    ], rebuilt={1:["provider"]}, restart_before=(1,))

with tempfile.TemporaryDirectory() as scratch:
    start="$p=new Pair(1); return 8;"
    receiver="$a=forward_tag(new Tag(5)); echo $a->add(replace_tag($a,1)); return 8;"
    arg=receiver.replace("$a->add(", "consume($a,")
    error=lambda trace:(1,trace,b"division_by_zero\n")
    revisions(Path(scratch),"php", {"main":start,"provider":provider}, [
        (None,None,b"PD2D1"), ("main",start.replace("(1)","(0)"),error(b"D1")),
        ("main",receiver,b"D59D9"), ("main",receiver.replace(",1",",0"),error(b"D5D9")),
        ("main",arg,b"D59D9"), ("main",arg.replace(",1",",0"),error(b"D5D9")),
        ("main","$a ?Tag; echo consume($a,check(1)); return 8;",(1,b"",b"ownership_empty_access\n")),
        ("main","$a ?Tag; echo $a->add(check(1)); return 8;",(1,b"",b"ownership_empty_access\n"))],restart_before=(3,))

with tempfile.TemporaryDirectory() as scratch:
    helper=provider+"""
function transfer(unique<int> $p):unique<int> { return move($p); }
function watch(Tag $p):weak<Tag> { return weak($p); }
"""
    entry="""
$u unique<int> = make_unique(7);
$v unique<int> = transfer(move($u));
if (isset($u)) { return 1; }
$v->set(8); echo $v->get();
$s shared<int> = make_shared(3);
$w weak<int> = weak($s); $held shared<int>=lock($w);
$s=null; echo $held->get(); $held=null;
$expired shared<int>=lock($w); if (isset($expired)) { return 2; }
$a ?Tag=new Tag(4); $seen=watch($a); $saved ?Tag=lock($seen);
$a=null; echo $saved->id; $saved=null;
$gone ?Tag=lock($seen); if ($gone !== null) { return 3; }
return 8;
"""
    revisions(Path(scratch),"php",{"main":entry,"provider":helper},[
        (None,None,b"834D4"),
        ("main",entry.replace("return 8;","echo $u->get(); return 8;"),(1,b"834D4",b"ownership_empty_access\n")),
        ("main",entry.replace("return 8;","echo $gone->id; return 8;"),(1,b"834D4",b"ownership_empty_access\n"))])

with tempfile.TemporaryDirectory() as scratch:
    helper="""class Tag { public int $n=5;
        public function mix(int $first,int &$second,int $third=3):int {
            $second++; return $first*100+$second*10+$third;
        }
    }
    function check(int $n):int { echo "C"; return $n; }
    """
    main="$a=new Tag(); $n int=4; echo $a->mix(second:$n,first:check($n)); return 8;"
    revisions(Path(scratch),"php",dict(main=main,provider=helper),[(None,None,b"C453"),
              ("provider",helper.replace("third=3","third=7"),b"C457")],restart_before=(1,))
