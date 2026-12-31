"""Registered PHP and JS expressions bind a typed plan and invalidate on grammar or schema edits."""
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
build = Path(sys.argv[2]).resolve()
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    module = work / 'billing'
    shutil.copytree(repo / 'compiler/examples/query_provider', module)
    script = module / 'invoice_provider.php'
    env = dict(os.environ, SCPP_EXPRESSION_PROVIDERS=json.dumps({'example.invoice': str(script)}))
    out = work / 'out'
    command = ['php', repo/'compiler/main.php', 'project', module, build/'native-layout/facts.json', out, '--ir-cpp']

    def compile_project(error=None):
        result = subprocess.run(command, env=env, text=True, capture_output=True)
        if error:
            assert result.returncode and error in result.stderr, result
        else:
            assert result.returncode == 0, result
            return json.loads(result.stdout)['rebuilt']

    manifest = module / 'module.json'
    config = json.loads(manifest.read_text())
    config['expression_providers']['query']['inputs'].append('schema.version')
    schema = module / 'schema.version'
    schema.write_text('1')
    manifest.write_text(json.dumps(config))
    main = module / 'main.phs'
    # Convert the first argument before the second argument changes its source.
    arguments = """function render_id(string $value, int $next): void {
    echo "|", $value, ":", $next;
}
$id = 7;
$ids vector<int> = [7];
render_id((string)(query { Invoices.{Number WHERE Id=$id} })->id, ++$id);
$id = 7;
render_id((string)bind_invoice_Number_by_id($id)->id, ++$id);
render_id((string)$ids[0], ++$ids[0]);
$id = 7;
$records vector<BoundInvoiceNumber> = [query { Invoices.{Number WHERE Id=$id} }];
render_id((string)$records[0]->id, ++$records[0]->id);
return 0;
"""
    source = main.read_text()
    edits = '--edits' in sys.argv
    if not edits:
        source = source.replace('return 0;', arguments)
    main.write_text('data struct query {public int $x;}\nfunction make_query(): query {'
                    "$v query = ['x' => 4]; return $v;}\n" + source)
    source = main.read_text()
    expected = b'7 19 3|7:8|7:8|7:8|7:8'
    if sys.argv[1] == '--sdk':
        result = subprocess.run([build/'scpp', 'run', module], env=env, capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
        sys.exit(0)
    assert compile_project()
    if not edits:
        bundle = json.loads((out/'manifest.json').read_text())
        units = [out/path for path in bundle['translation_units']]
        headers = bundle['build']['inputs']['modules']['runtime']['root']
        subprocess.run([sys.argv[1], '-std=c++23', '-stdlib=libc++', '-fuse-ld=mold',
                        '-I', headers, *units, *bundle['link_inputs'], '-o', work/'invoice'], check=True)
        result = subprocess.run([work/'invoice'], capture_output=True)
        assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
        sys.exit(0)

    assert not compile_project()
    stamp = schema.stat()
    schema.write_text('2')
    os.utime(schema, ns=(stamp.st_atime_ns, stamp.st_mtime_ns))
    assert compile_project()
    grammar = script.read_text()
    script.write_text(grammar.replace("return 'bind_invoice_'", "return 'absent_'"))
    compile_project('Unknown provider factory')
    script.write_text(grammar)
    for old, new, error in [
            ('public int $Id;', 'public string $Id;', 'Expected string projection'),
            ('WHERE Id=$id', 'WHERE Id=$missing', 'Expected local provider capture'),
            ('Number WHERE', 'Number WITH', 'Expected Invoices.'),
    ]:
        main.write_text(source.replace(old, new))
        compile_project(error)
    # A multibyte comment distinguishes the projected field's byte offset from a character offset.
    changed = source.replace('Number WHERE', 'Missing WHERE').replace('return query {', 'return /*é*/ query {')
    main.write_text(changed)
    bad = subprocess.run([*command, '--diagnostics=json'], env=env, capture_output=True, text=True)
    assert bad.returncode, bad
    diagnostic, = json.loads(bad.stderr)['diagnostics']
    assert diagnostic['start'] == changed.encode().index(b'Missing WHERE'), diagnostic
    assert 'Expected string projection' in diagnostic['message'], diagnostic
    main.write_text(source)
    env['SCPP_EXPRESSION_PROVIDERS'] = '{}'
    compile_project('Expression provider is not installed')
    del config['expression_providers']
    manifest.write_text(json.dumps(config))
    main.write_text('function query(int $x):int {return $x;} return query(0);')
    (module/'lookup.js').write_text('function ordinary():int {return 1;}')
    assert compile_project()
