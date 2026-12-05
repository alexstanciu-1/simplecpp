"""Pattern 1. Set SCPP_PATTERN_EVIDENCE to collect plans and IR and run the extended cases."""
from pathlib import Path
import gzip
import hashlib
import json
import os
import re
import subprocess as sp
import sys
import tempfile

php, clang, facts, runtime, worker = sys.argv[1:]
driver = Path(__file__).resolve().parents[1]/"tools/llvm/native_build.py"
evidence = os.environ.get("SCPP_PATTERN_EVIDENCE")
provider = """
function bump(int &$x):int { $x++; return $x; }
function add(int $a, int $b):int { return $a+$b; }
"""
caller = """
function fold(int $limit):int {
    $i int=0; $sum int=0; $x int=0;
    while ($i < $limit) {
        $i++;
        if ($i === 2) { continue; }
        if ($i === 5) { break; }
        $sum = $sum + add($x,bump($x));
    }
    if ($i < 0 && bump($x) > 0) { return 99; }
    if ($x === 3 || bump($x) < 0) { return $sum + $x; }
    return 88;
}
return fold(8);
"""
reports = []
def run(work, backend, edits, suffix="phs"):
    app = work/"app"
    app.mkdir(parents=True,exist_ok=True)
    (app/"module.json").write_text(json.dumps({"entry":"main."+suffix}))
    env = dict(os.environ,SCPP_LLVM_DUMP_PLAN="1")
    env.pop("SCPP_LLVM_BACKEND",None)
    if backend:
        env["SCPP_LLVM_BACKEND"]=backend
    cmd = [sys.executable,driver,work/"ir",work/"native",runtime,"--project",app,"--php",php,
           "--facts",facts,"--clang",clang,"--resident","--worker",worker,"--jobs","2","--compile-flag=-O2"]
    exe = work/"native/program"
    with (work/"plans").open("w") as log, sp.Popen(cmd,stdin=sp.PIPE,stdout=sp.PIPE,stderr=log,text=True,env=env) as proc:
        try:
            for label,files,want,objects in edits:
                for name,source in files.items():
                    path=app/(name+"."+suffix)
                    if source is None:
                        path.unlink()
                    else:
                        path.write_text(source)
                previous=hashlib.sha256(exe.read_bytes()).digest() if exe.exists() else None
                proc.stdin.write("build\n")
                proc.stdin.flush()
                result=json.loads(proc.stdout.readline())
                if isinstance(want,str):
                    assert "error" in result and want in result["error"], (label,result)
                    if previous:
                        assert previous==hashlib.sha256(exe.read_bytes()).digest()
                    reports.append(dict(case=label,rejected=True))
                    continue
                assert "error" not in result, (label,result)
                names=sorted(Path(k).stem for k in result["objects"])
                assert (names,result["compiled_objects"],result["linked"])==(objects,len(objects),bool(objects)), (label,result)
                exe=Path(result["executable"])
                r=sp.run([exe],capture_output=True,timeout=3)
                expected=(want,b"",b"") if isinstance(want,int) else want
                assert (r.returncode,r.stdout,r.stderr)==expected,(label,r,expected)
                reports.append(dict(case=label,objects=names,linked=result["linked"],exit=r.returncode))
                if backend=="fresh":
                    modules=[p.read_text() for p in (work/"ir").glob("*.ll")]
                    assert modules and all("; scpp LLVM fresh" in s and "%frame" not in s for s in modules)
                    if label in ("split","unity","recovered"):
                        snapshot=sorted(modules)
                        if label=="split":
                            (work/"snapshot").write_text(json.dumps(snapshot))
                        if label=="recovered":
                            assert snapshot==json.loads((work/"snapshot").read_text())
                        if evidence and label!="recovered":
                            save(label,modules,work/"plans")
        finally:
            proc.stdin.close()
    assert proc.returncode==0
    assert "Warning:" not in (work/"plans").read_text(), (work/"plans").read_text()[-500:]

