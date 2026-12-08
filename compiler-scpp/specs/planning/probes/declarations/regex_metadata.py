"""Compare regex-enabled publications: python3 regex_metadata.py BASE CANDIDATE."""
import json
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

rewrites = r'''
function numbered(vector<string> $row):string {return $row[0];}
function namedRow(hash<string,string> $row):string {return $row["tag"];}
$s string = preg_replace("/a/", "!", "a");
$v vector<string> = ["a"];
$byID hash<string,int> = [2 => "a"];
$byName hash<string,string> = ["x" => "a"];
preg_replace(["/a/"], ["!"], $v);
preg_filter([5 => "/a/"], [1 => "!"], $byID);
preg_replace(["key" => "/a/"], ["value" => "!"], $byName);
preg_replace_callback("/a/", numbered(...), "a");
preg_replace_callback(["/a/"], namedRow(...), $v);
preg_replace_callback([5 => "/a/"], numbered(...), $byID);
preg_replace_callback(["x" => "/a/"], namedRow(...), $byName);
preg_replace_callback_array(["/a/" => namedRow(...)], $v);

'''

def callback_matrix():
    rows = [('mixed', 'mixed', 0)]
    for cell, suffix, flags in [('string', 'string', 0), ('?string', 'nullable_string', 512),
                                ('regex_offset_capture', 'regex_offset_capture', 256),
                                ('regex_nullable_offset_capture', 'regex_nullable_offset_capture', 768)]:
        rows.extend([(f'vector<{cell}>', f'vector_{suffix}', flags),
                     (f'hash<{cell},string>', f'hash_{suffix}_string', flags)])
    subjects = [('string', '', '"a"'), ('vector<string>', '_vector_string', '$v'),
                ('hash<string,int>', '_hash_string_int64', '$byID'),
                ('hash<string,string>', '_hash_string_string', '$byName')]
    statements = ['$count int = 0;']
    headers = set()
    for row, name, flags in rows:
        statements.append(f'function replace_{name}({row} $r):string {{ return "!"; }}')
        for result, suffix, subject in subjects:
            slot = f'$result_{name}{suffix} result_or_false<{result}>'
            statements.append(f'{slot} = preg_replace_callback("/a/", replace_{name}(...), {subject}, -1, $count, {flags});')
            headers.add(f'#include <scpp/regex/callback_row_{name}{suffix}.hpp>')
    return '\n'.join(statements), headers


def check(root, app, out):
    main = app / 'main.phs'
    matrix, headers = callback_matrix()
    main.write_text(rewrites + matrix + '\nreturn 0;')
    cmd = ['php', root / 'compiler/main.php', 'project', app, root / 'build/clang/native-layout/facts.json',
           out, '--force', '--diagnostics=json']
    subprocess.run(cmd, check=True, stdout=subprocess.DEVNULL)
    files = {p.relative_to(out): p.read_bytes() for p in out.rglob('*') if p.suffix in ('.hpp', '.cpp')}
    code = files[Path('units/app/main.cpp')].decode()
    assert {line for line in code.splitlines() if line.startswith('#include <scpp/regex/callback_row_')} == headers
    for target in ('replace', 'preg_replace_vector', 'preg_filter_int_keys', 'preg_replace_string_keys'):
        assert f'::scpp::regex::{target}(' in code, target
    negatives = [
        ('preg_replace([false => "/a/"], "!", "a");', 'Rewrite rule keys must be int or string'),
        ('preg_filter("/a/", ["!"], "a");', 'A replacement collection requires a pattern collection'),
        ('preg_replace_callback("/a/", fn(int $row) => "!", "a");', 'Unsupported callback row for preg_replace_callback'),
        ('preg_replace_callback("/a/", fn($row) => "!", 5);', 'Unsupported subject type for preg_replace_callback'),
    ]
    diagnostics = []
    for statement, expected in negatives:
        main.write_text(statement + '\nreturn 0;')
        failed = subprocess.run(cmd, capture_output=True)
        assert failed.returncode != 0, statement
        items = json.loads(failed.stderr)['diagnostics']
        assert [d['message'] for d in items] == [expected], items
        diagnostics.extend(items)
    return files, diagnostics


if __name__ == '__main__':
    base, candidate = [Path(arg).resolve() for arg in sys.argv[1:]]
    with TemporaryDirectory() as temp:
        work = Path(temp)
        app = work / 'app'
        app.mkdir()
        (app / 'module.json').write_text(json.dumps({'entry': 'main.phs', 'dependencies': {'runtime': {'modules': ['regex']}}}))
        before = check(base, app, work / 'before')
        after = check(candidate, app, work / 'after')
        assert before == after
        print(f'{len(after[0])} identical C++ files, 36 callback row/subject selections, {len(after[1])} identical diagnostics')
