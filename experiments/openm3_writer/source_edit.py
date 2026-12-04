"""Measure the source-edit round trip and a generated writer-header invalidation."""
import argparse
import json
import os
from pathlib import Path
import subprocess as sp
from time import perf_counter

from bench import VARIANTS, configure, parts, publish, measure, check, ORIGINAL, REVISED

parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("baseline",type=Path)
parser.add_argument("out",type=Path)
parser.add_argument("--trials",type=int,default=3)
parser.add_argument("--variants",nargs="+",choices=VARIANTS,default=["whole","four-pch"])
args = parser.parse_args()
base = args.baseline.resolve()
pin = base.parent
out = args.out.resolve()
env = dict(os.environ,SCPP_SOURCE_GENERATORS=json.dumps({"openm3.models":str(pin/"openm3-modelgen")}),
           SCPP_EXPRESSION_PROVIDERS=json.dumps({"openm3.orm":{"executable":str(pin/"openm3-query-provider")}}))
rows = []
variants = args.variants
for trial in range(args.trials):
    for variant in variants[::1 if trial%2==0 else -1]:
        work=out/f"{trial}-{variant}"
        work.mkdir(parents=True)
        sp.run(["tar","-xf",pin/"invoice.tar","-C",work],check=True)
        app=work/"app"
        native=work/"native"
        native.mkdir()
        # Replay the qualifying build's toolchain and prebuilt archives. Relocate all
        # generated source inputs for this run into its own publication directory.
        graph=(base/"native/build.ninja").read_text().replace(str(base/"cpp"),str(work/"cpp"))
        (native/"build.ninja").write_text(graph)
        target=work/"partition"
        target.mkdir()
        host=None
        try:
            for edit in ["cold","body","noop"]:
                if edit=="body":
                    path=app/"samples/invoice/app/invoice_writes.phs"
                    text=path.read_text()
                    assert text.count(ORIGINAL)==1
                    path.write_text(text.replace(ORIGINAL,REVISED))
                    os.utime(path,(1700000110,)*2)
                start=perf_counter()
                if host is None:
                    host=sp.Popen(["php8.5",Path(__file__).with_name("publish.php").resolve(),
                                   pin/"compiler-pin",app/"module.json",work/"cpp"],cwd=app,env=env,
                                  stdin=sp.PIPE,stdout=sp.PIPE,text=True)
                host.stdin.write("build\n")
                host.stdin.flush()
                assert host.stdout.readline()=="ok\n"
                published=perf_counter()
                if edit=="cold":
                    original=configure(work,target,variant)
                    m=json.loads((work/"cpp/manifest.json").read_text())
                    writer,=[work/"cpp"/v for k,v in m["sources"].items() if k.endswith("/invoice_writes.phs")]
                else:
                    actual=writer.read_text()
                    assert actual==original.replace(ORIGINAL,REVISED)
                    files=parts(actual,variant)
                    if variant.endswith("pch"):
                        files["writer.hpp"]="#pragma once\n"+files["writer.hpp"]
                    publish(target,files)
                result=measure(target,8)
                end=perf_counter()
                if edit=="body":
                    expected, = [name+".o" for name,body in files.items() if REVISED in body]
                    assert set(result["actions"])=={expected,"program"}
                if edit=="noop": assert not result["actions"]
                rows.append(dict(trial=trial,variant=variant,edit=edit,wall_ms=round((end-start)*1000,1),
                                 publication_ms=round((published-start)*1000,1),native=result))
                print(trial,variant,edit,rows[-1]["wall_ms"],flush=True)
            assert check(target/"program",app/"samples/invoice")==check(base/"native/program",base/"app/samples/invoice")
            # Header-sensitivity control. Change a private copy of the real StoredRecord
            # header without changing its layout or program behavior.
            owners=[path for path in (work/"cpp/units").glob("*.hpp") if "struct StoredRecord {" in path.read_text()]
            assert len(owners)==1,owners
            with owners[0].open("a") as f: f.write("\nstatic_assert(sizeof(int) > 0);\n")
            result=measure(target,8)
            assert "program" in result["actions"]
            assert check(target/"program",app/"samples/invoice")==check(base/"native/program",base/"app/samples/invoice")
            rows.append(dict(trial=trial,variant=variant,edit="shared-header",native=result,wall_ms=result["wall_ms"]))
            (out/"results.json").write_text(json.dumps(rows,indent=2)+"\n")
        finally:
            if host:
                host.stdin.close()
                host.wait()