def save(label,modules,log):
    out=Path(evidence)
    out.mkdir(exist_ok=True,parents=True)
    plans=[json.loads(line) for line in log.read_text().splitlines() if line.startswith("{")]
    assert len(plans)==4, plans
    (out/(label+".json")).write_text(json.dumps(plans,indent=2))
    for ir in modules:
        unit="main" if "@main(" in ir else "provider"
        opt=sp.check_output([clang,"-O2","-S","-emit-llvm","-x","ir","-","-o","-"],input=ir,text=True)
        for tag,source in [("before",ir),("after",opt)]:
            (out/f"{label}.{unit}.{tag}.ll.gz").write_bytes(gzip.compress(source.encode(),mtime=0))
        if unit=="main":
            fold=next(f for f in re.findall(r"^define .*?^}",opt,re.S|re.M) if "666f6c64" in f.splitlines()[0])
            assert ("call i64 @scalar_" in fold)==(label=="split")
            if label=="split":
                assert "phi i64" in fold and "alloca i64" in fold
            else:
                assert "alloca" not in fold

with tempfile.TemporaryDirectory() as folder:
    root=Path(folder)
    split=root/"split"
    changed=provider.replace("return $a+$b","return $a+$b+1")
    run(split,"fresh",[("split",dict(main=caller,provider=provider),12,["main","provider"]),
                       ("body",dict(provider=changed),15,["provider"]),
                       ("unsupported",dict(main='$m string="no"; echo $m; return 0;'),"Fresh LLVM",None)])
    run(split,"fresh",[("recovered",dict(main=caller,provider=provider),12,["provider"]),
                       ("noop",{},12,[])])
    if evidence:
        run(root/"unity","fresh",[("unity",dict(main=provider+caller),12,["main"])])
        run(split,"fresh",[("deleted",dict(provider=None),"",None),
                           ("restored",dict(provider=provider),12,[]),
                           ("signature",dict(provider=provider.replace("int &$x","int $x")),88,["main","provider"])])
        switch=root/"switch"
        run(switch,None,[("default",dict(main='$m string="legacy"; echo $m; return 0;'),(0,b"legacy",b""),["main"])])
        run(switch,"fresh",[("switch-rejected",{},"Fresh LLVM",None),
                            ("switch",dict(main="return 5;"),5,["main"])])
        run(switch,"llvm_try1",[("switch-back",{},5,["main"])])
        run(switch,"unknown",[("bad-backend",{},"Unknown SCPP_LLVM_BACKEND",None)])
        run(root/"overflow","fresh",[("overflow",dict(main="function large():int {return 2147483648;} return large();"),
           (1,b"",b"Entry return is outside native int range\n"),["main"])])
        alias = """
function alias_pair(int &$a, int &$b):int { $a++; $b++; return $a; }
function select_value(int $x):int {
    if ($x < 1) { return 1; } elseif ($x === 2) { return 2; } else { return $x*3-1; }
}
$x int=1;
alias_pair($x,$x);
return select_value($x);
"""
        run(root/"alias","fresh",[("alias",dict(main=alias),8,["main"])])
        for suffix,fn,entry in [
            ("cpp","int step(int x){return x+2;}","return step(5);"),
            ("js","function step(x:int):int {return x+2;}","return step(5);"),
            ("py","def step(x: int) -> int:\n    return x+2\n","return step(5)\n"),
        ]:
            work=root/suffix
            run(work,"fresh",[(suffix,dict(main=entry,provider=fn),7,["main","provider"]),
                              (suffix+"-edit",dict(provider=fn.replace("+2","+3")),8,["provider"]),
                              (suffix+"-delete",dict(provider=None),"",None)],suffix)
            run(work,"fresh",[(suffix+"-recover",dict(provider=fn),7,["provider"])],suffix)
            clean=root/(suffix+"-clean")
            run(clean,"fresh",[(suffix+"-clean",dict(main=entry,provider=fn),7,["main","provider"])],suffix)
            assert sorted(p.read_bytes() for p in (work/"ir").glob("*.ll"))==sorted(p.read_bytes() for p in (clean/"ir").glob("*.ll"))
        (Path(evidence)/"report.json").write_text(json.dumps(reports,indent=2))
