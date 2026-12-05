"""Link a regular sample from per-unit LLVM and verify its checked-in CLI contract."""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

php, clang, facts, filesystem, runtime, example = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
project = repo / "samples" / example
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    report = json.loads(subprocess.check_output([php, repo/"compiler/main.php", "llvm", "project", project, facts, work/"ir"]))
    exe = work / "run"
    subprocess.run([clang, "-w", "-stdlib=libc++", *report["modules"].values(), filesystem, runtime, "-o", exe], check=True)

    def verify(args, status, stdout):
        run = subprocess.run([exe, *args], cwd=work, capture_output=True, timeout=15)
        assert (run.returncode, run.stdout, run.stderr) == (status, stdout, b""), (example, args, run)

    if example.startswith("single-file-pilots/"):
        fixture = repo / "samples/single-file-pilots" / project.name
        shutil.copyfile(fixture / "input.txt", work / "input.txt")
        verify([], 0, (fixture / "expected.txt").read_bytes())
    elif example.startswith("capability-benchmarks/"):
        expected = json.loads((project / "expected.json").read_text())
        verify([], expected["exit"], expected["stdout"].encode())
    elif project.name == "link-report":
        verify([], 0, b"skipped 0\n")
        verify(["/docs/a?x=1", "/", "/docs", "?skip", "invalid", "/jobs?a=/docs"], 0,
               b"/docs 2\n/ 1\n/jobs 1\nskipped 2\n")
    elif project.name == "invoice-summary":
        verify([], 2, b"usage: invoice-summary FILE\n")
        (work / "invoice.txt").write_text("north|123\nsouth|0\nbad\nnorth|7\n")
        verify(["invoice.txt"], 0, b"north=130\nsouth=0\ninvalid=1\n")
    else:
        raise ValueError(example)
