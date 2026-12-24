"""On demand from the checkout root after building scpp_runtime.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/fields.py WORK [--sanitize]

For --sanitize, first publish matching sanitized SDKs in WORK/san.
Use --libcxxabi-workaround on dev002 for expected ValueError processes only.
WORK/sdk-{cpp,llvm}/current must pin published collections SDKs. Compile one
production oracle, then group all inputs into one consumer per flavor and pair.
"""
import json
from pathlib import Path
import shutil
import subprocess
import sys
import tempfile

from run import Client, ENV, FLAGS, ROOT, TARGETS, run


# No input contains '|'. A terminator after every field distinguishes no fields
# from one empty field and makes embedded CR, LF and NUL observable unchanged.
HIGH = b'\xff'
SPLITS = [
    ('', ','), ('a', ','), (',,a,,', ','), ('ababa', 'aba'), ('aaaaa', 'aa'),
    ('::a::::b::', '::'), ('a::b:', '::'), ('a\0b\0', '\0'),
    ('a\0:b\0:', '\0:'), ('éαé', 'é'), (HIGH, HIGH), (HIGH, ','),
    ('a' * 22 + ',' + 'b' * 23 + ',' + 'z' * 100, ','), (',' * 64, ','),
]
CSV = [
    ('',), ('\r\n',), ('a\n\n',), ('a\r\n,b\r,c\n,',), ('"",,a,,',),
    ('  "quoted" tail, plain  ,a"b',), ('\t"a""b", "c\r\nd"',),
    ('"a\\"b",x',), ('"a\\"b",x', ',', '"', ''), ('"unfinished\r\n',),
    ('"end\\\n',), ('a\0b,"c\0d",',), ('a\0"b\0c"', '\0'),
    ('\0a,b\0,c', ',', '\0'), ('"a\0"b",c', ',', '"', '\0'),
    ('A;"B;B"', ';'), ("a;'b''c'", ';', "'"), ("a;'b!'c'", ';', "'", '!'),
    ('"a""b",c', ',', '"', '"'), ('  "x y" z', ' '), (HIGH, HIGH), (HIGH, ','),
    ('"' + 'a""' * 40 + '",tail',), ('x,' * 64,),
]
MINIMUM = -(1 << 63)


def cases(flavor):
    for subject, separator in SPLITS:
        yield 'split', (subject, separator), False
    for limit in [0, 1, 2, 4, -1, -2, -4, MINIMUM, (1 << 63) - 1, 1 << 32, (1 << 32) + 2, 2 - (1 << 32)]:
        yield 'split', (',a,b,', ',', limit), flavor == 'cpp' and limit < 0
    for limit in [0, -1]:
        yield 'split', ('a,b', '', limit), True
    if flavor == 'php':
        for args in CSV:
            yield 'str_getcsv', args, False
        for controls in [('', '', 'xx'), ('é',), (',', '', 'xx'), (',', 'xx'), (',', '"', 'xx')]:
            yield 'str_getcsv', ('', *controls), True


def native_arg(value):
    if isinstance(value, int):
        return 'INT64_MIN' if value == MINIMUM else str(value) + 'LL'
    data = value if isinstance(value, bytes) else value.encode()
    literal = ''.join(f'\\{byte:03o}' for byte in data)
    return f'scpp::string{{"{literal}", {len(data)}}}'


