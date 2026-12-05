"""Use the native data record fixture and change a default with a restarted LLVM compiler."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from data_records_native import caller, records

php, clang, facts, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    (app / 'main.phs').write_text(caller)
    for version, expected in ((1, b'818C21C21216M7'), (4, b'848C21C21216M7')):
        (app / 'records.phs').write_text(records.replace('$version=1', '$version=' + str(version)))
        emitted = subprocess.check_output([php, repo / 'compiler/main.php', 'llvm', 'project', app, facts, work / 'ir'])
        modules = json.loads(emitted)['modules']
        exe = work / 'program'
        subprocess.run([clang, '-w', '-stdlib=libc++', *modules.values(), runtime, '-o', exe], check=True)
        result = subprocess.run([exe], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (8, expected, b''), result
