"""A file-stream provider edit preserves the opener, caller and prebuilt archives."""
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
    (app/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["io"]}}}')
    (app/'main.phs').write_text(
        '$s file_stream=open_log();$n int=write_log($s);rewind($s);$body string=fread($s,32);'
        'echo $n,$body;fclose($s);return 0;')
    (app/'open.phs').write_text('function open_log():file_stream{return fopen("sample","w+b");}')
    provider = app/'writer.phs'
    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', library, archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    archives = {p: Path(p).stat() for p in (library, archive)}

    def edit(rate):
        provider.write_text('function write_log(file_stream $s):int {return fwrite($s,"A\\0R'+str(rate)+'");}')

    def check(rate, *units):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result and {Path(k).stem for k in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        data = b'A\x00R' + str(rate).encode()
        assert subprocess.check_output(result['executable'], cwd=work) == str(len(data)).encode() + data
        assert (work/'sample').read_bytes() == data
        for path, before in archives.items():
            after = Path(path).stat()
            assert (after.st_ino, after.st_mtime_ns, after.st_size) == (before.st_ino, before.st_mtime_ns, before.st_size)

    for restarted in (False, True):
        rate = 19 if restarted else 5
        edit(rate)
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    check(rate, 'writer')
                else:
                    check(rate, 'main', 'writer', 'open')
                    rate = 11
                    edit(rate)
                    check(rate, 'writer')
                check(rate)
            finally:
                process.stdin.close()
        assert process.returncode == 0
