"""Measure edit-to-executable latency and verify each revision of the Stage 4 catalog."""
import argparse
from hashlib import sha256
import json
import os
import re
from pathlib import Path
import subprocess as sp
import sys
import tempfile
from time import perf_counter

sample = Path(__file__).resolve().parents[1]
sys.path.insert(0,str(sample))
from materialize import materialize

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("--repo", type=Path, default=sample.parents[1])
parser.add_argument("--build", type=Path, required=True)
parser.add_argument("--bytes", type=int, default=3200000)
parser.add_argument("--mode", choices=["baseline","clang","workers","adaptive"], required=True)
parser.add_argument("--output", type=Path, required=True)
parser.add_argument("--jobs", type=int, default=8)
parser.add_argument("--php", default="php8.5")
args = parser.parse_args()
repo, build = args.repo.resolve(), args.build.resolve()
facts = build/"native-layout/facts.json"
records=[]

def clock():
    return perf_counter()*1000

def host(command):
    return sp.Popen(command, stdin=sp.PIPE, stdout=sp.PIPE, text=True)

def request(process):
    process.stdin.write("build\n")
    process.stdin.flush()
    reply = process.stdout.readline()
    if not reply:
        raise RuntimeError(f"compiler exited: {process.poll()}")
    return json.loads(reply)

with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app, ir, out = work/"app", work/"ir", work/"native"
    size, operators = materialize(app,args.bytes)
    if operators < 6:
        parser.error("--bytes must select at least six operators (try 24000)")
    unit = "package-desk/operator_0.phs"
    source = app/"operator_0.phs"
    price = 2553
    increases = [0]*operators
    native = [sys.executable,repo/"compiler/tools/llvm/native_build.py",ir,out,build/"libscpp_runtime.a",
              "--compile-flag=-O2","--jobs",str(args.jobs)]
    php = [args.php,"-d","memory_limit=-1",repo/"compiler/main.php","llvm","resident",app,facts,ir]
    command = [*native,"--resident","--project",app,"--facts",facts,"--php",args.php]
    if args.mode=="workers": command.append("--whole-units")
    if args.mode=="clang": command.append("--clang-only")
    def modify(path,old,new,seq):
        text = path.read_text()
        assert text.count(old)==1,(path,old)
        path.write_text(text.replace(old,new))
        os.utime(path,(1700000000+seq,)*2)
    process = None
    try:
        for i,edit in enumerate(["cold","noop","first","promotion","repeat","five","layout","failure","repair","restart-edit"]):
            if edit in ("first","promotion","repeat","restart-edit"):
                modify(source,f"return {price};",f"return {price+1};",i)
                price+=1
                increases[0]+=1
            if edit=="five":
                for n in range(1,6):
                    f=app/f"operator_{n}.phs"
                    text,changes=re.subn(r"(if \(\$month === \d+\) \{ return )(\d+);",
                                         lambda m: m[1]+str(int(m[2])+17)+";",f.read_text(),count=15)
                    assert changes==15
                    f.write_text(text)
                    os.utime(f,(1700000000+i,)*2)
                    increases[n]+=15*17
            if edit=="layout":
                modify(app/"invoice_model.phs","struct PackageInvoiceItem {","struct PackageInvoiceItem {\n public int $tax = 0;",i)
            if edit=="failure":
                modify(app/"hotel.phs","hotel_charge(int $nights)","hotel_charge(int $nights, int $fee)",i)
                saved=sha256((out/"program").read_bytes()).digest()
            if edit=="repair":
                modify(app/"pricing.phs","hotel_charge($nights);","hotel_charge($nights, 0);",i)
            if edit=="restart-edit":
                process.stdin.close()
                assert process.wait()==0
                process=None
            start=clock()
            if process is None:
                process=host(php if args.mode=="baseline" else command)
            report=request(process)
            publication=report.get("publication",report)
            if args.mode=="baseline" and "error" not in report:
                report=json.loads(sp.check_output(native))
            wall=clock()-start
            if edit=="failure":
                assert "hotel_charge" in report.get("error",""),report
                assert sha256((out/"program").read_bytes()).digest()==saved
            else:
                assert "error" not in report,report
                if edit in ("first","promotion","repeat","restart-edit"):
                    assert report["objects"]==[unit],report
                if edit=="five":
                    assert set(report["objects"])=={f"package-desk/operator_{n}.phs" for n in range(1,6)}
                if edit=="layout":
                    assert report["objects"]==["package-desk/invoice_model.phs"]
                if edit=="noop":
                    assert not report["linked"] and not report["objects"]
                if args.mode in ("workers","adaptive"):
                    assert report["resident_llvm"]
                if args.mode=="adaptive" and edit in ("promotion","repeat"):
                    assert report["split_units"]==[unit] and report["compiled_objects"]==(2 if edit=="promotion" else 1)
            t=clock()
            invoice=sp.check_output([out/"program","invoice"])
            invoice_ms=clock()-t
            assert invoice==(f"applied 1 stale 0\ninvoice R1\nrail x2 {price*2}\nhotel package x1 16400\ntotal {price*2+16400}\nbooking refund {price+16400}\n").encode()
            t=clock()
            audit=sp.check_output([out/"program","audit"])
            audit_ms=clock()-t
            expected="".join(f"{n} {sum(2500+(137*n+53*m+211*p)%3200+300*p for m in range(1,13) for p in range(4))+increases[n]}\n" for n in range(operators))
            assert audit==expected.encode()
            row=dict(mode=args.mode,bytes=size,jobs=args.jobs,edit=edit,wall_ms=wall,invoice_ms=invoice_ms,audit_ms=audit_ms,
                     units=len(report.get("objects",[])),**{k:report.get(k) for k in ("compiled_objects","hash_reads","compile_ms","link_ms","linked","peak_compile_jobs","split_units")},
                     **{k:publication.get(k) for k in ("frontend_ms","prepare_ms","emit_ms","prepared")})
            records.append(row)
            args.output.write_text(json.dumps(records,indent=2)+"\n")
            print(args.mode,edit,round(wall),flush=True)
    finally:
        if process and process.poll() is None:
            process.stdin.close()
            process.wait()
