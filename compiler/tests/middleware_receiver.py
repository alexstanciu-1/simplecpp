"""Compare both C++ emitters in one output directory, including cache switches."""
import json
import os
import subprocess
import tempfile
import string_selection_case as selection
from pathlib import Path
from app_namespace_native import service, invoke, write_build, artifacts
from extends_native import source_edit

provider=selection.functions + """
class Tag {
    public int $id;
    public function __construct(int $id) { $this->id=$id; }
    public function __destruct() { echo "D",$this->id; }
    public function mix(int $first,int &$second,int $third=3):int { $second++; return $first*100+$second*10+$third; }
    public function add(int $n):int { return $this->id+$n; }
}
struct Quote { public int $n=3; }
function post(Tag $a,Quote $q):int { $a->id=$q->n; return $a->id; }
function replace_tag(Tag &$a,int $n):int { $a=new Tag(9); return 4/$n; }
function check(int $n):int { echo "C"; return $n; }
"""
main=r'$original string="many-characters-for-the-heap\0X"; ' + selection.checks + "$a=new Tag(5); echo $a->add(replace_tag($a,1)); $q Quote; echo post($a,$q); return 8;"
cases=[("$a=new Tag(5); $n int=4; echo $a->mix(second:$n,first:check($n)); return 8;",(8,b"C453D5",b"")),
       (main,(8,selection.trace+b"D593D3",b"")),
       (main.replace("a,1","a,0"),(1,selection.trace+b"D5D9",b"division_by_zero\n")),
       ("$a ?Tag; echo $a->add(check(1)); return 8;",(1,b"",b"ownership_empty_access\n"))]
with tempfile.TemporaryDirectory() as tmp:
    app,ir,native=(Path(tmp)/x for x in ("app","ir","native"))
    for d in (app,ir,native):d.mkdir()
    (app/"module.json").write_text('{"entry":"main.phs"}')
    (app/"provider.phs").write_text(provider)
    (app/"main.phs").write_text(main)
    for mode in ("cpp","cpp_via_middleware","cpp"):
        os.environ["SCPP_CPP_BACKEND"]=mode
        with service(app,ir) as proc:
            for source,expected in cases+[cases[0]]:
                if (app/"main.phs").read_text()!=source:source_edit(app/"main.phs",source)
                report=invoke(proc)
                assert "error" not in report,report
                code=b"".join(artifacts(ir).values())
                assert (b"stored_value" in code)==(mode!="cpp"),mode
                assert (b"auto& selected_payload" in code)==(mode!="cpp"),mode
                units=json.loads((ir/"manifest.json").read_text())["translation_units"]
                subprocess.run(write_build(native,[ir/u for u in units]),cwd=native,check=True,stdout=subprocess.DEVNULL)
                result=subprocess.run([native/"program"],capture_output=True)
                assert (result.returncode,result.stdout,result.stderr)==expected,(mode,result)
            proc.stdin.close()
