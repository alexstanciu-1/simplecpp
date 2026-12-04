"""Measure resident source edits and native cold costs for two additional invoice units."""
import argparse
import json
import os
import re
from pathlib import Path
import shutil
import subprocess as sp
import tempfile
from time import perf_counter

from bench import configure, measure, parts, publish

CASES = {
    "fields": ("invoice-generated/write_fields.phs", "Missing App.Invoices.Items.Quantity", "Missing App.Invoices.Items.quantity"),
    "ddl": ("modules/orm/mariadb/ddl.phs", "CREATE TABLE ", "Create Table "),
}

PROBE = r'''use Omi\OpenM3\InvoiceProject\InvoiceItem as Item;
try {
    InvoiceItemWriteFields::check_create_inputs(new Item(),
        new InvoiceSaveSelection(false, [], [0], [], [], true),
        new InvoiceSaveSelection(false, [], [4], [], [], true));
} catch (Exception $error) {
    echo $error->get_message(), "\n";
    return 0;
}
return 1;
'''


def request(host):
    host.stdin.write("build\n")
    host.stdin.flush()
    if host.stdout.readline() != "ok\n":
        raise RuntimeError("C++ publication failed")


def outputs(program, sample):
    return [sp.check_output([program,r"Omi\OpenM3\InvoiceProject",*args],cwd=sample) for args in
            ([],["--sql"],["--sync","snapshots/invoice-partial.json"],["--resolve","App.Invoices.Number"])]


def split_primary_writer(work, target):
    """Apply the established primary-writer split independently of the unit under test."""
    primary=work/"primary"
    primary.mkdir()
    configure(work,primary,"auto-pch")
    graph=(primary/"build.ninja").read_text()
    standard=(work/"native/build.ninja").read_text()
    units=json.loads((work/"cpp/manifest.json").read_text())["sources"]
    writer=work/"cpp"/units["invoice/samples/invoice/app/invoice_writes.phs"]
    obj,=re.findall(r"^build (\S+): compile "+re.escape(str(writer))+r" \|",standard,re.M)
    names=[f.name+".o" for f in primary.glob("*.cpp")]
    # Use a Ninja subgraph so the private rule names retain their own PCH recipe.
    subgraph=graph[:graph.index("rule compile")]
    edges=re.findall(r"^build [^\n]+: writer [^\n]+",graph,re.M)
    subgraph+="\n".join(edges)+"\n"
    for filename in ["writer.pch","writer.hpp",*names,*[n[:-2] for n in names]]:
        subgraph=re.sub(r"(?<![\w/.-])"+re.escape(filename)+r"(?![\w./-])",str(primary/filename),subgraph)
    (primary/"edges.ninja").write_text(subgraph)
    graph=(target/"build.ninja").read_text()
    graph=graph.replace(f"build {obj}: compile {writer}",f"subninja {primary}/edges.ninja")
    graph=graph.replace(" "+obj+" "," "+" ".join(str(primary/n) for n in names)+" ")
    (target/"build.ninja").write_text(graph)


