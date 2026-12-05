"""Verify cross-unit object reuse and executable output before and after restart."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, worker, *scenario = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'app'
    app.mkdir()
    manifest = {}
    if scenario == ['unsigned-hash']:
        manifest = {'dependencies': {'runtime': {'modules': ['numeric']}}}
        changed = app / 'provider.phs'
        (app / 'model.phs').write_text('struct Part {public int $n;}')
        original = ('function prices(uint32 $k):hash<Part,uint32> {$p Part;$p->n=7;'
                    '$h hash<Part,uint32>=[$k=>$p];return $h;}'
                    'function drop(hash<Part,uint32> $h,uint32 $k):int {$h->remove($k);return count($h);}')
        edited = original.replace('$p->n=7;', '$p->n=9;')
        (app / 'main.phs').write_text('$k uint32=4294967295;$h=prices($k);'
                                      'echo drop($h,$k),":";foreach($h as $id=>$p){echo $id,":",$p->n;}return 0;')
        cold = ['main', 'model', 'provider']
        rebuilt = 'provider'
        before, after = b'0:4294967295:7', b'0:4294967295:9'
    elif scenario == ['shared-callback']:
        changed = app / 'callbacks.phs'
        (app / 'model.phs').write_text('struct Key {public int $n=3;}')
        table = 'hash<function<int()>,shared<Key>>'
        original = (f'function callbacks(shared<Key> $key):vector<{table}> {{'
                    f'$h {table}=[];$h[$key]=function()use($key):int{{return $key->n+4;}};return [$h];}}')
        edited = original.replace('$key->n+4', '$key->n+6')
        (app / 'consumer.phs').write_text(
            f'function read_one(vector<{table}> $v,shared<Key> $key):int {{'
            '$h=$v[0];$v->clear();$f=$h[$key];$h->clear();return $f();}')
        (app / 'main.phs').write_text(
            '$key=new Key();$v=callbacks($key);echo read_one($v,$key),":",count($v);return 0;')
        cold = ['main', 'model', 'callbacks', 'consumer']
        rebuilt = 'callbacks'
        before, after = b'7:1', b'9:1'
    else:
        changed = app / 'labels.phs'
        (app / 'selector.phs').write_text(
            'function select_code(byte $n):string {return match($n){LIMIT=>"M",default=>"-"};}'
            'function route(byte $n):string {switch($n){case LIMIT:return "S";default:return "-";}}')
        (app / 'main.phs').write_text('echo select_code(255),route(7);return 0;')
        original, edited = 'const byte LIMIT=255;', 'const byte LIMIT=7;'
        cold = ['main', 'selector', 'labels']
        rebuilt = 'selector'
        before, after = b'M-', b'-S'
    (app / 'module.json').write_text(json.dumps(manifest))
    command = [sys.executable, compiler / 'tools/llvm/native_build.py', work / 'ir', work / 'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    def check(process, expected, *units):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result, result
        assert {Path(key).stem for key in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        run = subprocess.run([result['executable']], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run

    changed.write_text(original)
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(process, before, *cold)
            changed.write_text(edited)
            check(process, after, rebuilt)
            check(process, after)
        finally:
            process.stdin.close()
    assert process.returncode == 0
    changed.write_text(original)
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(process, before, rebuilt)
            check(process, before)
        finally:
            process.stdin.close()
    assert process.returncode == 0
