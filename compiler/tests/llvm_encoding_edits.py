"""A nested schema edit reaches the walking unit. Unrelated callers retain their objects."""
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
    (app/'main.phs').write_text('show();return 0;')
    (app/'show.phs').write_text('function show():void {$box Box;var_dump($box);}')
    (app/'box.phs').write_text('data struct Box {public Item $item;}')
    item = app/'item.phs'
    command = [sys.executable, compiler/'tools/llvm/native_build.py', work/'ir', work/'native', archive,
               '--project', app, '--facts', facts, '--php', php, '--clang', clang, '--resident',
               '--worker', worker, '--compile-flag=-O2', '--jobs', '2']

    def edit(field):
        item.write_text('data struct Item {public int $' + field + '=7;}')

    def check(field, *units):
        process.stdin.write('build\n')
        process.stdin.flush()
        result = json.loads(process.stdout.readline())
        assert 'error' not in result and {Path(k).stem for k in result['objects']} == set(units), result
        assert (result['compiled_objects'], result['linked']) == (len(units), bool(units)), result
        assert subprocess.check_output(result['executable']) == (
            'object(Box)(1) {\n  ["item"]=>\n  object(Item)(1) {\n    ["' + field + '"]=>\n    int(7)\n  }\n}\n'
        ).encode()

    for restarted in (False, True):
        field = 'quantity' if restarted else 'amount'
        edit(field)
        with subprocess.Popen(command, stdin=subprocess.PIPE, stdout=subprocess.PIPE, text=True) as process:
            try:
                if restarted:
                    check(field, 'item', 'show')
                else:
                    check(field, 'main', 'show', 'item', 'box')
                    field = 'price'
                    edit(field)
                    check(field, 'item', 'show')
                check(field)
            finally:
                process.stdin.close()
        assert process.returncode == 0
