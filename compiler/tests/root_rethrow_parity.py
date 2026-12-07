"""Nested handlers keep their original exception across rebinding and return."""
from pathlib import Path
import tempfile
import sys

llvm = "--llvm" in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions

api = r'''class Tag {
    public int $n;
    public function __construct(int $n) { $this->n=$n; }
    public function __destruct() { echo "D",$this->n; }
}
function relay(int $mode):int {
    try { throw new Exception("original-error-with-NUL\0A"); }
    catch (Exception $outer) {
        $scope=new Tag(1);
        $outer=new Exception("replacement");
        try {
            try { throw new Exception("inner"); }
            catch (Exception $inner) { $inner=new Exception("ignored"); throw; }
        } catch (Exception $observed) { echo $observed->get_message(); }
        if ($mode===0) { return 7; }
        if ($mode===1) { throw $outer; }
        throw;
    }
}
class OtherFailure extends Exception {}
class Failure extends Exception {
    public int $code = 17;
    public function __destruct() { echo "F"; }
}
function make_error():Exception {
    $local=new Failure();
    return $local;
}
'''
main = '''echo relay(0);
try { relay(1); } catch (Exception $e) { echo $e->get_message(); }
try { relay(2); } catch (Exception $e) { echo $e->get_line(),$e->get_message(); }
try { throw make_error(); } catch (Exception $e) { echo $e->get_message(),$e->get_line(); }
try {
    try { throw make_error(); } catch (OtherFailure $wrong) { echo "wrong"; }
} catch (OtherFailure $wrong) { echo "wrong"; }
  catch (Failure $hit) { echo $hit->code,$hit->get_message(); }
  catch (Exception $root) { echo "wrong"; }
try { throw new Exception("native-root"); }
catch (Failure $wrong) { echo "wrong"; }
catch (Exception $root) { echo $root->get_message(); }
return 8;'''
expected = b"innerD17innerD1replacementinnerD17original-error-with-NUL\0A"
expected += b"Exception" + str(api.splitlines().index("    $local=new Failure();") + 1).encode() + b"F17ExceptionFnative-root"
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), "php", {"api":api,"main":main}, [
        (None,None,expected),
        ("api", api.replace("original-error","changed-error"), expected.replace(b"original-error",b"changed-error")),
        ("api", api, expected),
        (None,None,expected),
    ], **({"restart_before": (2,), "rebuilt": {1:["api"], 2:["api"], 3:[]}, "executable_prefix":memcheck_prefix(work)} if llvm else {}))

empty_receiver = 'class Failure extends Exception {} $e ?Failure; echo $e->get_line(); return 8;'
with tempfile.TemporaryDirectory() as work:
    if llvm:
        revisions(Path(work), "php", {"main":empty_receiver}, [(None,None,(1,b"",b"ownership_empty_access\n"))])
    else:
        from collection_goal_native import guard
        guard(Path(work), "php", "empty-receiver", empty_receiver, "ownership_empty_access")
