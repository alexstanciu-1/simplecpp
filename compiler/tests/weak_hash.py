"""Exercise the public weak hash contract against generated application storage."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, compiler, facts, runtime = sys.argv[1:]
here = Path(__file__).resolve().parent
repo = here.parents[1]
node, source = (here / "weak_hash.phs").read_text().split("\n", 1)
with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp)
    app, out = root / "app", root / "out"
    app.mkdir()
    (app / "module.json").write_text('{"name":"Probe","dependencies":{"runtime":{"modules":["numeric"]}}}')
    (app / "node.phs").write_text(node)

    def prepare(body, error=None):
        (app / "main.phs").write_text(body)
        run = subprocess.run([php, "compiler/main.php", "project", app, facts, out, "--force"],
                             cwd=repo, capture_output=True, text=True)
        if error:
            assert run.returncode and error in run.stderr, run.stderr
        else:
            assert run.returncode == 0, run.stderr
            assert "warning:" not in run.stderr, run.stderr

    prepare(source.replace('$cache->lock("first")', '$cache["first"]'), "Use lock(key)")
    for call in ('lock("x")', 'prune_expired()'):
        prepare('function bad(const weak_hash<Node,string> &$c):void { $c->' + call + '; }\n' + source,
                "Cannot write through read-only reference")
    prepare(source)
    subprocess.run([compiler, "-std=c++23", "-stdlib=libc++", "-Iruntime/generated/public",
                    *out.rglob("*.cpp"), runtime, "-o", root / "run"], cwd=repo, check=True)
    subprocess.run([root / "run"], check=True)
