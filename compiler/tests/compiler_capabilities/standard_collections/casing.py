"""Grouped RT3.2 installed text checks with an independent byte oracle.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/casing.py WORK --sanitize --libcxxabi-workaround
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import run


PHP = r'''
function change_mask(string &$text):string { $text = "edited"; return "x"; }
$args = cli_arguments();
if ($args[1] === "bad") { echo strncmp("", "", -1); return 1; }
if ($args[1] === "fold") { echo strncasecmp("a", "a", -1); return 1; }
$all = "\0" . $args[2];
echo strtolower($all), strtoupper($all), "|";
echo lcfirst("AAA"), ucfirst("abc"), ucfirst(""), "|";
echo ucwords(string: "aaaa", separators: "a"), ucwords("ab cd"), ucwords("a b",""), "|";
echo ucwords("a\0b","\0"), ucwords("a" . $args[3] . "b"), "|";
echo trim("\0 a\0 b \0"), trim($args[3]), ltrim(" xx "), rtrim(" xx "), chop("B\n"), "|";
echo trim("abba","ab"), trim("x",""), ltrim("aabca","a"), rtrim("aabca","a"), chop("abba","a"), "|";
$subject = "xlong text that was captured before the maskx";
$subject = trim($subject, change_mask($subject));
echo $subject, "|";
echo strcmp("a\0b","a\0d") <=> 0, strcasecmp("a\0b","A\0B"), strcasecmp("B","["), "|";
echo strncmp("a","b",0), strncasecmp("ab","ABc",2), strncmp("a","abc",9223372036854775807), "|";
echo strnatcmp("00012","12"), strnatcmp("a01","a1"), strnatcmp("a2","a10"), "|";
echo strnatcmp("a9 z","a9z"), strnatcasecmp("A\0b","a\0B"), strnatcasecmp("b","["), "|";
echo strnatcmp("x10000000000000000000000000000000000000","x9999999999999999999999999999999999999");
return 0;
'''
DATA = bytes(range(1, 256))
ALL = b'\0' + DATA
EXPECTED = (ALL.lower() + ALL.upper() + b'|aAAAbc|AaAaAb CdA b|A\0BA\fB|a\0 b\fxx  xxB|xbcaaabcabb|'
            b'long text that was captured before the mask|-107|00-1|0-1-1|-10-1|1')


def cases():
    yield 'phs', PHP, EXPECTED
    for suffix, declaration, start, end, lower, upper in [
        ('cpp', 'vector<string> args=cli_arguments(); string text=args[2];',
         'trim_start', 'trim_end', 'to_lower', 'to_upper'),
        ('js', 'let args:vector<string> = cli_arguments(); let text:string=args[2];',
         'trimStart', 'trimEnd', 'toLowerCase', 'toUpperCase'),
    ]:
        source = declaration + f'''
echo text.{lower}(), text.{upper}(), "|";
text = args[3] + " X " + args[3];
echo text.trim(), "|", text.{start}(), "|", text.{end}();
text = "\\0 X \\0";
echo text.trim();
return 0;
'''
        yield suffix, source, DATA.lower() + DATA.upper() + b'|X|X \f|\f X\0 X \0'


def check_imports(pkg, out, suffix):
    profile = json.loads((pkg/'interface.json').read_text())['collections']
    package = pkg/'runtime-fields'/profile['fields']
    exports = json.loads((package/'interface.json').read_text())['functions']
    keys = {
        'phs': 'strtolower strtoupper lcfirst ucfirst ucwords trim ltrim rtrim chop strcmp strcasecmp strncmp strncasecmp strnatcmp strnatcasecmp',
        'cpp': 'to_lower to_upper trim trim_start trim_end',
        'js': 'toLowerCase toUpperCase trim trimStart trimEnd',
    }[suffix].split()
    prefix = 'php:func:' if suffix == 'phs' else suffix + ':string:'
    expected = {exports['fields\\' + name]['symbol']
                for key in keys for name in profile['aliases'][prefix + key]}
    objects = list((out/'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert expected <= imports, expected - imports


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='casing-', dir=work))
    for client, sanitized in clients(work, trial):
        for suffix, source, expected in cases():
            out, _, paths = client.build('casing-' + suffix, source, suffix=suffix)
            check_imports(client.pkg, out, suffix)
            programs = [out/'bin/program']
            if sanitized:
                programs.append(client.instrument(out, paths, sanitized))
            for program in programs:
                actual = observe(program, 'ok', DATA, b'\f')
                assert actual == (0, expected, b''), (program, actual, expected)
                if suffix == 'phs':
                    for mode in ('bad', 'fold'):
                        actual = observe(program, mode, host_exception=True)
                        assert actual == (1, b'', b'Byte comparison limit must be nonnegative\n'), actual
            print(client.name, suffix, 'casing passed', flush=True)


if __name__ == '__main__':
    main()
