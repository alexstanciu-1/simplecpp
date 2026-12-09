"""Exercise the public weak hash contract against generated application storage."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, compiler, facts, runtime = sys.argv[1:]
here = Path(__file__).resolve().parent
repo = here.parents[1]
fixture = here / "fixtures/lowered_ir/weak_hash"
node = (fixture / "node.phs").read_text()
source = (fixture / "main.phs").read_text()
with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    app, out = root / "app", root / "out"
    app.mkdir()
    (app / "module.json").write_text('{"name":"Probe","dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / "node.phs").write_text(node)
    (app / "keys.js").write_bytes((fixture / "keys.js").read_bytes())

    def prepare(body, error=None, warnings=0):
        (app / "main.phs").write_text(body)
        run = subprocess.run([php, "compiler/main.php", "project", app, facts, out, "--force"],
                             cwd=repo, capture_output=True, text=True)
        if error:
            assert run.returncode and error in run.stderr, run.stderr
        else:
            assert run.returncode == 0, run.stderr
            assert run.stderr.count("warning: hash<weak<T>, K>") == warnings, run.stderr

    prepare(source, warnings=1)
    quiet = source.replace("$raw hash<", "$raw intentional hash<")
    prepare(quiet.replace('$cache->lock("first")', '$cache["first"]'), "Use lock(key)")
    for call in ('lock("x")', 'prune_expired()'):
        prepare('function bad(const weak_hash<Node,string> &$c):void { $c->' + call + '; }\n' + quiet,
                "Cannot write through read-only reference")
    prepare(quiet)
    subprocess.run([compiler, "-std=c++23", "-stdlib=libc++", "-Iruntime/generated/public",
                    *out.rglob("*.cpp"), runtime, "-o", root / "run"], cwd=repo, check=True)
    result = subprocess.run([root / "run"], capture_output=True)
    expected = (b"firstlast:2:3:1:1|raw:gone,last,|live:first,last,"
                b"|raw:gone,last,expired,tail,|live:first,last,expired,tail,"
                b"|raw:gone,last,expired,tail,|live:first,last,tail,"
                b"|raw:17,23,|live:1,23,")
    assert (result.returncode, result.stdout, result.stderr) == (0, expected, b""), result
