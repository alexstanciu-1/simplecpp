"""Changing a named replacement callback preserves the caller object across resident and restarted builds."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile

from extends_native import source_edit

php, clang, facts, library, pcre, archive, worker = sys.argv[1:]
compiler = Path(__file__).resolve().parents[1]
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    app = work/'app'
    app.mkdir()
    (app/'module.json').write_text('{"general_api":true,"dependencies":{"runtime":{"modules":["regex"]}}}')
    (app/'main.phs').write_text(
        '$out string=preg_replace_callback("/./",format_row(...),"AB");echo $out;'
        '$rules=rules();$out=preg_replace_callback_array($rules,"B");echo $out;return 0;')
    rules = (
        'function rules():hash<function<string(mixed)>,string> {'
        '$table hash<function<string(mixed)>,string>=["/B/"=>format_row(...)];return $table;}')
    rule_file = app/'rules.phs'
    source_edit(rule_file, rules)
    provider = app/'provider.phs'
    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', library, pcre, archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    def edit(rate):
        provider.write_text('function format_row(mixed $row):string {return (string)$row[0]."'+str(rate)+'";}')

    def check(rate, *units, matches=True):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result and {Path(k).stem for k in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        suffix = f'B{rate}' if matches else 'B'
        assert subprocess.check_output(result['executable']) == f'A{rate}B{rate}{suffix}'.encode()

    for restarted in (False, True):
        rate = 19 if restarted else 5
        edit(rate)
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    check(rate, 'provider')
                else:
                    check(rate, 'main', 'provider', 'rules')
                    rate = 11
                    edit(rate)
                    check(rate, 'provider')
                source_edit(rule_file, rules.replace('"/B/"', '"/A/"'))
                check(rate, 'rules', matches=False)
                check(rate, matches=False)
                if not restarted:
                    source_edit(rule_file, rules)
                    check(rate, 'rules')
            finally:
                process.stdin.close()
        assert process.returncode == 0

    source_edit(rule_file, rules)
    with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
        try:
            check(rate, 'rules')
            check(rate)
        finally:
            process.stdin.close()
    assert process.returncode == 0
