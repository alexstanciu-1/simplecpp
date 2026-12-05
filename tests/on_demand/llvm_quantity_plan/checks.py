"""Exercise changed offsets, default initialization, fallback and checked failures."""
from pathlib import Path
import os
import sys
import tempfile

sys.path.insert(0, str(Path.cwd() / "tests/on_demand/clang_lowering"))
from stage import sources, expected, provider, changed, llvm

reordered = provider.replace("    public int $row = 0;\n", "").replace(
    "    public int $replacement = 0;", "    public int $replacement = 19;\n    public int $row = 0;")
fixture = dict(sources)
fixture["main"] = fixture["main"].replace("return 8;", r'''
$x InvoiceQuantityChange;
$copy InvoiceQuantityChange = $x;
$x->replacement=77;
echo $copy->replacement, " ", $x->replacement, "\n";
return 8;
''')
normal = expected + b"0 77\n"
different = expected + b"19 77\n"
throw = provider.replace("$change->row < 0 || ", "")
edits = [(None,None,normal), ("invoice_write",reordered,different),
         ("invoice_write",changed,normal), ("invoice_write",reordered,different),
         ("invoice_write",throw,(1,b"",b"sequence_index_out_of_range\n")),
         ("invoice_write",provider,normal), (None,None,normal)]
for mode in ("baseline","typed","private"):
    os.environ["SCPP_LLVM_QUANTITY_PLAN"] = mode
    with tempfile.TemporaryDirectory() as scratch:
        llvm(Path(scratch),"php",fixture,edits,restart_before=(2,3,6),
             rebuilt={i:["invoice_write"] if i<6 else [] for i in range(1,7)})
    print(mode,"passed")
