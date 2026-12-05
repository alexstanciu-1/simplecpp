"""Chained operands execute once, in source order, and stop at the first false comparison."""
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
source = '''def pick(trace: dynamic, step: int, previous: int, i: int) -> int:
    if trace["step"] != previous:
        trace["error"] = 1
    trace["step"] = step
    return i
trace: dynamic = {"step": 0, "error": 0}
h: hash<int,int> = {4: 99}
if pick(trace,1,0,3) < pick(trace,2,1,2) < pick(trace,99,2,8):
    return 1
if not (pick(trace,3,2,1) < pick(trace,4,3,4) in h):
    return 2
if pick(trace,5,4,4) not in h:
    return 3
small: vector<int> = [1, 4]
large: vector<int> = [9007199254740993]
if True not in small or 4.0 not in small or 9007199254740992.0 in large or "1" in small:
    return 7
box: mixed = {1: "int", "1": "text"}
if box[1] != "int" or box["1"] != "text":
    return 4
return 8 if trace["error"] == 0 and trace["step"] == 5 else 5
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    unit = work / 'main.py'
    unit.write_text(source)
    for backend, suffix in [('cpp', '.cpp'), ('llvm', '.ll')]:
        generated, exe = work / ('main'+suffix), work / backend
        subprocess.run([php, repo/'compiler/main.php', backend, 'py', unit, facts, generated], check=True)
        subprocess.run([clang, '-w', '-std=c++23', '-stdlib=libc++', '-I', repo/'runtime/generated/public',
                        generated, archive, '-o', exe], check=True)
        run = subprocess.run([exe], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (8, b'', b''), run
