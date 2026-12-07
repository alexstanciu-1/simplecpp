"""Exercise adjacent uint32 fields, alignment of a string, and checked call transport."""
import os
from pathlib import Path
import sys
import tempfile
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh", SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1] = ["--llvm", "all"]
provider = """
struct Item { public uint32 $a=1; public uint32 $b=2; public uint32 $c=3; public string $text; public uint32 $d=4; }
function truncated(float $amount):int { return (int)$amount; }
function calendar_year(string $date):int { return (int)substr($date,0,4); }
function narrow(int $value):uint32 { return (uint32)$value; }
function widen(uint32 $value):int { return (int)$value; }
function bump(uint32 &$value):void { $value++; }
function printed(uint32 $value):string { return (string)$value; }
"""
entry = r"""
if (truncated(-4.75) !== -4 || (int)3.5 !== 3) { return 7; }
if (calendar_year("2026-03-10") !== 2026 || (int)"-00084" !== -84) { return 7; }
$item Item; $item->text="heap-backed-vector-text-A\0B"; $item->a=narrow(4294967295);
$items vector<Item>=[$item]; $item->b++;
$copy=$items[0]; $n=$copy->a; echo printed($n); bump($n);
echo widen($n),widen($copy->b),widen($item->b),widen($copy->c),$copy->text,widen($copy->d);
return 8;
"""
with tempfile.TemporaryDirectory() as work:
    expected=b"42949672950233heap-backed-vector-text-A\0B4"
    revisions(Path(work), "php", dict(main=entry,provider=provider), [
        (None,None,expected),
        ("main",entry.replace("4294967295","4294967296"),(1,b"",b"integer_cast_out_of_range\n")),
        ("main",entry,expected), (None,None,expected),
    ], rebuilt={1:["main"],2:["main"],3:[]}, restart_before=(1,), runtime_modules=("numeric",))