def oracle(work, groups):
    # Call the generated production adapters, including their real default
    # arguments and limit conversions. No SDK headers or archives enter this build.
    calls = []
    for flavor, rows in groups.items():
        for index, (operation, args, _) in enumerate(rows):
            if flavor == 'php' and operation == 'split':
                operation = 'explode'
                args = (args[1], args[0], *args[2:])
            operands = ', '.join(map(native_arg, args))
            calls.append(f'    if (key == "{flavor}{index}") return scpp::{flavor}::{operation}({operands});')
    source = work / 'production.cpp'
    source.write_text(r'''
#include <scpp/cpp/string_vectors.hpp>
#include <scpp/js/string_vectors.hpp>
#include <scpp/php/string_vectors.hpp>
#include <scpp/entry.hpp>
#include <cstdint>
#include <cstdio>
#include <stdexcept>
#include <string_view>

static scpp::vector_string fields(std::string_view key) {
''' + '\n'.join(calls) + r'''
    throw std::logic_error("unknown case");
}

static std::string_view selected;

static int report() {
    const auto result = fields(selected);
    for (scpp::int64 i = 0; i < result.size(); ++i) {
        const auto field = result.at(i);
        std::fwrite(field.data(), 1, field.size(), stdout);
        std::putchar('|');
    }
    return 0;
}

int main(int argc, char **argv) {
    if (argc != 2) return 2;
    selected = argv[1];
    return scpp::run_entry_with_exceptions(report);
}
''')
    program = work / 'production'
    run('clang++', *FLAGS, '-I', ROOT / 'runtime/generated/public', source,
        ROOT / 'build/clang/libscpp_runtime.a', '-o', program)
    expected = {}
    for flavor, rows in groups.items():
        for index, (_, args, failure) in enumerate(rows):
            key = f'{flavor}{index}'
            result = observe(program, key)
            assert result[0] == int(failure) and bool(result[2]) == failure, (key, args, result)
            trace = b'1234' if len(args) == 4 else b'123' if args[-1] == 2 else b''
            expected[key] = result[0], trace + result[1], result[2]
    return expected


def observe(program, *args, host_exception=False):
    # dev002's libc++abi frees std::invalid_argument messages via free after
    # operator new. Restrict its workaround to expected ValueError processes.
    env = ENV
    if host_exception and '--libcxxabi-workaround' in sys.argv:
        env = dict(ENV, ASAN_OPTIONS=ENV['ASAN_OPTIONS'] + ':alloc_dealloc_mismatch=0')
    result = subprocess.run([program, *args], env=env, capture_output=True, timeout=10)
    return result.returncode, result.stdout, result.stderr


def literal(value):
    return json.dumps(value, ensure_ascii=False).replace(r'\u0000', r'\0')


