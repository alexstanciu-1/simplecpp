"""Benchmark physical object boundaries in an already published OpenM3 _01 invoice bundle."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import subprocess
from time import perf_counter

VARIANTS = ("whole", "split", "four", "four-pch", "whole-pch", "split-pch", "whole-callback", "auto-pch", "auto-callback-pch")
ORIGINAL = "Cannot replace filtered App.Invoices.Items"
REVISED = "Cannot replace filtered App.Invoices.Lines"


def parts(text, variant):
    if "callback" in variant:
        start = r"(std::function<void\(scpp::bool_t\)> argument_\d+_0 = )(\[)"
        end = "}; method_19_DatabaseTransaction_on_finish("
        text, changes = re.subn(start, r"\1writer_experiment::finish(\2", text)
        assert changes == 5 and text.count(end) == 5
        text = text.replace(end, "}); method_19_DatabaseTransaction_on_finish(")
        helper = Path(__file__).with_name("finish.hpp").read_text().replace("#pragma once", "")
        text = helper+"\n"+text
        variant = "whole" if variant == "whole-callback" else "auto-pch"
    if variant == "whole":
        return {"writer.cpp": text}
    # This fixture's final namespace contains the out-of-line definitions. Its
    # preceding blocks and includes are the common, generated declaration surface.
    prefix, delimiter, bodies = text.rpartition("\nnamespace App {\n")
    assert delimiter and bodies.endswith("\n}\n")
    bodies = bodies[:-2]
    starts = [match.start() for match in re.finditer(r"^(?=[^\s{}#][^\n]*\)\n\{\n)", bodies, re.M)]
    chunks = [bodies[:starts[0]]] + [bodies[a:b] for a, b in zip(starts, starts[1:]+[len(bodies)])]
    assert "".join(chunks) == bodies
    result = {"writer.hpp": prefix+"\n"}
    if variant == "auto-pch":
        # Pick the two largest generated bodies and balance the remaining bytes.
        # The diagnostic edit used here leaves sizes stable. A production emitter
        # would persist this assignment across edits to prevent unrelated moves.
        ranked = sorted(range(1,len(chunks)), key=lambda i: -len(chunks[i]))
        assignments = {ranked[0]: "large0", ranked[1]: "large1"}
        sizes = [len(chunks[0]), 0]
        for i in ranked[2:]:
            side = sizes.index(min(sizes))
            assignments[i] = f"group{side}"
            sizes[side] += len(chunks[i])
        groups = {}
        for i,chunk in enumerate(chunks):
            groups.setdefault(assignments.get(i,"group0"), []).append(chunk)
    else:
        groups = {"merge": [], "rest": []}
        if variant.startswith("four"):
            groups.update(customers=[], save=[])
        for chunk in chunks:
            sig = chunk.splitlines()[0]
            group = "rest"
            if " merge_invoice_batch_(" in sig:
                group = "merge"
            elif "customers" in groups and " method_16_PendingCustomers_" in sig:
                group = "customers"
            elif "save" in groups and " method_14_OrmTransaction_db_save(" in sig:
                group = "save"
            groups[group].append(chunk)
        assert all(groups.values()) and len(groups["merge"]) == 1
    if variant == "whole-pch":
        groups = {"writer": chunks}
    for group, items in groups.items():
        result[group+".cpp"] = '#include "writer.hpp"\nnamespace App {\n'+"".join(items)+"}\n"
    return result


def publish(directory, files):
    for name, body in files.items():
        path = directory/name
        if not path.exists() or path.read_text() != body:
            path.write_text(body)


def configure(build, work, variant, unit="invoice_writes.phs"):
    manifest = json.loads((build/"cpp/manifest.json").read_text())
    writer, = [build/"cpp"/v for k,v in manifest["sources"].items() if k.endswith("/"+unit)]
    writer = writer.resolve()
    text = writer.read_text()
    files = parts(text, variant)
    publish(work, files)
    graph = (build/"native/build.ninja").read_text()
    obj, = re.findall(r"^build (\S+): compile "+re.escape(str(writer))+r" \|", graph, re.M)
    # Qualification was completed for the supplied baseline. Use the same command
    # lines and input archives for every native run, including the control.
    graph = graph[graph.index("rule compile"):].replace(" | .scpp-native-context","")
    rule = re.search(r"^rule compile\n.*?(?=^rule )", graph, re.M|re.S)[0]
    command = re.search(r"^  command = (.+)$", rule, re.M)[1]
    command = command.replace(" -MD ", " -I"+str(writer.parent)+" -MD ")
    rules = "rule writer\n  command = "+command+"\n  depfile = $out.d\n  deps = gcc\n"
    extra = ""
    if variant.endswith("pch"):
        rules = rules.replace(" -MD ", " -include-pch writer.pch -MD ")
        rules += "rule precompile\n  command = "+command.replace(" -c ", " -x c++-header -c ")+"\n  depfile = $out.d\n  deps = gcc\n"
        rules += "build writer.pch: precompile writer.hpp\n"
        # Include guards in this generated preamble do not cover every declaration.
        (work/"writer.hpp").write_text("#pragma once\n"+files["writer.hpp"])
        extra = " | writer.pch"
    outputs = [name+".o" for name in files if name.endswith(".cpp")]
    lines = [f"build {o}: writer {o[:-2]}{extra}" for o in outputs]
    graph = graph.replace(f"build {obj}: compile {writer}", "\n".join(lines))
    graph = graph.replace(" "+obj+" ", " "+" ".join(outputs)+" ")
    (work/"build.ninja").write_text(rules+graph)
    return text


def measure(work, jobs, targets=()):
    log = work/".ninja_log"
    before = len(log.read_text().splitlines()) if log.exists() else 1
    start = perf_counter()
    run = subprocess.run(["ninja","-j",str(jobs),*targets], cwd=work, stdout=subprocess.PIPE, stderr=subprocess.STDOUT)
    if run.returncode:
        raise RuntimeError(run.stdout.decode(errors="replace")[-6000:])
    wall = (perf_counter()-start)*1000
    events = [line.split("\t") for line in log.read_text().splitlines()[before:]]
    return {"wall_ms":round(wall,1),"actions":{out:int(b)-int(a) for a,b,_,out,_ in events}}


def check(program, sample):
    outputs = []
    for args in [[], ["--sql"], ["--sync","snapshots/invoice-partial.json"], ["--resolve","App.Invoices.Number"]]:
        data = subprocess.check_output([program,r"Omi\OpenM3\InvoiceProject",*args],cwd=sample)
        outputs.append(hashlib.sha256(data).hexdigest())
    return outputs


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("baseline",type=Path,help="Directory containing app/, cpp/ and native/ from the pinned invoice build")
    parser.add_argument("out",type=Path)
    parser.add_argument("--trials",type=int,default=3)
    parser.add_argument("--jobs",type=int,default=8)
    parser.add_argument("--variants",nargs="+",choices=VARIANTS,default=VARIANTS)
    args = parser.parse_args()
    base, out = args.baseline.resolve(), args.out.resolve()
    oracle = check(base/"native/program",base/"app/samples/invoice")
    rows = []
    for trial in range(args.trials):
        variants = args.variants[trial%len(args.variants):]+args.variants[:trial%len(args.variants)]
        for variant in variants:
            work = out/f"{trial}-{variant}"
            work.mkdir(parents=True)
            original = configure(base,work,variant)
            cold = measure(work,args.jobs)
            assert check(work/"program",base/"app/samples/invoice")==oracle
            assert original.count(ORIGINAL)==1 and len(ORIGINAL)==len(REVISED)
            edited = parts(original.replace(ORIGINAL,REVISED),variant)
            if variant.endswith("pch"):
                edited["writer.hpp"]="#pragma once\n"+edited["writer.hpp"]
            publish(work,edited)
            edit = measure(work,args.jobs)
            expected, = [name+".o" for name,body in edited.items() if REVISED in body]
            assert set(edit["actions"])=={expected,"program"},edit
            assert REVISED.encode() in (work/"program").read_bytes()
            assert check(work/"program",base/"app/samples/invoice")==oracle
            assert not measure(work,args.jobs)["actions"]
            rows.append(dict(trial=trial,variant=variant,cold=cold,edit=edit,cli_sha256=oracle))
            (out/"results.json").write_text(json.dumps(rows,indent=2)+"\n")
            print(trial,variant,round(cold["wall_ms"]),round(edit["wall_ms"]),flush=True)
