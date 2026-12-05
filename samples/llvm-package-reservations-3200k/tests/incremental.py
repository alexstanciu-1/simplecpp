"""Check incremental Stage 4 executable behavior, native object membership and recovery."""
import argparse
from hashlib import sha256
import json
import os
from pathlib import Path
import re
import subprocess as sp
import sys
import tempfile
from time import perf_counter

sample = Path(__file__).resolve().parents[1]
repo = sample.parents[1]
sys.path[:0] = [str(sample), str(repo/"samples/tests")]
from materialize import materialize
from native_revision import compile_native, lowered

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--bytes", type=int, nargs="+", default=[800000, 1600000, 3200000])
parser.add_argument("--backend", choices=["llvm","cpp","both"], default="both")
parser.add_argument("--mode", choices=["resident","restart","both"], default="both")
parser.add_argument("--invoice-edits", action="store_true", help="Edit a report body and then the shared invoice item layout.")
parser.add_argument("--layout-only", action="store_true", help="Run cold, nested quote layout change and no-op.")
parser.add_argument("--jobs", type=int, default=8)
parser.add_argument("--php", default="php8.5")
parser.add_argument("--build", type=Path, default=repo/"build/clang")
parser.add_argument("--smoke", action="store_true", help="Build and execute the five-supplier LLVM checkpoint once.")
parser.add_argument("--output", type=Path)
args = parser.parse_args()
if args.smoke:
    args.bytes, args.backend, args.mode = [16000], "llvm", "resident"
elif args.output is None:
    parser.error("--output is required for a measured run")
php = [args.php,"-d","memory_limit=-1"]
facts = args.build.resolve()/"native-layout/facts.json"
archive = args.build.resolve()/"libscpp_runtime.a"
rows = []


def replace(path, old, new):
    text = path.read_text()
    assert text.count(old) == 1, (path, old)
    path.write_text(text.replace(old, new))


def exercise(exe, count, private, multiple, hotel, handling, revised_report=False):
    def fare(op, month, product):
        tariff = 2500 + (137*op + 53*month + 211*product) % 3200 + 300*product
        if private and (op,month,product) == (0,1,0):
            tariff += 9
        if multiple and op in range(5) and (product == 0 or product == 1 and month <= 3):
            tariff += 17
        return tariff
    amount = fare(0,1,0) + 2*hotel + handling
    story = (f"hotel unavailable 0 seats 1\nbook {amount}\nduplicate -1\nrail unavailable 0 rooms 1\n"
             f"refund {amount} again 0\nrebook {amount}\ninventory 0 1 active 1\n")
    audit = "".join(f"{op} {sum(fare(op,m,p) for m in range(1,13) for p in range(4))}\n" for op in range(count))
    rail = fare(0,1,0)
    total_label = "invoice total" if revised_report else "total"
    invoice = (f"applied 1 stale 0\ninvoice R1\nrail x2 {rail*2}\nhotel package x1 {2*hotel+handling}\n"
               f"{total_label} {amount+rail}\nbooking refund {amount}\n")
    timings = {}
    for argv, status, expected in [([],0,story), (["audit"],0,audit), (["invoice"],0,invoice), (["unknown"],2,"usage: audit | invoice\n")]:
        started = perf_counter()
        result = sp.run([exe,*argv],capture_output=True)
        timings[argv[0] if argv else "booking"] = round((perf_counter()-started)*1000,2)
        assert (result.returncode,result.stdout,result.stderr) == (status,expected.encode(),b""), (argv,result.stderr,result.stdout[:200])
    return timings


