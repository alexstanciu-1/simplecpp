"""Fresh and resident declarations report independent errors without publishing a partial build."""
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from app_namespace_native import ROOT, artifacts, invoke, service
from extends_native import source_edit


def prove(work):
    app = work / 'app'
    app.mkdir()
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    model = app / 'model.phs'
    api = app / 'api.phs'
    # Both derived classes reach the same failing base. Neither adds a diagnostic.
    source_edit(app / 'holders.phs', 'class Left extends Model {} class Right extends Model {}')
    source_edit(app / 'main.phs', '$p=new Model(); echo read($p); return 8;')
    good_model = 'class Model {public int $a=1; public int $b=2;}'
    good_api = 'function read(Model $p):int {return $p->a+$p->b;} function other():int {return 7;}'
    bad_model = good_model.replace('int $a', 'MissingA $a').replace('int $b', 'MissingB $b')
    bad_api = good_api.replace('other():int', 'other():MissingReturn')
    source_edit(model, good_model)
    source_edit(api, good_api)
    output = work / 'resident'
    process = service(app, output)
    try:
        assert 'error' not in invoke(process)
        baseline = artifacts(output)
        source_edit(api, bad_api)
        for text, fields in [(bad_model, ['MissingA', 'MissingB']), (bad_model, ['MissingA', 'MissingB']),
                             (bad_model.replace('MissingA', 'int'), ['MissingB']), (good_model, [])]:
            source_edit(model, text)
            resident = invoke(process)['error'].splitlines()
            fresh = compile_fresh(app, work / 'fresh')
            assert fresh.returncode and fresh.stderr.splitlines() == resident, (fresh.stderr, resident)
            expected = ['Unknown or unsupported return type: MissingReturn',
                        *['Unsupported instance field type: ' + field for field in fields]]
            assert [line.split(': ', 1)[1] for line in resident] == expected, resident
            assert artifacts(output) == baseline
        source_edit(api, good_api)
        assert 'error' not in invoke(process)
        fresh = compile_fresh(app, work / 'fresh')
        assert fresh.returncode == 0, fresh.stderr
        assert artifacts(output) == artifacts(work / 'fresh') == baseline
    finally:
        process.stdin.close()
        process.wait()


def compile_fresh(app, output):
    return subprocess.run(['php', ROOT / 'compiler/main.php', 'project', app,
                           Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / 'build/clang/native-layout/facts.json', output, '--force'],
                          text=True, capture_output=True)


with TemporaryDirectory() as directory:
    prove(Path(directory))
