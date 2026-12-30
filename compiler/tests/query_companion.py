"""Compile pipe-generated companion units, execute both projections and exercise incremental publication."""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
build = Path(sys.argv[2]).resolve()
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'billing'
    shutil.copytree(repo/'compiler/examples/query_companion', app)
    tool = app/'emulator.py'
    env = dict(os.environ, SCPP_EXPRESSION_PROVIDERS=json.dumps({'example.openm3': {'executable': str(tool)}}))
    out = work/'out'
    command = ['php', repo/'compiler/main.php', 'project', app, build/'native-layout/facts.json', out, '--ir-cpp']

    def compile_project(error=None):
        result = subprocess.run(command, env=env, text=True, capture_output=True, timeout=30)
        if error:
            assert result.returncode and error in result.stderr, result
        else:
            assert result.returncode == 0, result
            return json.loads(result.stdout)['rebuilt']

    manifest = out/'manifest.json'
    assert compile_project()
    assert not compile_project()
    bundle = json.loads(manifest.read_text())
    by_source = {key: out/path for key, path in bundle['sources'].items()}
    assert {key for key in by_source if not key.startswith('interface_')} == {
        'billing/main.phs', 'billing/lookup.js', 'billing/main.phs#generated.phs', 'billing/lookup.js#generated.phs'}
    assert sum(key.startswith('interface_') for key in by_source) == 2
    companion = by_source['billing/main.phs#generated.phs']
    caller = by_source['billing/main.phs']
    emitted = caller.read_text()
    if 'fn_scpp_expr_' in emitted:
        calls = re.findall(r'^    (fn_scpp_expr_[a-f0-9]+)\((\w+), .+\);$', emitted, re.M)
        assert len({name for name, _ in calls}) == 2
        assert all(re.search(rf'^void {name}\(.*\) \{{$', companion.read_text(), re.M) for name, _ in calls)
        projected, = [slot for _, slot in calls if slot != 'result']
        assert re.search(rf'= {projected}\.f_Invoices;', emitted)
        assert any(slot == 'result' for _, slot in calls)
    else:
        calls = re.findall(r'return \(?(scpp_expr_[a-f0-9]+_)\(', emitted)
        assert len(set(calls)) == 2 and all(name in companion.read_text() for name in calls)
        assert re.search(r'return \(scpp_expr_\w+\(var_id\)\)\.Invoices;', emitted)
        assert re.search(r'return scpp_expr_\w+\(var_id\);', emitted)
    config = work/'toolchain.json'
    config.write_text(json.dumps(dict(cxx=sys.argv[1], flags=['-std=c++23', '-stdlib=libc++'])))
    subprocess.run(['php', repo/'compiler/main.php', 'build', app, build/'native-layout/facts.json',
                    work/'llvm', work/'native', config], env=env, check=True, timeout=60)
    assert subprocess.check_output([work/'native/program']).strip() == b'7 11 19'

    source = app/'main.phs'
    original = source.read_text()
    # The second capture in findApp uses the projection of another provider expression.
    # This provider withholds every body until it has all four typed requests.
    emulator = tool.read_text()
    buffered = """    if request['op'] == 'generate':
        response['body'] += '/*' + ('x' * 100000) + '*/'
        queued.append(response)
        if len(queued) == 4:
            for reply in queued:
                print(json.dumps(reply), flush=True)
    else:
        print(json.dumps(response), flush=True)"""
    tool.write_text(emulator.replace('plans = {}', 'plans = {}\nqueued = []').replace(
        '    print(json.dumps(response), flush=True)', buffered))
    source.write_text(original.replace('return query { ROOT',
        '$previous = query { Invoices.{Id WHERE Id=$id} }; $id = $previous[0]->Id; return query { ROOT'))
    assert compile_project()
    tool.write_text(emulator)
    source.write_text(original)
    assert compile_project()
    mtime = companion.stat().st_mtime_ns
    source.write_text('// unrelated comment\n'+original)
    assert compile_project() and companion.stat().st_mtime_ns == mtime
    last_good = manifest.read_bytes()
    source.write_text(original.replace('$seed + 1', '"wrong"'))
    compile_project('Invoice Id requires an integer')
    assert manifest.read_bytes() == last_good

    emulator = tool.read_text()
    source.write_text(original)
    tool.write_text(emulator.replace("print(json.dumps(response)", "print(json.dumps(dict(response, id=-1))"))
    compile_project('Invalid provider response')
    tool.write_text(emulator.replace('for line in sys.stdin.buffer:', 'sys.exit(1)\nfor line in sys.stdin.buffer:'))
    compile_project('Provider closed its output')
    tool.write_text(emulator.replace('return {helper}', 'return missing_{helper}'))
    compile_project('Unknown function')
    assert manifest.read_bytes() == last_good
    tool.write_text(emulator)

    retained = r'''
require $argv[1];
require dirname($argv[1]).'/host/library.php';
$p = new scpp\compiler\Incremental_Project($argv[2], $argv[3],new scpp\compiler\entry_target(31));
$run = fn() => scpp\compiler\Library_Build::with_project($argv[2], $argv[3], null, false,
    fn($session) => $p->run(candidate: $session));
$run();
if ($run()['emitted_sources'] !== []) throw new Exception('Warm build emitted code');
file_put_contents($argv[2].'/lookup.js','function jsLookup(id:int):int {return id;}');
$run();
'''
    subprocess.run(['php','-r',retained,repo/'compiler/boot.php',app,work/'live'],env=env,check=True)
    live = json.loads((work/'live/manifest.json').read_text())
    assert 'billing/lookup.js#generated.phs' not in live['sources']
    js = by_source['billing/lookup.js#generated.phs']
    assert compile_project() and not js.exists()
    for path in live['translation_units']:
        assert (work/'live'/path).read_bytes() == (out/path).read_bytes()
    source.write_text(original.replace('query { ROOT Invoices.{Id WHERE Id=$id} }', 'orm_read_invoices($id)'))
    assert compile_project()
    assert len(set(re.findall(r'\b(?:fn_)?scpp_expr_[a-f0-9]+_?\b', companion.read_text()))) == 1

    # The provider spells the root model from global scope, just like an authored PHP return.
    model = r'Omi\OpenM3\InvoiceProject\App'
    (app/'root.phs').write_text(r'namespace Omi\OpenM3\InvoiceProject {'
                               'data class App { public vector<int> $Invoices; }}')
    config = json.loads((app/'module.json').read_text())
    config['sources'].append('root.phs')
    (app/'module.json').write_text(json.dumps(config))
    tool.write_text(emulator.replace("root_type='App'", f'root_type={model!r}'))
    source.write_text(f'function readInvoices(int64 $arg0): {model} {{return new {model}();}}\n'
                      f'function orm_read_invoices(int64 $id): {model} {{'
                      '$app = readInvoices($id); $app->Invoices = [$id]; return $app;}\n'
                      '$id = 6 + 1; $rows = query { Invoices.{Id WHERE Id=$id} };\n'
                      'echo $rows[0]; return 0;')
    assert compile_project()
    assert not compile_project()
