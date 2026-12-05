"""An address-taken local must observe mutation while its left operand stays a snapshot."""
from pathlib import Path
import sys
import tempfile

from llvm_writable_revisions import revisions

sys.argv[1:1] = ["--llvm", "all"]
provider = """
function bump(int &$n): int { $n++; return $n; }
function bonus(): int { return 5; }
function &pick(int &$n): int { return $n; }
"""
entry = """
$i int = 0;
$n int = 0;
$sum int = 0;
while ($i < 8) {
    $i++;
    if ($i === 2) { continue; }
    if ($i === 5) { break; }
    $sum = $sum + ($n + bump($n));
    $j int = 0;
    while ($j < 2) {
        $sum = $sum + bonus();
        $j++;
    }
}
if ($i < 0 && bump($n) > 0) { return 2; }
if (pick($n) + 1 !== 4) { return 3; }
echo $i, " ", $n, " ", $sum;
return 8;
"""
sources = {"main":entry, "provider":provider}
with tempfile.TemporaryDirectory() as scratch:
    work = Path(scratch)
    revisions(work,"php",sources,[
        (None,None,b"5 3 39"),
        ("provider",provider.replace("return 5","return 6"),b"5 3 45"),
        ("provider",None,None),
        ("provider",provider,b"5 3 39"),
        (None,None,b"5 3 39"),
    ],restart_before=(1,),rebuilt={1:["provider"],3:["provider"],4:[]})