def consumer(flavor, rows):
    # Return through a typed function, assign to a typed destination and read
    # the fields after the call's temporary operands have gone out of scope.
    prefix, signature, main = {
        'php': ('$', 'function fields(string $key, string $high):vector<string>',
                '$args=cli_arguments(); $items vector<string> = fields($args[1],$args[2]);'),
        'cpp': ('', 'vector<string> fields(string key, string high)',
                'vector<string> args=cli_arguments(); vector<string> items=fields(args[1],args[2]);'),
        'js': ('', 'function fields(key:string, high:string):vector<string>',
               'let args:vector<string> = cli_arguments(); let items:vector<string> = fields(args[1],args[2]);'),
    }[flavor]
    # Emit visible argument effects for a capped split and all explicit
    # four-argument CSV calls, including a rejected control.
    helpers = {
        'php': ('function marked(string $tag,string $text):string {echo $tag; return $text;}'
                'function cap():int {echo "3"; return 2;}'),
        'cpp': ('string marked(string tag,string text) {echo tag; return text;}'
                'int cap() {echo "3"; return 2;}'),
        'js': ('function marked(tag:string,text:string):string {echo tag; return text;}'
               'function cap():int {echo "3"; return 2;}'),
    }
    lines = [helpers[flavor], signature + ' {']
    for index, (operation, args, _) in enumerate(rows):
        values = [prefix + 'high' if arg == HIGH else literal(arg) for arg in args]
        if operation == 'split' and args[-1] == 2:
            first, second = ('2', '1') if flavor == 'php' else ('1', '2')
            values = [f'marked("{first}",{values[0]})', f'marked("{second}",{values[1]})', 'cap()']
        if operation == 'str_getcsv':
            if len(values) == 4:
                values = [f'marked("{i}",{value})' for i, value in enumerate(values, 1)]
            call = 'str_getcsv(' + ','.join(values) + ')'
        elif flavor == 'php':
            call = 'explode(' + ','.join([values[1], values[0], *values[2:]]) + ')'
        else:
            call = values[0] + '.split(' + ','.join(values[1:]) + ')'
        lines.append(f'    if ({prefix}key == "{flavor}{index}") {{ return {call}; }}')
    nested = {
        'php': 'if (implode("-",explode(",", "a,b")) != "a-b") {return 2;}'
               '$other=str_getcsv("c,d"); if (implode("-", $other) != "c-d") {return 3;}',
        'cpp': 'if (join("a,b".split(","), "-") != "a-b") {return 2;}',
        'js': 'if ("a,b".split(",").join("-") != "a-b") {return 2;}',
    }
    # A later argument replaces the source. The reader must still observe
    # the value selected at the earlier operand, including a method receiver.
    mutations = {
        'php': ("""
function change_separator(string &$sep):string { $sep = "!"; return "aaa,bbb"; }
function delimiter(string &$text):string { $text = "bad"; return ","; }
""", """
$sep = ",";
$parts = explode($sep, change_separator($sep));
if ($sep !== "!" || implode("-", $parts) !== "aaa-bbb") {return 4;}
$text = "aaa,bbb";
$csv = str_getcsv($text, delimiter($text));
if ($text !== "bad" || implode("=", $csv) !== "aaa=bbb") {return 5;}
$parts = explode("=", implode("=", $parts));
if (implode("+", $parts) !== "aaa+bbb") {return 6;}
$numbered hash<string,int> = [9 => "nine", 2 => "two"];
$named hash<string,string> = ["y" => "yes", "n" => "no"];
if (implode("-", $numbered) !== "nine-two" || implode("-", $named) !== "yes-no") {return 7;}
"""),
        'cpp': ("""
string change(vector<string>& values) { values[0] = "changed"; return "-"; }
string delimiter(string& text) { text = "changed"; return ","; }
""", """
string text = "a,b";
vector<string> parts = text.split(delimiter(text));
if (text != "changed" || join(parts, change(parts)) != "a-b" || parts[0] != "changed") {return 4;}
"""),
        'js': ("""
function change(&values:vector<string>):string { values[0] = "changed"; return "-"; }
function delimiter(&text:string):string { text = "changed"; return ","; }
""", """
let text:string = "a,b";
let parts:vector<string> = text.split(delimiter(text));
if (text != "changed" || parts.join(change(parts)) != "a-b" || parts[0] != "changed") {return 4;}
"""),
    }
    declarations, checks = mutations[flavor]
    lines.extend(['    return [];', '}', declarations, main, nested[flavor], checks,
                  f'foreach ({prefix}items as {prefix}item) {{ echo {prefix}item, "|"; }}', 'return 0;'])
    return '\n'.join(lines) + '\n'


HASH_JOINS = ('overload:2:hash<string,int64>:php:func:implode', 'overload:2:hash<string,string>:php:func:implode')


def field_imports(package, profile, out, roles):
    """Match consumer object imports to the pinned exports, before the final link."""
    interface = package / 'runtime-fields' / profile['fields'] / 'interface.json'
    exports = json.loads(interface.read_text())['functions']
    expected = {exports['fields\\' + name]['symbol'] for key in roles for name in profile['aliases'][key]}
    objects = list((out / 'bin').rglob('*.o'))
    assert objects
    lines = run('nm', '-u', *objects).stdout.splitlines()
    imports = {line.split()[-1] for line in lines if line.strip().startswith('U ')}
    published = {entry['symbol'] for entry in exports.values()}
    assert expected <= imports, (out, expected - imports)
    return imports, imports & published, expected


