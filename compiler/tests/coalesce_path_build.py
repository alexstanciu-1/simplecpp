"""Build the CLI shared by the nested conditional-write path scenarios."""
import json
from pathlib import Path
import subprocess
import sys

from app_namespace_native import invoke, service
from native_build import write_build


def build(work, source):
    app, out = work / "app", work / "out"
    app.mkdir()
    (app / "module.json").write_text("{}")
    (app / "main.phs").write_text(source)
    if '--llvm' in sys.argv:
        _, _, php, clang, facts, archive = sys.argv[1:]
        driver = Path(__file__).resolve().parents[1] / 'tools/llvm/native_build.py'
        result = subprocess.run([sys.executable, driver, out, work / 'native', archive, '--project', app,
            '--php', php, '--clang', clang, '--facts', facts, '--compile-flag=-O2'], check=True, stdout=subprocess.PIPE)
        return json.loads(result.stdout)['executable']
    else:
        proc = service(app, out)
        try:
            result = invoke(proc)
            assert "error" not in result, result
        finally:
            proc.stdin.close()
            proc.wait()
        manifest = json.loads((out / "manifest.json").read_text())
        subprocess.run(write_build(work, [out / file for file in manifest["translation_units"]]), cwd=work, check=True)
        return work / 'program'
