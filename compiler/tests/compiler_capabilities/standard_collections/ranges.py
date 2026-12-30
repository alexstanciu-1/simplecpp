"""Installed range operations. Uses fields.py's SDK and sanitizer layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/ranges.py WORK --sanitize --libcxxabi-workaround
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import run


def examples(flavor):
    if flavor == 'php':
        yield r'str_repeat(times:3,string:"a\0")', b'a\0' * 3
        yield 'str_repeat("",9223372036854775807)', b''
        yield 'str_repeat($s,0)', b''
        yield 'str_repeat($s,2)', b'abcabc'
        yield 'substr("abcdef",-3)', b'def'
        yield 'substr("abcdef",1,-1)', b'bcde'
        yield 'substr("abc",-9223372036854775808,9223372036854775807)', b'abc'
        yield 'substr("abc",1,-9223372036854775808)', b''
        yield 'substr_replace("abc","X",-1)', b'abXc'
        yield 'substr_replace("abc","X",2,-2)', b'abc'
        yield 'substr_replace("abc","X",1,9223372036854775807)', b'aX'
        yield 'substr_count("aaaaa","aa")', b'2'
        yield 'substr_count("aaaaa","aa",-3)', b'1'
        yield 'substr_count("aaaaa","aa",1,-1)', b'1'
        yield 'str_replace_first("aba","Z","ababa")', b'Zba'
        yield 'str_replace_first("","Z","abc")', b'abc'
        yield r'strtr(string:"aab\0c",from:"aba\0c",to:"xyz!")', b'zzy!c'
        yield 'strtr("éa","aé","Aé")', 'éA'.encode()
        yield 'str_pad("X",3)', b'X  '
        yield 'str_pad("X",4,"ab")', b'Xaba'
        yield 'str_pad("X",4,"ab",STR_PAD_BOTH)', b'aXab'
        yield 'chunk_split("")', b'\r\n'
        yield 'chunk_split("abc",2)', b'ab\r\nc\r\n'
        yield r'chunk_split("abc",1,"\0")', b'a\0b\0c\0'
        yield 'chunk_split("abc",9223372036854775807,"")', b'abc'
        yield 'str_repeat("xy",2)', b'xyxy'
        yield 'substr_replace($s,$s,mutate($s),1)', b'aabcc'
        yield '$s', b'changed'
        return
    js = flavor == 'js'
    first, last, count, replace, all_matches, left, right, cut = (
        ('indexOf','lastIndexOf','countMatches','replace','replaceAll','padStart','padEnd','slice') if js else
        ('find','rfind','count_matches','replace_first','replace_all','pad_start','pad_end','substr'))
    yield f'"abc".{cut}(-2)', b'bc'
    yield f'"abcd".{cut}(1,2)', b'b' if js else b'bc'
    yield f'"abc".{cut}(2,-2)', b''
    yield f'"aaaaa".{count}("aa")', b'2'
    yield f'"aaaaa".{count}("aa",-3)', b'1'
    yield f'"aaaaa".{count}("aa",1,-1)', b'1'
    yield f'"abc".{first}("d")', b'-1'
    yield f'"ababa".{first}("aba",1)', b'2'
    yield f'"ababa".{first}("",9223372036854775807)', b'5' if js else b'-1'
    yield f'"ababa".{last}("aba")', b'2'
    yield f'"ababa".{last}("aba",1)', b'0'
    yield f'"a".{last}("longer",9223372036854775807)', b'-1'
    if js:
        yield f'"abab".{first}("a",-9223372036854775808)', b'0'
        yield f'"abab".{last}("a",-9223372036854775808)', b'0'
    yield f'"aaba".{replace}("a","ab")', b'ababa'
    yield f'"aaaaa".{all_matches}("aa","b")', b'bba'
    yield f'"abc".{all_matches}("","X")', b'abc'
    yield f'"X".{left}(3)', b'  X'
    yield f'"X".{right}(3)', b'X  '
    yield f'"X".{left}(4,"ab")', b'abaX'
    yield f'"X".{right}(4,"")', b'X'
    yield '"xy".repeat(2)', b'xyxy'
    yield r'"a\0".repeat(3)', b'a\0' * 3
    yield '"".repeat(9223372036854775807)', b''
    yield 's.repeat(0)', b''
    yield 's.repeat(2)', b'abcabc'
    yield f's.{cut}(mutate(s))', b'bc'
    yield 's', b'changed'


def failures(flavor):
    if flavor == 'php':
        yield 'chunk_split("",0)', 'chunk_split(): Argument #2 ($length) must be greater than 0'
        yield 'str_pad("abc",1,"",99)', 'str_pad(): Argument #3 ($pad_string) must not be empty'
        yield 'str_pad("abc",1,"x",99)', 'str_pad(): Argument #4 ($pad_type) must be STR_PAD_LEFT, STR_PAD_RIGHT, or STR_PAD_BOTH'
        yield 'substr_count("abc","",-8,9)', 'Substring count requires a nonempty needle'
        yield 'substr_count("abc","x",-9223372036854775808,9)', 'Substring count offset outside subject'
        yield 'substr_count("abc","x",1,-9223372036854775808)', 'Substring count length outside subject'
    if flavor == 'cpp':
        yield '"abc".find("",-1)', 'Search position must be nonnegative'
        yield '"abc".rfind("",-1)', 'Search position must be nonnegative'
    yield ('str_repeat("",-1)' if flavor == 'php' else '"".repeat(-1)'), 'negative_string_repeat'
    for argument, message in [('-1','negative_string_repeat'), ('9223372036854775807','string_repeat_too_large')]:
        yield ('str_repeat("ab",' if flavor == 'php' else '"ab".repeat(') + argument + ')', message


def program(flavor):
    prefix, declaration = {
        'php': ('$', 'function mutate(string &$s):int {$s="changed";return 1;} $s="abc"; $args=cli_arguments();'),
        'cpp': ('', 'int mutate(string& s) {s="changed";return 1;} string s="abc"; vector<string> args=cli_arguments();'),
        'js': ('', 'function mutate(&s:string):int {s="changed";return 1;} let s:string="abc"; let args:vector<string> =cli_arguments();'),
    }[flavor]
    lines = [declaration]
    expected = {}
    for i, (expr, message) in enumerate(failures(flavor)):
        lines.append(f'if ({prefix}args[1] == "{i}") {{ echo {expr}; return 2; }}')
        expected[str(i)] = (1, b'', message.encode() + b'\n')
    output = bytearray()
    for expr, value in examples(flavor):
        lines.append(f'echo {expr}, "|";')
        output.extend(value + b'|')
    expected['ok'] = (0, bytes(output), b'')
    return '\n'.join(lines + ['return 0;']), expected


def check_imports(pkg, out, flavor):
    profile = json.loads((pkg/'interface.json').read_text())['collections']
    exports = json.loads((pkg/'runtime-fields'/profile['fields']/'interface.json').read_text())['functions']
    keys = {
        'php': 'substr substr_replace substr_count str_replace_first strtr str_pad chunk_split str_repeat',
        'cpp': 'substr count_matches find rfind replace_first replace_all pad_start pad_end repeat',
        'js': 'slice countMatches indexOf lastIndexOf replace replaceAll padStart padEnd repeat',
    }[flavor].split()
    prefix = flavor + (':func:' if flavor == 'php' else ':string:')
    names = {name for key in keys for name in profile['aliases'][prefix + key]}
    symbols = {exports['fields\\' + name]['symbol'] for name in names}
    objects = list((out/'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert symbols <= imports, symbols - imports


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='ranges-', dir=work))
    for client, sanitized in clients(work, trial):
        for flavor in ('php','cpp','js'):
            source, expected = program(flavor)
            out, _, paths = client.build('ranges-'+flavor, source, suffix='phs' if flavor == 'php' else flavor)
            check_imports(client.pkg, out, flavor)
            programs = [out/'bin/program']
            if sanitized:
                programs.append(client.instrument(out, paths, sanitized))
            for executable in programs:
                for key, wanted in expected.items():
                    result = observe(executable, key, host_exception=key != 'ok' and executable.parent.name == 'instrument')
                    assert result == wanted, (client.name, flavor, key, result, wanted)
            print(client.name, flavor, len(expected), 'range scenarios passed', flush=True)


if __name__ == '__main__':
    main()
