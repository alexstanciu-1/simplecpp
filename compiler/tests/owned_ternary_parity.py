"""Cross-unit conditional values retain identity, copy local collections and keep fresh capacity."""
from pathlib import Path
import sys
import tempfile

llvm = "--llvm" in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

api = r'''class Item {
    public int $n;
    public function __construct(int $n) { $this->n=$n; }
    public function __destruct() { echo "D",$this->n; }
}
struct Ticket { public string $code; }
function make_buffer():vector<int> {
    echo "V"; $v vector<int>=[8]; $v->reserve(12); return $v;
}
function choose_buffer(bool $local):vector<int> {
    $v vector<int>=[1,2]; $v->reserve(9); return $local ? $v : make_buffer();
}
function observed():vector<int> {
    $v vector<int>=[3]; $v->reserve(9);
    try { return $v; } finally { echo "P",$v->capacity(); $v->clear(); }
}
function borrowed(vector<int> &$v):vector<int> { return $v; }
function choose_item(bool $local, Item $original):Item {
    return $local ? $original : new Item(4);
}
function choose_ticket(bool $local, Ticket $original):Ticket {
    $other Ticket; $other->code="other"; return $local ? $original : $other;
}
function fail():Item { echo "F"; throw new Exception("stop"); }
function maybe_fail(bool $ok):Item { return $ok ? new Item(6) : fail(); }
function observed_item(?Item $input):?Item { echo "L"; return $input; }
function fallback_item(bool $ok):?Item { if ($ok) { return new Item(9); } return fail(); }
function choose_present(?Item $input):?Item { return observed_item($input) ?? fallback_item(false); }
function choose_short(?Item $input):?Item { return observed_item($input) ?: fallback_item(true); }
function backup():nullable<int> { echo "B"; return 17; }
'''
main = r'''$a=choose_buffer(true); $b=choose_buffer(false); echo $a->capacity(),":",$b->capacity();
$p=observed(); $ref=borrowed($p); $p[0]=5; echo $p->capacity(),$ref[0],$p[0];
{ $item=new Item(3); $same=choose_item(true,$item); $other=choose_item(false,$item);
  $same->n=7; echo $item->n,$other->n; }
$t Ticket; $t->code="ticket-with-a-heap-backed-string\0Z";
$x=choose_ticket(true,$t); $y=choose_ticket(false,$t); $t->code="new"; echo $x->code,$y->code;
{ $ok=maybe_fail(true); }
try { $bad=maybe_fail(false); } catch (Exception $e) { echo $e->get_message(); }
{ $original=new Item(1); $same=choose_present($original); $same->n=2; echo $original->n;
  $chosen=choose_short(null); echo $chosen->n; }
try { $bad=choose_present(null); } catch (Exception $e) { echo $e->get_message(); }
$number nullable<int>=0; echo "[",$number ?? backup(),"]";
$number=null; $saved=$number ?? backup(); $number=9; echo $saved;
return 8;'''
expected = b"V2:12P913574D4D7ticket-with-a-heap-backed-string\0ZotherD6FstopL2L9D9D2LFstop"
expected += b"[0]B17"
with tempfile.TemporaryDirectory() as work:
    prefix = memcheck_prefix(work) if llvm else ()
    absent = 'class Mark { public function __destruct(){echo "D";} } function bad():int {$g=new Mark();$a nullable<int>=null;$b nullable<int>=null;return $a ?? $b;} echo bad();return 8;'
    error = "coalesce_selected_branch_has_no_usable_value_domain"
    if llvm:
        failure = Path(work) / "failure"
        failure.mkdir()
        revisions(failure, "php", {"main":absent}, [(None,None,(1,b"D",(error+"\n").encode()))], executable_prefix=prefix)
    else:
        from collection_goal_native import guard
        guard(Path(work), "php", "absent", absent, error, expected_stdout=b"D")
    revisions(Path(work), "php", {"api":api,"main":main}, [
        (None,None,expected),
        ("api",api.replace("reserve(12)", "reserve(15)"),expected.replace(b":12",b":15")),
        ("api",api,expected),
        (None,None,expected),
    ], **({"restart_before": (2,), "rebuilt": {1:["api"], 2:["api"], 3:[]}, "executable_prefix":prefix} if llvm else {}))