def run(work, target, backend, mode):
    app, gen = work/"app", work/"generated"
    size, count = materialize(app,target)
    cli = [*php,repo/"compiler/main.php",*(["llvm"] if backend == "llvm" else [])]
    def fresh(output):
        p = sp.run([*cli,"project",app,facts,output],capture_output=True,text=True)
        return json.loads(p.stdout) if p.returncode == 0 else {"error":p.stderr.strip()}
    resident = None
    private = multiple = False
    hotel, handling = 8200, 0
    revisions = ["cold","noop","private","five","shared","invalid","repair"]
    if args.smoke:
        revisions = ["cold"]
    elif args.invoice_edits:
        revisions = ["cold","report","item-layout","noop"]
    elif args.layout_only:
        revisions = ["cold","layout","noop"]
    try:
        for edit in revisions:
            owned = []
            if edit == "private":
                replace(app/"operator_0.phs", "return 2553;", "return 2562;")
                owned = ["operator_0"]
                private = True
            if edit == "five":
                owned = [f"operator_{n}" for n in range(5)]
                for name in owned:
                    path = app/(name+".phs")
                    body, n = re.subn(r"(if \(\$month === \d+\) \{ return )(\d+);",
                                      lambda m: m[1]+str(int(m[2])+17)+";",path.read_text(), count=15)
                    assert n == 15
                    path.write_text(body)
                multiple = True
            if edit == "shared":
                replace(app/"hotel.phs","* 8200;","* 8300;")
                owned = ["hotel"]
                hotel = 8300
            if edit == "report":
                replace(app/"invoice_report.phs", 'echo "total "', 'echo "invoice total "')
                owned = ["invoice_report"]
            if edit == "item-layout":
                replace(app/"invoice_model.phs", "struct PackageInvoiceItem {", "struct PackageInvoiceItem {\n    public int $taxCode = 0;")
                owned = ["invoice_model"]
            if edit == "layout":
                replace(app/"model.phs","struct PackageQuote {","struct PackageQuote {\n    public int $transferFee = 0;")
                owned = ["model"]
            if edit == "invalid":
                replace(app/"hotel.phs","hotel_charge(int $nights)","hotel_charge(int $nights, int $handling)")
            if edit == "repair":
                replace(app/"pricing.phs","hotel_charge($nights);","hotel_charge($nights, 11);")
                replace(app/"hotel.phs","* 8300;","* 8300 + $handling;")
                owned = ["pricing","hotel"]
                handling = 11
            # Exercise the snapshot detector even on hosts with whole-second mtimes.
            touched = ["hotel"] if edit == "invalid" else owned
            for name in touched:
                os.utime(app/(name+".phs"), (1700000000+revisions.index(edit),)*2)
            start = perf_counter()
            if mode == "restart":
                result = fresh(gen)
            else:
                if resident is None:
                    command = ([*cli,"resident",app,facts,gen] if backend == "llvm" else
                               [*php,repo/"compiler/tests/incremental_executable.php",app,gen])
                    resident = sp.Popen(command,stdin=sp.PIPE,stdout=sp.PIPE,text=True)
                resident.stdin.write("build\n" if backend == "llvm" else "{}\n")
                resident.stdin.flush()
                result = json.loads(resident.stdout.readline())
            publish_ms = (perf_counter()-start)*1000
            row = dict(bytes=size,operators=count,units=len(json.loads((app/"module.json").read_bytes())["sources"]),
                       mode=mode,backend=backend,edit=edit,publish_ms=round(publish_ms,2))
            if edit == "invalid":
                diagnostic = result.get("error","")
                assert "pricing.phs:" in diagnostic and "Argument count mismatch for function: hotel_charge" in diagnostic, result
                assert sha256(exe.read_bytes()).digest() == prior and lowered(gen,backend) == before
                row["execution_ms"] = exercise(exe,count,private,multiple,hotel,handling,args.invoice_edits and edit != "cold")
                row.update(diagnostic=diagnostic.replace(str(app),"<app>"),objects=[],linked=False,wall_ms=round(publish_ms,2))
            else:
                assert "error" not in result, result
                exe, objects, linked, cc, link = compile_native(gen,backend,repo,archive,args.jobs,["-O2"])
                wall = (perf_counter()-start)*1000
                expected = {"package-desk/"+name+".phs" for name in owned}
                if edit in ("layout","item-layout") and backend == "cpp":
                    if edit == "item-layout":
                        expected.update("package-desk/invoice_"+name+".phs" for name in ("items","write","report","checkout"))
                        assert set(objects) == expected, objects
                    else:
                        assert expected <= set(objects), objects
                    assert not any(Path(name).stem.startswith(("operator_", "region_")) for name in objects), objects
                elif edit in ("layout","item-layout") and os.environ.get("SCPP_LLVM_BACKEND") == "fresh":
                    # Concrete callers embed quote layouts; invoice vectors embed item operations in these four units.
                    names = (["invoice_items","invoice_model","invoice_report","invoice_write"] if edit == "item-layout" else
                             ["booking","invoice_checkout","invoice_items","main","model","pricing"])
                    assert set(objects) == {"package-desk/"+name+".phs" for name in names}, (edit,objects)
                elif edit != "cold":
                    assert set(objects) == expected, (edit,objects)
                assert linked == (edit != "noop")
                row["execution_ms"] = exercise(exe,count,private,multiple,hotel,handling,args.invoice_edits and edit != "cold")
                if edit == "shared":
                    prior = sha256(exe.read_bytes()).digest()
                    before = lowered(gen,backend)
                if edit in ("repair","layout","item-layout"):
                    with tempfile.TemporaryDirectory(dir=work) as clean:
                        check = fresh(Path(clean))
                        assert "error" not in check and lowered(gen,backend)==lowered(Path(clean),backend)
                row.update(objects=objects,linked=linked,compile_ms=round(cc,2),link_ms=round(link,2),wall_ms=round(wall,2))
            rows.append(row)
            if args.output is not None:
                args.output.write_text(json.dumps(rows,indent=2)+"\n")
            print(size,backend,mode,edit,len(row["objects"]),row["wall_ms"],flush=True)
    finally:
        if resident is not None:
            resident.stdin.close()
            resident.wait()


for target in args.bytes:
    for backend in (["llvm","cpp"] if args.backend=="both" else [args.backend]):
        for mode in (["resident","restart"] if args.mode=="both" else [args.mode]):
            with tempfile.TemporaryDirectory() as work:
                run(Path(work),target,backend,mode)
