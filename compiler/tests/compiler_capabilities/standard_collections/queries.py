"""On-demand PHP query and hash join differential test. Use fields.py's SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/queries.py WORK [--sanitize]

Run with --reference-only to check production without installed SDKs.
The same Simple C++ clients run through both production emitters before
testing each combination of installed SDK and consumer backend.
Independent LLVM runs every typed query and join. The baseline SDK lacks
http_build_query(mixed) at arities 1 through 4 and parse_str(string, mixed_ref).
Use the explicit LLVM companion profile for the complete boxed comparison.
"""
import json
from pathlib import Path
import re
import sys
import tempfile

from fields import HASH_JOINS, clients, field_imports, observe
from run import FLAGS, ROOT, TARGETS, run


# Keep the admission set explicit. The SDK must neither drop an overload nor
# widen it to every collection whose elements happen to be Stringable.
QUERIES = {
    'table': ('mixed', '[7 => "a b", "label" => 17]', '7=a+b&label=17'),
    'numbers': ('vector<int>', '[17,-8]', '0=17&1=-8'),
    'flags': ('vector<bool>', '[true,false]', '0=1&1=0'),
    'floats': ('vector<float>', '[1.25,-0.5]', '0=1.25&1=-0.5'),
    'labels': ('vector<string>', r'["two words", "a+b~%", "", "é\0"]', '0=two+words&1=a%2Bb%7E%25&2=&3=%C3%A9%00'),
    'keys': ('hash<string,int>', r'[7 => "a b", 1 => "A\0B", -2 => ""]', '7=a+b&1=A%00B&-2='),
    'names': ('hash<string,string>', r'["01" => "", "k ~+" => "A B\0", "é" => "x"]', '01=&k+%7E%2B=A+B%00&%C3%A9=x'),
    'ints': ('hash<int,int>', '[5 => 31, 1 => -2]', '5=31&1=-2'),
    'codes': ('hash<int,string>', '["01" => 31, "two words" => -2]', '01=31&two+words=-2'),
    'bytes': ('hash<uint8,int>', '[5 => 255, 1 => 0]', '5=255&1=0'),
}
OPTIONS = ('', ',"n +"', ',"","!"', ',"n",null,PHP_QUERY_RFC3986',
           ',"p","",PHP_QUERY_RFC1738', r',"~",";\0;",99')
