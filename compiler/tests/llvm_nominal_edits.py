"""A union/intersection signature edit rebuilds its caller; rejected membership edits preserve the binary."""
import json
import os
import re
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, worker = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'app'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    model = app / 'model.phs'
    declarations = ('interface Readable {public function read():int;}'
                    'class Base {public virtual function id():int {return 1;}}'
                    'class First extends Base implements Readable {public override function read():int {return 7;}}'
                    'class Second extends Base {}')
    model.write_text(declarations)
    api = app / 'api.phs'
    union = 'function assess(First|Second $v):int {return $v->id();}'
    intersection = 'function assess(Base&Readable $v):int {return $v->read();}'
    api.write_text(union)
    (app / 'main.phs').write_text('echo assess(new First());return 0;')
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

        return Path(result['executable'])

    def reject(process, exe, expected):
        before = exe.read_bytes()
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'statically satisfy' in result.get('error', ''), result
        assert exe.read_bytes() == before and subprocess.check_output(exe) == expected

    def remove_capability():
        model.write_text(declarations.replace(' implements Readable', '').replace('override function read', 'function read'))

    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(process, b'1', 'model', 'main', 'api')
            api.write_text(intersection)
            exe = check(process, b'7', 'api', 'main')
            if os.environ.get('SCPP_LLVM_BACKEND') == 'fresh':
                # assess() reads the live base slot and acquires a required interface on success.
                ir = '\n'.join(path.read_text() for path in (work / 'ir').glob('*.ll'))
                assert re.search(r'(call|invoke) void @fresh_record_select_interface\([^\n)]*, i64 1, i64 1\)', ir)
            remove_capability()
            reject(process, exe, b'7')
            model.write_text(declarations)
            check(process, b'7')
        finally:
            process.stdin.close()
    assert process.returncode == 0

    remove_capability()
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            reject(process, exe, b'7')
            model.write_text(declarations)
            check(process, b'7')
        finally:
            process.stdin.close()
    assert process.returncode == 0

    api.write_text(union)
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(process, b'1', 'api', 'main')
            check(process, b'1')
        finally:
            process.stdin.close()
    assert process.returncode == 0
