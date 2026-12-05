"""Run from the configured checkout. Reuse the two actual Stage 4 source units."""
from pathlib import Path
import shutil
import sys
import tempfile

root = Path.cwd()
sys.path.insert(0, str(root / "compiler/tests"))
from collection_goal_native import revisions as cpp
from llvm_writable_revisions import revisions as llvm

app = root / "samples/llvm-package-reservations-3200k/app"
build = root / "build/clang"
sys.argv[1:] = ["--llvm", "all", shutil.which("php"), shutil.which("clang++-18"),
                str(build / "native-layout/facts.json"), str(build / "libscpp_runtime.a"),
                str(build / "scpp_llvm_worker")]
provider = (app / "invoice_write.phs").read_text()
sources = {"invoice_write": provider, "invoice_model": (app / "invoice_model.phs").read_text()}
sources["main"] = r'''
function attempt(PackageInvoice $invoice, int $row, int $expected, int $replacement):void {
    $c InvoiceQuantityChange;
    $c->row=$row; $c->expected=$expected; $c->replacement=$replacement;
    $result=apply_quantity_change($invoice,$c);
    $item=$invoice->items[0];
    echo "invoice ",$result," ",$item->quantity," ",$item->unitPrice," ",
         (int)($item->description === str_repeat("a",80)),"\n";
}
$invoice=new PackageInvoice();
$item PackageInvoiceItem;
$item->description=str_repeat("a",80); $item->quantity=2; $item->unitPrice=99;
$invoice->items[]=$item;
attempt($invoice,-1,2,3); attempt($invoice,1,2,3); attempt($invoice,0,2,0);
attempt($invoice,0,1,3); attempt($invoice,0,2,3); attempt($invoice,0,2,4);
$c InvoiceQuantityChange; $c->expected=2; $c->replacement=3;
echo "empty ",apply_quantity_change(new PackageInvoice(),$c),"\n";
return 8;
'''
oracle = Path(__file__).with_name("expected.txt").read_bytes().splitlines(keepends=True)
expected = b"".join(line for line in oracle if line.startswith((b"invoice ", b"empty ")))
changed = provider.replace("public int $row", "public int $revision = 17;\n    public int $row")
assert changed != provider
edits = [(None, None, expected), ("invoice_write", changed, expected), (None, None, expected)]
if __name__ == "__main__":
    with tempfile.TemporaryDirectory() as scratch:
        for runner in (cpp, llvm):
            work = Path(scratch) / runner.__module__
            work.mkdir()
            options = dict(restart_before=(1,), rebuilt={1: ["invoice_write"], 2: []}) if runner is llvm else {}
            runner(work, "php", sources, edits, **options)
            print(runner.__module__, "passed")
