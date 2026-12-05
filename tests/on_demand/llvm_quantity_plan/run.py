"""Run from a configured checkout on dev002. Output directory must be fresh."""
from pathlib import Path
import gzip
import json
import os
import random
import re
import shutil
import subprocess as sp
import sys
import time

out = Path(sys.argv[1]).resolve()
rounds = int(sys.argv[2])
cleanup = sys.argv[3] == "cleanup"
scalars = cleanup or sys.argv[3] == "scalars"
full = scalars or sys.argv[3] == "full"
out.mkdir()
root = Path.cwd()
sys.path.insert(0, str(root / "tests/on_demand/clang_lowering"))
from stage import sources, expected, provider, changed, app, build
sys.path.insert(0, str(app.parent / "tests"))
import execution

hot = r'''
$args = cli_arguments();
if (count($args) === 2) {
    $request InvoiceQuantityChange;
    $request->expected=2; $request->replacement=2;
    if ($args[1] === "stale") { $request->expected=1; }
    if ($args[1] === "negative") { $request->row=-1; }
    $i int = 0; $sum int = 0;
    while ($i < 200000) {
        $sum=$sum+apply_quantity_change($invoice,$request);
        $i=$i+1;
    }
    echo $sum,"\n";
    return 0;
}
'''
modes = ["off", "calls", "locals", "both", "combined"] if scalars else ["baseline", "typed", "private"]
if cleanup:
    modes = ["off", "empty", "both"]
rows, programs = [], {}
project = out / "app"
if full:
    shutil.copytree(app, project)
    entry = project / "main.phs"
    entry.write_text(entry.read_text().replace("if (count", (app.parent / "tests/execution.phs").read_text()+"if (count", 1))
else:
    project.mkdir()
    (project/"module.json").write_text('{"entry":"main.phs","general_api":true}')
    for key, value in sources.items():
        (project/(key+".phs")).write_text(value.replace("attempt($invoice,-1", hot+"attempt($invoice,-1"))
write = project / "invoice_write.phs"


def peaks(pid):
    result = {}
    for child in sp.check_output(["ps", "--ppid", str(pid), "-o", "pid="], text=True).split():
        status = Path(f"/proc/{child}/status").read_text()
        name = status.splitlines()[0].split()[1]
        result[name] = max(result.get(name, 0), int(re.search(r"VmHWM:\s+(\d+)", status)[1]))
    return result


