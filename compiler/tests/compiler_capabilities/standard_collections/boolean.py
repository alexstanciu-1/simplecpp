"""Grouped installed RT3.3 truth transport, comparison and line-format checks.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/boolean.py WORK --sanitize --libcxxabi-workaround
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import run


KEYS = {
    'phs': 'str_starts_with str_ends_with str_contains nl2br wordwrap substr_compare',
    'cpp': 'starts_with ends_with contains',
    'js': 'startsWith endsWith includes',
}


def check_imports(pkg, out, suffix, keys):
    profile = json.loads((pkg/'interface.json').read_text())['collections']
    exports = json.loads((pkg/'runtime-fields'/profile['fields']/'interface.json').read_text())['functions']
    prefix = 'php:func:' if suffix == 'phs' else suffix + ':string:'
    names = {name for key in keys.split() for name in profile['aliases'][prefix + key]}
    symbols = {exports['fields\\' + name]['symbol'] for name in names}
    objects = list((out/'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert symbols <= imports, symbols - imports


PHP = r'''
function change(string &$input):bool { $input = "changed"; return false; }
$args = cli_arguments();
if ($args[1] === "sep") { echo wordwrap("x", 0, "", true); return 1; }
if ($args[1] === "cut") { echo wordwrap("x", 0, ";", true); return 1; }
$s = "a\0b";
echo str_starts_with($s,"a\0"), str_ends_with($s,"\0b"), str_contains($s,"\0"), "|";
echo str_starts_with($s,"a\0bc"), str_ends_with($s,"xa\0b"), str_contains($s,"ab"), "|";
if (str_starts_with("", "") && str_ends_with("a","") && str_contains("","")) { echo "ok|"; }
echo nl2br("a\r\nb\n\rc\r\rd"), "|";
$s = "a\nb";
echo nl2br(string: $s, use_xhtml: change($s)), "|", $s, "|";
echo wordwrap("abc"), "|", wordwrap("one two", 3), "|", wordwrap("one two", 3, "--"), "|";
echo wordwrap("a\0ybcd", 2, "\0x", true), "|", wordwrap("abcdef", 2, "-", true), "|";
echo wordwrap("", 0, "", true), wordwrap("a b c", 0, "/"), "|";
echo substr_compare("abc", "bc", -2), substr_compare("a\0b", "a\0x", 0, -1), "|";
echo substr_compare("abc", "BC", 1, 2, true), substr_compare("abc", "a", -4) <=> 0;
return 0;
'''
OUTPUT = (b'truetruetrue|falsefalsefalse|ok|a<br />\r\nb<br />\n\rc<br />\r<br />\rd|'
          b'a<br>\nb|changed|abc|one\ntwo|one--two|a\0ybc\0xd|ab-cd-ef|a/b/c|00|0-1')
ERRORS = {
    'sep': b'wordwrap(): Argument #3 ($break) must not be empty\n',
    'cut': b'wordwrap(): Argument #4 ($cut_long_words) cannot be true when argument #2 ($width) is 0\n',
}


def cases():
    yield 'phs', PHP, OUTPUT, ERRORS
    for suffix, declaration in [('cpp', 'string s'), ('js', 'let s:string')]:
        start, end, contains = KEYS[suffix].split()
        source = declaration + rf''' = "a\0b";
if (!s.{start}("a\0") || !s.{end}("\0b") || !s.{contains}("\0")) {{ return 2; }}
if (s.{start}("a\0bc") || s.{end}("xa\0b") || s.{contains}("ab")) {{ return 3; }}
if (s.{start}("") && s.{end}("") && s.{contains}("")) {{ echo "ok"; }}
return 0;
'''
        yield suffix, source, b'ok', {}


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='boolean-', dir=work))
    for client, sanitized in clients(work, trial):
        for suffix, source, expected, errors in cases():
            out, _, paths = client.build('boolean-' + suffix, source, suffix=suffix)
            check_imports(client.pkg, out, suffix, KEYS[suffix])
            programs = [out/'bin/program']
            if sanitized:
                programs.append(client.instrument(out, paths, sanitized))
            for program in programs:
                actual = observe(program, 'ok')
                assert actual == (0, expected, b''), (program, actual, expected)
                for mode, error in errors.items():
                    actual = observe(program, mode, host_exception=True)
                    assert actual == (1, b'', error), actual
            print(client.name, suffix, 'boolean passed', flush=True)


if __name__ == '__main__':
    main()
