"""Run the same billing source revisions as the C++ matrix through fresh LLVM."""
import json
import os
from pathlib import Path
import shutil
import statistics
import subprocess
import sys
import time

from billing_edits import five_file_edit

model, out = map(Path, sys.argv[1:])
out.mkdir()
app = out/'app'
shutil.copytree(model, app)
manifest = json.loads((app/'openm3.module.json').read_text())
(app/'module.json').write_text(json.dumps(manifest))
edits = five_file_edit(app, manifest)
root = Path(__file__).resolve().parents[3]
build = root/'build/clang'
env = dict(os.environ, SCPP_LLVM_BACKEND='fresh', SCPP_LLVM_VERIFY_PLAN='1')
cmd = [sys.executable, root/'compiler/tools/llvm/native_build.py', out/'ir', out/'native', build/'libscpp_runtime.a',
       '--project', app, '--facts', build/'native-layout/facts.json', '--resident', '--worker', build/'scpp_llvm_worker',
       '--clang', 'clang++-18', '--compile-flag=-O2', '--jobs', '8']
rows = []
for labels in [('cold', 'edit', 'revert'), ('restart-edit', 'noop')]:
    proc = None
    try:
        for label in labels:
            if label in ('edit', 'revert', 'restart-edit'):
                for path, versions in edits.items():
                    path.write_text(versions[label != 'revert'])
            start = time.monotonic_ns()
            if proc is None:
                proc = subprocess.Popen(cmd, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True, env=env)
            proc.stdin.write('build\n')
            proc.stdin.flush()
            report = json.loads(proc.stdout.readline())
            elapsed = (time.monotonic_ns()-start)/1e6
            assert 'error' not in report, report
            if label != 'cold':
                expected = set() if label == 'noop' else {p.name for p in edits}
                assert {Path(k).name for k in report['objects']} == expected, report
                assert report['compiled_objects'] == len(expected) and report['linked'] == bool(expected), report
            runs = []
            for _ in range(7):
                start = time.monotonic_ns()
                p = subprocess.run([report['executable']], capture_output=True, timeout=5)
                runs.append((time.monotonic_ns()-start)/1e6)
                assert (p.returncode, p.stdout, p.stderr) == (0, b'Billing workflows passed.\n', b''), p
            rows.append(dict(mode='fresh', stage=label, total_ms=elapsed, program_ms=statistics.median(runs), **report))
            (out/'observations.json').write_text(json.dumps(rows, indent=2))
    finally:
        if proc is not None:
            proc.stdin.close()
            assert proc.wait() == 0
