"""A field default is embedded by its decoder; the ordinary reader caller can retain its object."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, library, archive, worker = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["json"]}}}')
    (app/'main.phs').write_text('echo quote("{}");return 0;')
    (app/'reader.phs').write_text('function quote(string $text):int {$p Quote=json_decode_as($text,Quote::class);return $p->rate;}')
    model = app/'model.phs'
    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', library, archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    def edit(rate):
        model.write_text('data struct Quote {public int $rate='+str(rate)+';}')

    def check(rate, *units):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result and {Path(k).stem for k in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        assert subprocess.check_output(result['executable']) == str(rate).encode()

    for restarted in (False, True):
        rate = 19 if restarted else 5
        edit(rate)
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    check(rate, 'model', 'reader')
                else:
                    check(rate, 'main', 'model', 'reader')
                    rate = 11
                    edit(rate)
                    check(rate, 'model', 'reader')
                check(rate)
            finally:
                process.stdin.close()
        assert process.returncode == 0
