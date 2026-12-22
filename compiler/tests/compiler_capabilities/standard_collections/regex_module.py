"""Scalar regex provider checks for modules.py with -DSCPP_ENABLE_REGEX=ON."""
from hashlib import sha256
import json
from pathlib import Path
import shutil
import tempfile

from run import Client, execute

REGEX = ('regex',)
PCRE = 'regex-deps/libpcre2-8.so'
PROGRAM = r'''
if (string_grapheme_count("A🇷🇴B") !== 3 || string_grapheme_slice("A🇷🇴B", 1, 1) !== "🇷🇴") { return 1; }
$matched bool = true;
take($matched, $error, $ok) = regex_test("/z/", "a");
if (!$ok || $matched) { return 2; }
take($matched, $error, $ok) = regex_test("/B$/", "A\0B");
if (!$ok || !$matched) { return 3; }
take($matched, $error, $ok) = regex_test("/[/", "a");
if ($ok || !$matched || $error->get_message() !== "regex_test: invalid pattern") { return 4; }
$start int = -1;
$end int = -1;
take($start, $error, $ok) = regex_find_span("/B/", "A\0B", 0, $end);
if (!$ok || $start !== 2 || $end !== 3) { return 5; }
take($start, $error, $ok) = regex_find_span("/B/", "ABC", 2, $end);
if (!$ok || $start !== -1 || $end !== 3) { return 6; }
take($start, $error, $ok) = regex_find_span("/B/", "ABC", -1, $end);
if ($ok || $start !== -1 || $end !== 3) { return 7; }
if (preg_jit_available() !== regex_jit_available()) { return 8; }
if (preg_quote("a.b/", "/") !== regex_quote("a.b/", "/")) { return 9; }
echo regex_quote("a.b/"), "|", preg_quote("a.b/", "/");
'''


def exercise_regex(client, sanitized, generated):
    dep = client.pkg / PCRE
    archive = client.pkg / 'modules/regex/provider.a'
    manifest = json.loads((client.pkg / 'regex.module.json').read_text())
    assert manifest['artifacts'] == ['modules/regex/provider.a', PCRE] and not dep.is_symlink()
    _, _, links = client.check('regex', 'echo 1;', '1')
    assert archive not in links and dep not in links
    client.build('regex', PROGRAM, error='requires module runtime-regex')

    def check(label, src, expected):
        out, report, paths = client.build(label, src, modules=REGEX)
        assert paths.count(dep) == paths.count(archive) == 1, paths
        execute(out / 'bin/program', expected)
        return out, report, paths

    client.build('regex', 'regex_match_named("/x/", "x");', modules=REGEX,
                 error='not published by installed module runtime-regex')
    cells = Path(__file__).with_name('regex_cells.phs').read_text()
    client.build('regex-cells', cells, error='requires module runtime-regex')
    result, _, cell_links = check('regex-cells', cells, 'cells')
    if sanitized:
        client.sanitize(result, cell_links, sanitized, 'cells')
    rows, _, row_links = check('regex-rows', Path(__file__).with_name('regex_rows.phs').read_text(), 'ok')
    if sanitized:
        client.sanitize(rows, row_links, sanitized, 'ok')
    rendered, _, links = check('overloads', Path(__file__).with_name('regex_overloads.phs').read_text(), 'ok')
    if sanitized:
        client.sanitize(rendered, links, sanitized, 'ok')
    captures, _, links = check('outputs', Path(__file__).with_name('regex_outputs.phs').read_text(), 'ok')
    if sanitized:
        client.sanitize(captures, links, sanitized, 'ok')
    nested, _, links = check('nested', Path(__file__).with_name('regex_nested.phs').read_text(), 'ok')
    if sanitized:
        client.sanitize(nested, links, sanitized, 'ok')
    for omitted in [
        '$row hash<string,string>=[];preg_match("/a/","a",$row);',
        '$rows vector<hash<string,string>>=[];preg_match_all("/a/","a",$rows);',
        '$words vector<string>=["a"];preg_replace("/a/","x",$words);',
    ]:
        client.build('overloads', omitted, modules=REGEX, error='not published by installed module runtime-regex|Unsupported argument type')
    expected = r'a\.b/|a\.b\/'
    check('regex', PROGRAM, expected)
    _, report, _ = check('regex', PROGRAM, expected)
    assert not report['rebuilt'] and not report['native'].get('linked'), report
    changed = PROGRAM.replace('a.b/', 'c.d/')
    edited = r'c\.d/|c\.d\/'
    check('regex', changed, edited)
    client.build('regex', changed, error='requires module runtime-regex')
    recovered, _, paths = check('regex', changed, edited)
    fresh, _, _ = check('regex-clean', changed, edited)
    assert generated(fresh) and generated(fresh) == generated(recovered)
    if sanitized:
        client.sanitize(recovered, paths, sanitized, edited)

    # Check that a new pin cannot expand the native link plan.
    with tempfile.TemporaryDirectory(dir=client.base) as tmp:
        base = Path(tmp)
        api = json.loads((client.pkg / 'interface.json').read_text())
        manifest['artifacts'].append('provider.a')
        data = json.dumps(manifest, separators=(',', ':')).encode()
        api['files']['regex.module.json'] = sha256(data).hexdigest()
        interface = json.dumps(api, separators=(',', ':')).encode()
        pkg = base / sha256(interface).hexdigest()
        shutil.copytree(client.pkg, pkg)
        (pkg / 'regex.module.json').write_bytes(data)
        (pkg / 'interface.json').write_bytes(interface)
        Client(base, client.consumer, pkg, client.target).build('tampered', PROGRAM, modules=REGEX,
                                                               error='SDK dependency conflict for regex')
    original = dep.read_bytes()
    try:
        dep.unlink()
        client.build('regex', PROGRAM, modules=REGEX, error='Incompatible string SDK artifact')
        dep.write_bytes(original + b' ')
        client.build('regex', PROGRAM, modules=REGEX, error='Incompatible string SDK artifact')
    finally:
        dep.write_bytes(original)
    check('regex', PROGRAM, expected)
    print(client.name, 'regex scalar SDK and private PCRE2 dependency passed', flush=True)
