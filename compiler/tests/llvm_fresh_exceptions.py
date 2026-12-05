"""Root language exception identity, creation site and cross-frame cleanup."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = """class Tag {
    public int $id;
    public function __construct(int $id) { $this->id=$id; }
    public function __destruct() { echo "D",$this->id; }
}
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
    helper = """class Saved { public Exception $failure; }
function make_error(string $suffix): Exception {
    return Exception::make("binary:" . $suffix);
}
function raise_saved(Exception $error):void { throw $error; }
"""
    main = r'''$box=new Saved(); $box->failure=make_error("A\0B");
$error=$box->failure; $box->failure=new Exception("other");
echo $error->get_line(),$error->get_message();
raise_saved($error); return 8;'''
    revisions(Path(scratch), "php", dict(main=main,provider=helper), [
        (None,None,(1,b"3binary:A\0B",b"binary:A\0B\n")),
        ("provider","\n"+helper,(1,b"4binary:A\0B",b"binary:A\0B\n")),
    ], rebuilt={1:["provider"]}, restart_before=(1,))
