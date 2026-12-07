"""Binary string ownership through direct calls, staged arguments and edits."""
from pathlib import Path
import tempfile
import os
import sys
import string_selection_case as selection
from llvm_writable_revisions import revisions

os.environ.update(SCPP_LLVM_BACKEND="fresh",SCPP_LLVM_VERIFY_PLAN="1")
sys.argv[1:1]=["--llvm","all"]
provider=selection.functions + r'''
function copy_and_append(string $s):string { $s .= $s; return $s; }
function replace_with(string &$s,string $rhs):int { $s=$rhs; return 3; }
function show(string $a,int $n):int { echo $a,$n; return 8; }
'''
entry=r'''
$original string="many-characters-for-the-heap\0X";
''' + selection.checks + r'''
$copy=copy_and_append($original);
echo $copy;
return show($original,replace_with($original,"new"));
'''
raw=b"many-characters-for-the-heap\0X"
with tempfile.TemporaryDirectory() as temp:
    revisions(Path(temp),"php",dict(main=entry,provider=provider),[
        (None,None,selection.trace+raw*3+b"3"),("provider",provider.replace("$s .= $s;",'$s .= "Z";'),selection.trace+raw+b"Z"+raw+b"3"),
        ("provider",provider.replace("return 3;",'echo $s; $zero int=0; return 9/$zero;'),
         (1,selection.trace+raw*2+b"new",b"division_by_zero\n"))],restart_before=(2,),rebuilt={1:["provider"],2:["provider"]})

with tempfile.TemporaryDirectory() as temp:
    entry=r'$s string="a\0b"; $x=str_replace("a","qqq",$s); echo $x; return strlen($x)+3;'
    revisions(Path(temp),"php",dict(main=entry),[(None,None,b"qqq\0b")])

with tempfile.TemporaryDirectory() as temp:
    provider = 'function overwrite(string &$s): string { $s = "new"; return "suffix"; }'
    entry = r'$s string="start\0"; $s .= overwrite($s); if ($s !== "start\0suffix" || $s === "start\0suffiy") { return 1; } echo $s; return 8;'
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [(None, None, b"start\0suffix")])

with tempfile.TemporaryDirectory() as temp:
    entry = r'$n int = -175; $quote string = "price " . (string)$n; echo $quote; return 8;'
    revisions(Path(temp), "php", dict(main=entry), [(None, None, b"price -175")])

with tempfile.TemporaryDirectory() as temp:
    provider = r"""
struct Offer { public string $name; public int $price = 8; public string $area; }
function make_offer(): Offer { $o Offer; $o->name = "long-enough-for-a-heap-string\0Z"; $o->area = "north"; return $o; }
function south(Offer $o): Offer { $o->area = "south"; return $o; }
"""
    entry = r"""
$o = make_offer(); $p = south($o); $r = new Offer();
$r->name = $p->name; echo $o->area, $p->area, $r->name;
$p = $o; echo $p->area; return $p->price;
"""
    expected = b"northsouthlong-enough-for-a-heap-string\0Znorth"
    revisions(Path(temp), "php", dict(main=entry, provider=provider), [
        (None, None, expected),
        ("provider", provider.replace("south\";", "beach\";"), expected.replace(b"south", b"beach")),
    ], restart_before=(1,), rebuilt={1: ["provider"]})