def session(folder, mode, actions, iteration):
    ir = folder / "ir"
    cmd = [sys.executable, root/"compiler/tools/llvm/native_build.py", ir, folder/"native",
           build/"libscpp_runtime.a", "--project", project, "--facts", build/"native-layout/facts.json",
           "--php", shutil.which("php"), "--clang", shutil.which("clang++-18"), "--resident",
           "--worker", build/"scpp_llvm_worker", "--compile-flag=-O2", "--jobs", "8"]
    write.write_text(actions[0][1])
    env = dict(os.environ, SCPP_LLVM_QUANTITY_PLAN=mode, SCPP_LLVM_SCALARS="off", SCPP_LLVM_CLEANUP="off")
    if scalars:
        env.update(SCPP_LLVM_QUANTITY_PLAN="typed" if mode=="combined" else "baseline",
                   SCPP_LLVM_SCALARS="both" if mode=="combined" else mode)
    if cleanup:
        env.update(SCPP_LLVM_SCALARS="both", SCPP_LLVM_CLEANUP=mode)
    start = time.perf_counter()
    with sp.Popen(cmd, stdin=sp.PIPE, stdout=sp.PIPE, text=True,
                  env=env) as proc:
        for i, (edit, source) in enumerate(actions):
            if i:
                if write.read_text() != source:
                    write.write_text(source)
                if edit in ("caller","undo_caller"):
                    entry.write_text(entry.read_text().replace("30000","29999") if edit=="caller"
                                     else entry.read_text().replace("29999","30000"))
                start = time.perf_counter()
            proc.stdin.write("build\n")
            proc.stdin.flush()
            r = json.loads(proc.stdout.readline())
            elapsed = 1000*(time.perf_counter()-start)
            assert "error" not in r, r
            names = [Path(k).stem for k in r["objects"]]
            assert r["compiled_objects"] == len(names) and r["resident_llvm"], (edit,r["compiled_objects"])
            if edit != "cold":
                want = [] if edit == "noop" else ["main"] if edit in ("caller","undo_caller") else ["invoice_write"]
                assert names == want and r["linked"] == bool(want), (edit, names)
            r["publication"]["rendered"] = len(r["publication"]["rendered"])
            rows.append(dict(mode=mode, iteration=iteration, edit=edit, total=elapsed,
                             native_objects=r["compiled_objects"], peak_jobs=r["peak_compile_jobs"],
                             objects=len(names) if edit=="cold" else names, linked=r["linked"],
                             compile=r["compile_ms"], link=r["link_ms"], rss_kib=peaks(proc.pid),
                             **r["publication"]))
            exe = Path(r["executable"])
            if full:
                result = sp.check_output([exe, "cycles"])
                assert result == f"{(29999 if edit=='caller' else 30000)*(2*18953+(2 if source==body else 1)+5106)} 1 1\n".encode(), result
            else:
                result = sp.run([exe], capture_output=True)
                oracle = expected.replace(b"invoice 1 ", b"invoice 2 ") if source==body else expected
                assert (result.returncode,result.stdout,result.stderr)==(8,oracle,b""), result
            if edit in ("cold","switch","fallback","restore") and not full:
                path = next(p for p in ir.rglob("*.ll") if "call ptr @scpp_llvm_get_vector_inline_record" in p.read_text()
                            and "call void @scpp_llvm_set_copy_arg_vector_inline_record" in p.read_text())
                raw = path.read_bytes()
                assert (b"%reject0" in raw)==(mode!="baseline" and edit!="fallback"), (mode,path)
                assert (b"@scpp_llvm_record_words" in raw)==(mode=="private")
                if edit=="restore":
                    assert raw == gzip.decompress((out/f"{mode}.before.ll.gz").read_bytes())
                if edit=="cold":
                    opt = sp.check_output(["clang++-18","-O2","-S","-emit-llvm",path,"-o","-"])
                    for tag,data in [("before",raw),("after",opt)]:
                        (out/f"{mode}.{tag}.ll.gz").write_bytes(gzip.compress(data,mtime=0))
            if edit=="cold":
                programs[mode] = shutil.copy2(exe,out/mode)
                if full and (scalars or os.environ.get("SCPP_VERIFY_BUILDS_ONLY") == "1"):
                    main = next(p for p in ir.rglob("*.ll") if "30000" in p.read_text() and "6170706c795f7175616e746974795f6368616e6765" in p.read_text())
                    shutil.copy2(main, out/(mode+".ll"))
        proc.stdin.close()
    assert proc.returncode==0
    (out/"build.json").write_text(json.dumps(rows))


body = provider.replace("return 1;", "return 2;")
fallback = provider.replace("return 1;", "return 1 + 0;")
for i in range(rounds):
    for mode in modes[i%len(modes):]+modes[:i%len(modes)]:
        folder = out/f"build-{mode}-{i}"
        folder.mkdir()
        session(folder,mode,[("cold",provider),("body",body),("revert",provider),("layout",changed),("restore",provider)]
                + ([("caller",provider),("undo_caller",provider)] if scalars else []),i)
        session(folder,mode,[("restart",body),("noop",body)],i)
        if not full:
            session(folder,mode,[("fallback",fallback),("restore",provider)],i)
            session(folder,modes[(modes.index(mode)+1)%3],[("switch",provider)],i)
        shutil.rmtree(folder)
        print(mode,i,flush=True)

if full:
    if os.environ.get("SCPP_VERIFY_BUILDS_ONLY") == "1":
        sys.exit(0)
    if scalars:
        programs["clang"] = Path(os.environ["CPP_EXECUTION_BUILD"])/"program"
    times = execution.measure(programs,31 if scalars else 21)
else:
    times = {}
    rng = random.Random(18)
    for arg in ["success","stale","negative"]:
        times[arg] = {m:[] for m in modes}
        for i in range(22):
            for mode in rng.sample(modes,3):
                start=time.perf_counter()
                result=sp.check_output([programs[mode],arg])
                elapsed=1000*(time.perf_counter()-start)
                assert result==(b"200000\n" if arg=="success" else b"0\n")
                if i:
                    times[arg][mode].append(elapsed)
(out/"execution.json").write_text(json.dumps(times))
for mode,exe in programs.items():
    sp.run(["/usr/bin/time","-f","%M","-o",out/(mode+".rss"),exe,"cycles" if full else "success"],
           stdout=sp.DEVNULL,check=True)
