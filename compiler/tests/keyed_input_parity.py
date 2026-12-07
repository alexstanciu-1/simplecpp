"""Scalar hash materialization, late duplicate checks, rollback and cross-file object reuse."""
from pathlib import Path
import sys
import tempfile

llvm = "--llvm" in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions, guard

helpers = r'''
function keyName(int $n):string { echo "K",$n; return "heap-backed-key-with-a-zero\0A"; }
function number(int $n):int { echo "V",$n; return $n; }
function fail():int { echo "X"; throw new Exception("bad input"); }
'''
main = r'''
$h hash<int,string>=["saved"=>42];
try { $h=["first"=>number(4),"second"=>fail(),"third"=>number(5)]; }
catch (Exception $e) { echo $e->get_message(),$h["saved"]; }
$text="a heap-backed value with NUL\0B";
$a hash<string,int>=[2=>$text];
$b hash<int,int>=[3=>number(6)];
$c hash<string,string>=["label"=>$text];
$text="edited";
echo $a[2],$b[3],$c["label"];
return 8;
'''
value = b"a heap-backed value with NUL\0B"
expected = b"V4Xbad input42V6" + value + b"6" + value
with tempfile.TemporaryDirectory() as work:
    duplicate = helpers + '$h hash<int,string>=[keyName(1)=>number(1),keyName(2)=>number(2),"last"=>number(3)]; return 8;'
    prefix = memcheck_prefix(work) if llvm else ()
    if llvm:
        case = Path(work) / "duplicate"
        case.mkdir()
        revisions(case, "php", {"main": duplicate}, [(None, None, (1, b"K1V1K2V2V3", b"duplicate_initializer_key\n"))], executable_prefix=prefix)
    else:
        guard(Path(work), "php", "duplicate", duplicate, "duplicate_initializer_key", expected_stdout=b"K1V1K2V2V3", exception_type="std::invalid_argument")
    revisions(Path(work), "php", {"inputs": helpers, "main": main}, [
        (None, None, expected),
        ("inputs", helpers.replace('echo "V"', 'echo "v"'), expected.replace(b"V", b"v")),
        ("inputs", helpers, expected),
        (None, None, expected),
    ], **({"restart_before": (2,), "rebuilt": {1: ["inputs"], 2: ["inputs"], 3: []},
           "executable_prefix": prefix} if llvm else {}))