INVALID = [
    ('function g():result<vector<string>> { $v vector<string>=["a"]; return $v; } echo http_build_query(g());',
     r'http_build_query requires vector<string>, received result<vector<string>>'),
    ('echo http_build_query(7);', 'Unsupported first argument type for http_build_query'),
    ('$bad hash<bool,string> = []; echo http_build_query($bad);', 'Unsupported first argument type for http_build_query'),
    ('$v vector<int> = []; echo http_build_query($v,42);', 'http_build_query requires string'),
    ('$v vector<int> = []; echo http_build_query($v,"",42);', 'http_build_query requires nullable<string>'),
    ('$v vector<int> = []; echo http_build_query($v,"",null,"2");', 'http_build_query requires int64'),
    ('echo http_build_query();', 'Argument count mismatch'),
    ('$bad hash<int,string> = []; echo implode(",", $bad);', 'Unsupported argument type for implode'),
    ('$bad vector<int> = []; echo implode(",", $bad);', 'Unsupported argument type for implode'),
    ('$v hash<string,int> = []; echo implode(42, $v);', 'implode requires string'),
]
HELPERS = r'''
function tag(string $marker, string $value):string { echo $marker; return $value; }
function fail_text():string { echo "X"; throw new Exception("stop arguments"); }
function mode():int { echo "D"; return 2; }
function numbers():vector<int> { echo "A"; $v vector<int> = [2,3]; return $v; }
function words():hash<string,int> { echo "F"; $v hash<string,int> = [7=>"a",2=>"b"]; return $v; }
function format_labels(vector<string> $v):string { return http_build_query($v); }
'''
EXTRA = r'''
echo http_build_query(numbers(),tag("B","n"),tag("C",";"),mode()), "\n";
echo implode(tag("E","|"),words()), "\n";
try { echo http_build_query(numbers(),fail_text(),tag("late",";"),mode()); }
catch (Exception $failure) { echo "caught\n"; }
try { echo implode(fail_text(),words()); }
catch (Exception $failure) { echo "caught\n"; }
echo format_labels(explode(",", "a,b c,")), "\n";
echo implode(http_build_query($flags), $keys), "\n";
echo http_build_query($labels,implode(",", $names)), "\n";
$names["01"]="first";
$names->remove("k ~+");
$names["k ~+"]="last";
echo implode("|",$names), "\n";
echo http_build_query($names), "\n";
$more vector<float> = [1.234567890123456, -0.0, 0.0000000123456789, 12345678912345678.0];
$raw hash<string,string> = [];
$raw["ÿ ~\0"] = "ë/?&=\0" . "this value requires allocated string storage";
echo http_build_query($raw,"",null,PHP_QUERY_RFC3986), "\n";
echo implode("!", $raw), "\n";
echo http_build_query($more), "\n";
$optional ?vector<string> = ["two words", "a"];
$numbers_optional ?vector<int> = [2,3];
$map_optional ?hash<string,string> = ["k"=>"item"];
echo implode(",", $optional), ":", http_build_query($optional), ":", http_build_query($numbers_optional), "\n";
echo implode(",", $map_optional), ":", http_build_query($map_optional), "\n";
echo is_array($labels),is_array($names),is_string($ints),is_array(explode(",", "a,b")), "\n";
'''
# Isolate NaN so other cases must still have empty stderr.
FLOAT_QUERY = r'''
$huge = 1.0e308;
$inf = $huge * $huge;
$numbers vector<float> = [$inf,-$inf,$inf-$inf,-0.0,1.0e20,1.0e-8,1.234567890123456];
echo http_build_query($numbers,"n",";",PHP_QUERY_RFC3986);
'''
FLOAT_OUTPUT = (0, b'n0=INF;n1=-INF;n2=NAN;n3=-0;n4=1.0E%2B20;n5=1.0E-8;n6=1.2345678901235',
                b'Warning: unexpected NAN value was coerced to string\n')

BOXED = r'''
$table["tags"]=(mixed)$labels;
$table["present"]=true;
$table["empty"]=null;
echo http_build_query($table, "q", ";", PHP_QUERY_RFC3986), "\n";
parse_str("x%5B%5D=a+b&x%5B%5D=A%00B&1=one&v=old&v=new", $table);
echo http_build_query($table), "\n";
try {
    parse_str("ok=new&a[-1]=x", $table);
    return 32;
} catch (Exception $failure) { echo http_build_query($table,"n"), "\n"; }
parse_str("", $table);
if (count($table) !== 0) { return 33; }
'''
EDIT = r'''
$edit vector<int> = [17,-8];
echo http_build_query($edit), "\n";
'''


# A later argument may mutate an earlier readonly collection or separator.
# Check the selected values independently of the native-reference implementation.
SNAPSHOTS = r'''
function change_list(vector<string> &$values):string {
    echo "V";
    $values[0] = "changed";
    return "p ";
}
function change_map(hash<string,string> &$values):string {
    echo "M";
    $values->remove("a");
    $values["a"] = "new";
    return ";";
}
function change_separator(string &$separator):hash<string,int> {
    echo "S";
    $separator = "!";
    $values hash<string,int> = [4=>"left",1=>"right"];
    return $values;
}
$list vector<string> = ["original + value held on the heap",""];
$map hash<string,string> = ["a"=>"first","b"=>"second"];
$sep = ":";
echo http_build_query($list,change_list($list)), "|", $list[0], "\n";
echo http_build_query($map,"",change_map($map)), "|", implode(",", $map), "\n";
echo implode($sep,change_separator($sep)), "|", $sep, "\n";
'''
SNAPSHOT_OUTPUT = (b'Vp 0=original+%2B+value+held+on+the+heap&p 1=|changed\n'
                   b'Ma=first;b=second|second,new\nSleft:right|!\n')