def trial(base, work, case, variant, oracle, probe, primary_split):
    promote = variant == "split-on-edit"
    layout = "auto-pch" if promote else variant
    pin = base.parent
    path, before, after = CASES[case]
    env = dict(os.environ, SCPP_EXPRESSION_PROVIDERS=json.dumps(
        {"openm3.orm":{"executable":str(pin/"openm3-query-provider")}}))
    sp.run(["tar","-xf",pin/"invoice.tar","-C",work],check=True)
    app = work/"app"
    manifest = json.loads((app/"module.json").read_text())
    del manifest["generator"]
    generated = app/"invoice-generated"
    shutil.copytree(base/"app/invoice-generated",generated)
    manifest["sources"].extend("invoice-generated/"+f.name for f in sorted(generated.iterdir())
                               if f.suffix in (".phs",".js"))
    (app/"module.json").write_text(json.dumps(manifest))
    target = work/"partition"
    target.mkdir()
    native = work/"native"
    native.mkdir()
    graph = (base/"native/build.ninja").read_text().replace(str(base/"cpp"),str(work/"cpp"))
    (native/"build.ninja").write_text(graph)
    result = {}
    start = perf_counter()
    host = sp.Popen(["php8.5",Path(__file__).with_name("publish.php").resolve(),pin/"compiler-pin",
                     app/"module.json",work/"cpp"],cwd=app,env=env,stdin=sp.PIPE,stdout=sp.PIPE,text=True)
    try:
        for phase in ("cold","edit","noop"):
            if phase=="edit":
                src = app/path
                content = src.read_text()
                assert content.count(before)==1
                src.write_text(content.replace(before,after))
                os.utime(src,(1700000110,)*2)
            if phase!="cold":
                start = perf_counter()
            request(host)
            pub_ms = (perf_counter()-start)*1000
            if phase=="cold":
                original = configure(work,target,"whole" if promote else layout,path)
                if primary_split:
                    split_primary_writer(work,target)
                sources = json.loads((work/"cpp/manifest.json").read_text())["sources"]
                writer = work/"cpp"/sources["invoice/"+path]
                assert original == (base/"cpp"/sources["invoice/"+path]).read_text()
            else:
                assert writer.read_text()==original.replace(before,after)
                if promote and phase=="edit":
                    configure(work,target,layout,path)
                files = parts(writer.read_text(),layout)
                if layout=="auto-pch":
                    files["writer.hpp"]="#pragma once\n"+files["writer.hpp"]
                publish(target,files)
            native_result = measure(target,8)
            result[phase] = dict(wall_ms=round((perf_counter()-start)*1000,1),
                                 publication_ms=round(pub_ms,1),native=native_result)
            observed=outputs(target/"program",app/"samples/invoice")
            expected=oracle
            if case=="ddl" and phase!="cold":
                expected=[v.replace(before.encode(),after.encode()) for v in oracle]
                assert expected!=oracle
            assert observed==expected
            if phase=="edit":
                obj,=[name+".o" for name,data in files.items() if after in data]
                expected_actions = {obj,"program"}
                if promote:
                    expected_actions = {f+".o" for f in files if f.endswith(".cpp")} | {"writer.pch","program"}
                assert set(native_result["actions"])==expected_actions
            if phase=="noop":
                assert not native_result["actions"]
        if case=="fields" and probe:
            entry=app/manifest["entry"]
            entry.write_text(PROBE)
            os.utime(entry,(1700000111,)*2)
            request(host)
            measure(target,8)
            assert sp.check_output([target/"program"])==(after+"\n").encode()
            result["executed_diagnostic"]=after
        isolated=work/"isolated"
        isolated.mkdir()
        for f in target.iterdir():
            if f.suffix in (".cpp",".hpp") or f.name=="build.ninja":
                shutil.copyfile(f,isolated/f.name)
        objects=sorted(name+".o" for name in files if name.endswith(".cpp"))
        result["isolated_native"]=measure(isolated,8,objects)
        pch=isolated/"writer.pch"
        result["pch_bytes"]=pch.stat().st_size if pch.exists() else 0
        result["generated_bytes"]=len(original.encode())
        return result
    finally:
        host.stdin.close()
        host.wait()


if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("baseline",type=Path)
    parser.add_argument("output",type=Path)
    parser.add_argument("--promote",action="store_true",help="Cold whole, build the private PCH and four objects on the first edit.")
    parser.add_argument("--primary-split",action="store_true")
    parser.add_argument("--trials",type=int,default=5)
    args=parser.parse_args()
    if args.promote and args.primary_split:
        parser.error("promotion controls use the whole primary writer")
    base=args.baseline.resolve()
    oracle=outputs(base/"native/program",base/"app/samples/invoice")
    rows=[]
    for n in range(args.trials):
        cases=list(CASES)[::1 if n%2==0 else -1]
        for case in cases:
            variants = ["split-on-edit"] if args.promote else ["whole","auto-pch"]
            for variant in variants[::1 if n%2==0 else -1]:
                with tempfile.TemporaryDirectory() as d:
                    r=trial(base,Path(d).resolve(),case,variant,oracle,n==0,args.primary_split)
                rows.append(dict(trial=n,case=case,variant=variant,primary_split=args.primary_split,**r))
                args.output.write_text(json.dumps(rows,indent=2)+"\n")
                print(n,case,variant,r["cold"]["wall_ms"],r["edit"]["wall_ms"],flush=True)
