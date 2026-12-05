"""Keep the first cleanup, including staged operands and partially completed iterations."""
from pathlib import Path
import os
import sys
import tempfile

from llvm_writable_revisions import revisions

provider = """
class Tag {
    public int $id;
    public function __construct(int $id) { $this->id=$id; }
    public function __destruct() { echo "D",$this->id; }
}
function read_tag(Tag $tag):int { echo "R",$tag->id; return $tag->id; }
function check(int $n):int { echo "C",$n; return $n; }
"""
main = """
$outer=new Tag(9);
$i int=0; $sum int=0;
while ($i < 3) {
    $i++;
    $a=new Tag($i);
    $b=new Tag(4);
    $sum=$sum+read_tag(new Tag(5));
    $sum=$sum+check($i);
    if ($i === 1) { continue; }
    if ($i === 2) { break; }
}
echo "S",$sum;
return 8;
"""
failure = provider.replace("return $n;", "if ($n === 2) { $zero int=0; return $n / $zero; } return $n;")
success = b"R5D5C1D4D1R5D5C2D4D2S13D9"
error = (1,b"R5D5C1D4D1R5D5C2D4D2D9",b"division_by_zero\n")
staged = provider.replace("return $tag->id;", "$zero int=0; return $tag->id / $zero;")
staged_error = (1,b"R5D5D4D1D9",b"division_by_zero\n")
if __name__ == "__main__":
    os.environ.setdefault("SCPP_LLVM_CLEANUP", "both")
    sys.argv[1:1] = ["--llvm", "all"]
    with tempfile.TemporaryDirectory() as scratch:
        revisions(Path(scratch),"php",{"main":main,"provider":provider},
                  [(None,None,success),("provider",failure,error),("provider",staged,staged_error),
                   ("provider",provider,success),(None,None,success)],
                  restart_before=(2,),rebuilt={1:["provider"],2:["provider"],3:["provider"],4:[]})