def check_query_imports(package, out):
    profile = json.loads((package/'interface.json').read_text())['collections']
    if 'fields' not in profile:
        return
    if profile['native'].get('php:func:http_build_query') == 'scpp_query':
        # The previous provider projects the entire overload group to a single native call.
        imports, _, _ = field_imports(package, profile, out, ())
        assert 'scpp_query' in imports, out
        return
    selectors = ('vector<int64>', 'vector<bool_t>', 'vector<string>', 'hash<string,int64>',
                 'hash<string,string>', 'hash<int64,int64>', 'hash<int64,string>', 'hash<uint8,int64>')
    numeric = profile.get('role_profile') == 'builders-v5'
    if numeric:
        selectors += ('vector<float64>',)
    roles = [f'overload:{arity}:{selector}:php:func:http_build_query'
             for selector in selectors for arity in range(1, 5)]
    imports, _, expected = field_imports(package, profile, out, [*roles, *HASH_JOINS])
    assert len(expected) == len(roles) + len(HASH_JOINS), expected
    assert ('scpp_query' in imports) == (not numeric), out
    assert 'scpp_join_hash' not in imports, out


def source(boxed=True):
    lines = [HELPERS]
    for name, (kind, values, _) in QUERIES.items():
        if not boxed and kind == 'mixed':
            continue
        lines.append(f'${name} {kind} = {values};')
        for options in OPTIONS:
            lines.append(f'echo http_build_query(${name}{options}), "\\n";')
        lines.append(f'$empty_{name} {kind} = [];')
        lines.append(f'echo http_build_query($empty_{name}), "\\n";')
        if kind.startswith('hash<string,'):
            for sep in ('""', r'"|\0|"', '"a long delimiter that needs heap storage"'):
                lines.append(f'echo implode({sep}, ${name}), "\\n";')
            lines.append(f'echo implode(",", $empty_{name}), "\\n";')
    return '\n'.join([*lines, EXTRA, BOXED if boxed else '', EDIT])


