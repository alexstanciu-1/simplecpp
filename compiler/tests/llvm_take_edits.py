"""A provider's alternate state is private; changing its result family rechecks take's outputs."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, worker = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{}')
    main = app/'main.phs'
    main.write_text('$n int=17;$ok bool=false;take($n,$ok)=price();echo $n,$ok?"T":"F";return 0;')
    provider = app/'price.phs'
    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    def edit(family, body):
        provider.write_text('function price():'+family+'<int>{return '+body+';}')

    def build():
        process.stdin.write('build\n')
        process.stdin.flush()
        return json.loads(process.stdout.readline())

    def check(output, *units):
        result = build()
        assert 'error' not in result and {Path(k).stem for k in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        exe = Path(result['executable'])
        assert subprocess.check_output(exe) == output
        return exe

    edit('result_or_bool', '0')
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(b'0T', 'main', 'price')
            edit('result_or_bool', 'true_sentinel')
            exe = check(b'17F', 'price')
            previous = exe.read_bytes()
            check(b'17F')
        finally:
            process.stdin.close()
    assert process.returncode == 0
    edit('result', '9')
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            report = build()
            assert 'take output requires exact' in report.get('error', ''), report
            assert exe.read_bytes() == previous and subprocess.check_output(exe) == b'17F'
            main.write_text(main.read_text().replace('take($n,$ok)', 'take($n,$error,$ok)'))
            check(b'9T', 'main', 'price')
            check(b'9T')
        finally:
            process.stdin.close()
    assert process.returncode == 0
