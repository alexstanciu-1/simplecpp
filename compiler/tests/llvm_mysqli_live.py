"""Execute the existing transaction, binding, batch and cursor proofs against a private MariaDB."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from database_desktop_native import database

php, clang, facts, library, runtime = sys.argv[1:]
repo = Path(__file__).resolve().parents[2]


def build(work, module, source, compiler, negatives):
    app = work/'source'
    app.mkdir()
    (app/'module.json').write_text(json.dumps({'general_api': True, 'dependencies': {'runtime': {'modules': [module]}}}))
    main = app/'main.phs'
    main.write_text(source)
    result = subprocess.run([php, repo/'compiler/main.php', 'llvm', 'project', app, facts, work/'ir'],
                            text=True, capture_output=True)
    assert result.returncode == 0, (result.stdout, result.stderr)
    modules = json.loads(result.stdout)['modules']
    subprocess.run([compiler, '-stdlib=libc++', '-O2', *modules.values(), library, runtime, '-lmariadb', '-o', work/'run'],
                   check=True)
    for invalid, diagnostic in negatives:
        main.write_text(invalid)
        report = subprocess.run([php, repo/'compiler/tests/llvm_entry_resident.php', app, facts, work/'invalid.ll'],
                                input='build\n', text=True, capture_output=True)
        assert diagnostic in json.loads(report.stdout).get('error', ''), (report.stdout, report.stderr)


with tempfile.TemporaryDirectory(prefix='llvm-db-') as directory:
    database(Path(directory), clang, build)
