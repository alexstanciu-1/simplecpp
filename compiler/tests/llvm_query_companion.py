"""Cross-language query companion edits, deletion, recovery and restart."""
import hashlib
import json
import os
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

repo = Path(__file__).resolve().parents[2]
php, clang, facts, archive, worker = sys.argv[1:]
with tempfile.TemporaryDirectory() as tmp:
    work = Path(tmp)
    app = work/'billing'
    shutil.copytree(repo/'compiler/examples/query_companion', app)
    tool = app/'emulator.py'
    manifest = app/'module.json'
    config = json.loads(manifest.read_text())
    config['expression_providers']['query']['inputs'] = ['schema.offset']
    manifest.write_text(json.dumps(config))
    schema = app/'schema.offset'
    schema.write_text('0')
    stamp = schema.stat()
    provider = tool.read_text().replace('import sys', 'import sys\nfrom pathlib import Path').replace(
        "(${param['name']});", "(${param['name']}+{int(Path(__file__).with_name('schema.offset').read_text())});")
    tool.write_text(provider)
    env = dict(os.environ, SCPP_EXPRESSION_PROVIDERS=json.dumps({'example.openm3': {'executable': str(tool)}}))
    js = app/'lookup.js'
    original = js.read_text()
    php_unit, js_unit = 'billing/main.phs', 'billing/lookup.js'
    companions = {u+'#generated.phs' for u in (php_unit, js_unit)}
    command = [sys.executable, repo/'compiler/tools/llvm/native_build.py', work/'ir', work/'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident', '--worker', worker]
    for stage in ('initial', 'unchanged-restart', 'schema-restart', 'repair-ir', 'provider-restart'):
        if stage == 'schema-restart':
            schema.write_text('5')
            os.utime(schema, ns=(stamp.st_atime_ns, stamp.st_mtime_ns))
        if stage == 'provider-restart':
            tool.write_text(provider.replace("int(Path(", "3+int(Path("))
        if stage == 'repair-ir':
            generated = work/'ir'/(hashlib.sha256((php_unit+'#generated.phs').encode()).hexdigest()+'.ll')
            pristine = generated.read_bytes()
            generated.write_bytes(b'; invalidated\n')
        with subprocess.Popen(command, env=env, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as proc:
            try:
                def check(units, output, diagnostic=None):
                    proc.stdin.write('build\n')
                    proc.stdin.flush()
                    report = json.loads(proc.stdout.readline())
                    if diagnostic:
                        assert diagnostic in report.get('error', ''), report
                        exe = work/'native/program'
                    else:
                        assert 'error' not in report, report
                        assert set(report['objects']) == units and report['compiled_objects'] == len(units), report
                        assert report['linked'] == bool(units), report
                        exe = report['executable']
                    assert subprocess.check_output([exe]) == output
                    return report
                if stage == 'unchanged-restart':
                    report = check(set(), b'7 11 19')
                    assert report['publication']['prepared'] == 0 and report['publication']['rendered'] == [], report
                    continue
                if stage == 'schema-restart':
                    check(companions, b'12 16 24')
                    schema.write_text('2')
                    os.utime(schema, ns=(stamp.st_atime_ns, stamp.st_mtime_ns))
                    check(companions, b'9 13 21')
                    check(set(), b'9 13 21')
                    continue
                if stage == 'provider-restart':
                    check(companions, b'12 16 24')
                    check(set(), b'12 16 24')
                    continue
                if stage == 'repair-ir':
                    check(set(), b'9 13 21')
                    assert generated.read_bytes() == pristine
                    continue
                check({php_unit, js_unit} | companions, b'7 11 19')
                js.write_text('function jsLookup(id:int):int {return id+1;}')
                check({js_unit}, b'7 11 20')
                gone = hashlib.sha256((js_unit+'#generated.phs').encode()).hexdigest()+'.ll'
                assert not (work/'ir'/gone).exists()
                js.write_text(original)
                check({js_unit, js_unit+'#generated.phs'}, b'7 11 19')
                tool.write_text(provider.replace('return {helper}', 'return missing_{helper}'))
                check(None, b'7 11 19', 'Unknown function')
                tool.write_text(provider)
                check(set(), b'7 11 19')
            finally:
                proc.stdin.close()
        assert proc.returncode == 0
