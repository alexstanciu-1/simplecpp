"""Revalidate a transitive worker body on edits, including after checkpoint recovery."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

php, clang, facts, archive, worker = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'desk'
    app.mkdir()
    (app/'module.json').write_text('{}')
    main = app/'main.phs'
    main.write_text('$v vector<int>=[2];$r=mt_join(price(segment($v,0,1)));echo $r[0];return 0;')
    provider = app/'price.phs'
    provider.write_text('function price(segment<int> $s):int{return rate()+$s[0];}')
    helper = app/'rate.phs'

    def rate(value):
        helper.write_text('function rate():int {'+value+'}')

    def build():
        process.stdin.write('build\n')
        process.stdin.flush()
        return json.loads(process.stdout.readline())

    def check(output, *units):
        result = build()
        assert 'error' not in result and result['resident_llvm'], result
        assert {Path(key).stem for key in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        exe = Path(result['executable'])
        assert subprocess.check_output(exe, timeout=5) == output
        return exe

    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']
    rate('return 5;')
    for restarted in (False, True):
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    rate('return 20;')
                    exe = check(b'22', 'rate')
                else:
                    check(b'7', 'main', 'price', 'rate')
                    rate('return 9;')
                    exe = check(b'11', 'rate')
                expected = exe.read_bytes()
                rate('echo "unsafe";return 9;')
                rejected = build()
                assert 'MT safety' in rejected.get('error', ''), rejected
                assert exe.read_bytes() == expected
                assert subprocess.check_output(exe, timeout=5) == (b'22' if restarted else b'11')
                rate('return 17;')
                check(b'19', 'rate')
                if restarted:
                    provider.write_text('function price(read_segment<int> $s):int{return rate()+$s[0];}')
                    check(b'19', 'price', 'main')
                check(b'19')
            finally:
                process.stdin.close()
        assert process.returncode == 0