def check_imports(package, out, flavor):
    profile = json.loads((package / 'interface.json').read_text())['collections']
    if 'fields' not in profile:
        # Legacy SDKs publish native operations. The same behavior checks still apply.
        assert 'aliases' not in profile
        return
    roles = {
        'php': ('php:func:explode', 'php:func:str_getcsv', 'overload:2:vector<string>:php:func:implode'),
        'cpp': ('cpp:string:split', 'cpp:func:join'),
        'js': ('js:string:split', 'js:vector<string>:join'),
    }
    joins = tuple(key for key in HASH_JOINS if flavor == 'php' and key in profile['aliases'])
    imports, actual, expected = field_imports(package, profile, out, roles[flavor] + joins)
    assert len(expected) == (7 + len(joins) if flavor == 'php' else 3), expected
    assert actual == expected, (out, actual ^ expected)
    retired = {'scpp_join_strings', 'scpp_split_php', 'scpp_split_cpp', 'scpp_split_js', 'scpp_csv'}
    assert not imports & retired, (out, imports & retired)
    assert ('scpp_join_hash' in imports) == (flavor == 'php' and len(joins) < len(HASH_JOINS)), out


def check(client, flavor, rows, expected, sanitized):
    suffix = 'phs' if flavor == 'php' else flavor
    source = consumer(flavor, rows)

    def verify(label, code, edit=False):
        out, _, paths = client.build(label, code, suffix=suffix)
        if label == flavor and not edit:
            check_imports(client.pkg, out, flavor)
        program = out / 'bin/program'
        if sanitized and label == flavor and not (out / 'instrument').exists():
            program = client.instrument(out, paths, sanitized)
        for index, row in enumerate(rows):
            key = f'{flavor}{index}'
            actual = observe(program, key, HIGH, host_exception=row[2] and program.parent.name == 'instrument')
            wanted = (0, b'edited|', b'') if edit and index == 0 else expected[key]
            if actual != wanted:
                raise AssertionError((client.name, key, row, actual, wanted))

    verify(flavor, source)
    if client.base.name == client.target:
        _, report, _ = client.build(flavor, source, suffix=suffix)
        assert not report['rebuilt'] and not report['native'].get('linked'), report
        changed = source.replace('""', '"edited"', 1)
        verify(flavor, changed, True)
        invalid = changed.replace('cap());', '"bad");', 1)
        assert invalid != changed
        client.build(flavor, invalid, error='(explode|split) requires int64', suffix=suffix)
        if flavor == 'php':
            client.build(flavor, '$bad=str_getcsv("x", 123);', error='str_getcsv requires string')
        verify(flavor, source)
        verify(flavor + '-fresh', source)
    print(client.name, flavor, len(rows), 'field cases passed', flush=True)


def clients(work, trial):
    isolated = trial / 'consumer'
    shutil.copytree(ROOT / 'compiler', isolated / 'compiler', ignore=shutil.ignore_patterns('tests', 'examples', 'docs'))
    for src in ('tools/layout_probe', 'tools/api_generator/php'):
        shutil.copytree(ROOT / src, isolated / src)
    (isolated / 'app').mkdir()
    for mode in TARGETS:
        sdk = work / ('sdk-' + mode)
        pin = (sdk / 'current').read_text().strip()
        package = trial / 'installed' / pin
        shutil.copytree(sdk / pin, package)
        assert not list(package.rglob('*.phs'))
        sanitized = None
        if '--sanitize' in sys.argv:
            folder = work / 'san' / sdk.name
            sanitized = folder / (folder / 'current').read_text().strip()
        base = trial / mode
        base.mkdir()
        for target in TARGETS:
            yield Client(base, isolated, package, target), sanitized


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='fields-', dir=work))
    print('Fields trial', trial, flush=True)
    groups = {flavor: list(cases(flavor)) for flavor in ('php', 'cpp', 'js')}
    expected = oracle(trial, groups)
    for client, sanitized in clients(work, trial):
        for flavor, rows in groups.items():
            check(client, flavor, rows, expected, sanitized)


if __name__ == '__main__':
    main()