def production(trial, target, original, changed, typed, typed_edit):
    base = trial / ('production-' + target)
    app = base / 'app'
    app.mkdir(parents=True)
    (app / 'module.json').write_text(json.dumps(dict(name='app', general_api=True, sources=['main.phs'])))
    config = base / 'toolchain.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference', flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')],
                                      cache=str(base / 'cache'))))

    def build(body, error=None, warning=False):
        (app / 'main.phs').write_text(body)
        result = run('php', 'compiler/main.php', 'build', app, ROOT/'build/clang/native-layout/facts.json',
                     base/'gen', base/'bin', config, '--ir-' + target, status=1 if error else 0)
        if error:
            assert re.search(error, result.stderr, re.I) and 'Fatal error' not in result.stderr, (body, result.stderr)
            return
        actual = observe(base/'bin/program')
        assert actual[0] == 0 and (warning or not actual[2]), actual
        return actual

    floats = build(FLOAT_QUERY, warning=True)
    assert floats == FLOAT_OUTPUT, floats
    expected = build(original)
    edited = build(changed)
    typed_output = build(typed), build(typed_edit)
    for body, error in INVALID:
        build(body, error)
    print(target, 'production reference passed', flush=True)
    return expected, edited, typed_output


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='queries-', dir=work))
    print('Query trial', trial, flush=True)
    original = source()
    typed = source(boxed=False)

    def edit(body):
        return body.replace('$edit vector<int> = [17,-8];', '$edit hash<int,string> = ["name"=>3];')

    changed, typed_edit = edit(original), edit(typed)
    references = [production(trial, target, original, changed, typed, typed_edit) for target in TARGETS]
    assert references[0] == references[1], references
    expected, edited, (typed_expected, typed_edited) = references[0]
    for _, _, anchor in QUERIES.values():
        assert anchor.encode() in expected[1].splitlines(), anchor
    assert b'q7=a%20b;label=17;tags%5B0%5D=two%20words;tags%5B1%5D=a%2Bb~%25;tags%5B2%5D=;tags%5B3%5D=%C3%A9%00;present=1\n' in expected[1]
    assert b'x%5B0%5D=a+b&x%5B1%5D=A%00B&1=one&v=new\nx%5B0%5D=a+b&x%5B1%5D=A%00B&n1=one&v=new\n' in expected[1]
    assert b'ABCDn0=2;n1=3\nEFa|b\n' in expected[1], expected
    assert b'AXcaught\nXcaught\n' in expected[1], expected
    assert b'%C3%BF%20~%00=%C3%AB%2F%3F%26%3D%00' in expected[1], expected
    assert b'two words,a:0=two+words&1=a:0=2&1=3\nitem:k=item\ntruetruefalsetrue\n' in expected[1]
    assert b'first|x|last\n' in expected[1] and b'A\0B' in expected[1], expected
    assert edited[1] == expected[1].removesuffix(b'0=17&1=-8\n') + b'name=3\n'
    if '--reference-only' in sys.argv:
        return
    for client, sanitized in clients(work, trial):
        def verify(label, body, wanted):
            out, report, paths = client.build(label, body)
            actual = observe(out/'bin/program')
            assert actual == wanted, (client.name, label, actual, wanted)
            return out, report, paths

        # No client-side reserve/append call can pull the collection methods into the link.
        verify('nested', 'echo implode("|",explode(",","a,b,c")),implode("|",str_getcsv("d,e,f"));',
               (0, b'a|b|cd|e|f', b''))

        floats, _, float_paths = verify('float-query', FLOAT_QUERY, FLOAT_OUTPUT)
        if sanitized:
            checked = observe(client.instrument(floats, float_paths, sanitized))
            assert checked == FLOAT_OUTPUT, (client.name, checked)
        snapshot, _, snapshot_paths = verify('snapshots', SNAPSHOTS, (0, SNAPSHOT_OUTPUT, b''))
        if sanitized:
            checked = observe(client.instrument(snapshot, snapshot_paths, sanitized))
            assert checked == (0, SNAPSHOT_OUTPUT, b''), (client.name, checked)
        profile = json.loads((client.pkg/'interface.json').read_text())['collections']
        if 'overload:2:vector<string>:php:func:http_build_query' in profile.get('aliases', {}):
            roles = [*HASH_JOINS, 'overload:2:vector<string>:php:func:http_build_query',
                     'overload:3:hash<string,string>:php:func:http_build_query']
            imports, _, _ = field_imports(client.pkg, profile, snapshot, roles)
            assert not imports & {'scpp_query', 'scpp_join_hash'}, imports

        def exercise(label, body, result, change, changed_result):
            out, _, paths = verify(label, body, result)
            check_query_imports(client.pkg, out)
            if sanitized:
                actual = observe(client.instrument(out, paths, sanitized))
                assert actual == result, (client.name, actual, result)
            _, report, _ = verify(label, body, result)
            assert not report['rebuilt'] and not report['native'].get('linked'), report
            verify(label, change, changed_result)
            verify(label + '-fresh', change, changed_result)
            for invalid, error in INVALID:
                client.build(label, invalid, error=error)
            verify(label, body, result)

        if client.target == 'llvm':
            exercise('typed', typed, typed_expected, typed_edit, typed_edited)
            # The schema 2 baseline also lacks boxed query and parse_str services in independent LLVM.
            # Keep those comparisons in the explicit companion profile.
            options = json.loads(client.config.read_text())
            client.config.write_text(json.dumps(dict(options, llvm_independent=False)))
            print(client.name, 'independent typed queries and joins passed', flush=True)
        exercise('queries', original, expected, changed, edited)
        print(client.name, '10 queries, 2 joins, effects, edits and', len(INVALID), 'rejections passed', flush=True)


if __name__ == '__main__':
    main()
