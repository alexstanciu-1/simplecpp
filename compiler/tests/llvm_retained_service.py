"""Build the retained service through LLVM and exercise its existing PHP differentials."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

tests = Path(__file__).resolve().parent
app, facts, php, clang, linker, filesystem, json_lib, datetime, runtime = sys.argv[1:]
adapter = Path(app).parent / 'adapter/module.json'
libraries = json.loads(adapter.read_text())['artifacts']
with tempfile.TemporaryDirectory(prefix='scpp-llvm-service-') as tmp:
    work = Path(tmp)
    build = [sys.executable, tests.parent/'tools/llvm/native_build.py', work/'ir', work/'native',
             *libraries, filesystem, json_lib, datetime, runtime, '--project', app, '--facts', facts,
             '--php', php, '--clang', clang, '--compile-flag=-O2', '--jobs', '8']
    result = json.loads(subprocess.check_output(build))
    executable = result['executable']
    for name, args in [('native_decimal_literal', [php]), ('native_frontend_protocol', []),
                       ('native_module_graph', []), ('native_source_inventory', []),
                       ('native_link_inputs', []), ('native_toolchain_qualification', [clang]),
                       ('native_ninja_publication', [clang, linker])]:
        subprocess.run([sys.executable, '-B', tests/(name+'.py'), executable, *args], check=True)
    again = json.loads(subprocess.check_output(build))
    assert again['compiled_objects'] == 0 and not again['linked'], again
