"""Rebuild a coroutine provider, then edit its yielded type across a compiler restart."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, worker = sys.argv[1:6]
async_call = sys.argv[6:] == ['async']
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work / 'desk'
    app.mkdir()
    (app / 'module.json').write_text('{}')
    (app / 'main.phs').write_text('echo await numbers();return 0;' if async_call else 'foreach (numbers() as $n){echo $n;}return 0;')
    provider = app / 'numbers.phs'

    def write(output_type, value):
        if async_call:
            provider.write_text(f'async function numbers():{output_type} {{await async_sleep_ms(1);return {value};}}')
        else:
            provider.write_text(f'function numbers():Iterator<{output_type}> {{yield {value};}}')

    def check(process, changed, expected):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result, result
        assert result['resident_llvm'], result
        assert {Path(source).stem for source in result['objects']} == set(changed), result
        assert (result['compiled_objects'], result['linked']) == (len(changed), bool(changed)), result
        run = subprocess.run([result['executable']], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected, b''), run

    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']
    write('int', '7')
    for restarted in (False, True):
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    write('int', '111')
                    check(process, ['numbers'], b'111')
                    write('string', '"changed"')
                    check(process, ['main', 'numbers'], b'changed')
                    check(process, [], b'changed')
                else:
                    check(process, ['main', 'numbers'], b'7')
                    write('int', '19')
                    check(process, ['numbers'], b'19')
                    check(process, [], b'19')
            finally:
                process.stdin.close()
        assert process.returncode == 0
