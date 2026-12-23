"""Fresh and resident declarations report independent errors without publishing a partial build."""
import json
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


def compile_fresh(app, output, *flags):
    return subprocess.run(['php', ROOT / 'compiler/main.php', 'project', app,
                           Path(sys.argv[1]) if len(sys.argv) > 1 else ROOT / 'build/clang/native-layout/facts.json', output, '--native-reference', '--ir-cpp', '--force', *flags],
                          text=True, capture_output=True)


def signature_edits(work):
    app = work / 'signatures'
    app.mkdir()
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    source_edit(app / 'main.phs', 'return (new Host())->read(1,2);')
    model = app / 'host.phs'
    good = 'class Host { public int $field; public function read(int $x, int $y):int { return $x+$y; } }'
    broken = good.replace('int $x', 'MissingA $x').replace('int $y', 'MissingB $y').replace('):int', '):MissingR')
    source_edit(model, good)
    out = work / 'sig-out'
    proc = service(app, out)
    try:
        assert 'error' not in invoke(proc)
        baseline = artifacts(out)
        one_fixed = broken.replace('MissingA', 'int')
        for text, types in [(broken, ['MissingA', 'MissingB', 'MissingR']),
                            (broken.replace('int $field', 'BadField $field'), ['MissingA', 'MissingB', 'MissingR']),
                            (one_fixed, ['MissingB', 'MissingR']),
                            (one_fixed.replace('MissingR', 'int'), ['MissingB'])]:
            source_edit(model, text)
            resident = invoke(proc)['error'].splitlines()
            fresh = compile_fresh(app, work / 'sig-fresh', '--diagnostics=json')
            assert fresh.returncode, fresh
            items = json.loads(fresh.stderr)['diagnostics']
            expected = (['Unsupported instance field type: BadField'] if 'BadField' in text else []) + [
                'Unknown or unsupported ' + ('return' if t == 'MissingR' else 'parameter') + ' type: ' + t for t in types]
            assert [item['message'] for item in items] == expected, items
            assert [line.split(': ', 1)[1] for line in resident] == expected, resident
            for item, word in zip(items[-len(types):], types, strict=True):
                assert item['path'].endswith('/host.phs') and text[item['start']:item['end']] == word, item
            assert artifacts(out) == baseline
        # A conditional callback view depends on the first input and the result.
        # Neither missing type should cause a secondary callback-view diagnostic.
        source_edit(model, good + ' function visit(MissingFlag $flag, callback_view<void> $op):MissingResult {}')
        messages = invoke(proc)['error'].splitlines()
        assert [line.split(': ', 1)[1] for line in messages] == [
            'Unknown or unsupported parameter type: MissingFlag', 'Unknown or unsupported return type: MissingResult'], messages
        assert compile_fresh(app, work / 'sig-fresh').stderr.splitlines() == messages
        assert artifacts(out) == baseline
        source_edit(model, good)
        assert 'error' not in invoke(proc)
        assert compile_fresh(app, work / 'sig-fresh').returncode == 0
        assert artifacts(out) == artifacts(work / 'sig-fresh') == baseline
    finally:
        proc.stdin.close()
        proc.wait()


with TemporaryDirectory() as directory:
    prove(Path(directory))
    signature_edits(Path(directory))
