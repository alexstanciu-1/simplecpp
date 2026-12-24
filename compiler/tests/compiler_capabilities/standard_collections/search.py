"""Installed PHP search and byte decoding checks, using fields.py's SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/search.py WORK --sanitize --libcxxabi-workaround
"""
import json
from pathlib import Path
import sys
import tempfile

from fields import clients, observe
from run import run


POSITIONS = ('strpos', 'stripos', 'strrpos', 'strripos')
STRINGS = ('strstr', 'strchr', 'stristr', 'strrchr', 'strpbrk', 'hex2bin')


def examples():
    # Bound the match start for negative reverse offsets, even for overlapping needles.
    for name in POSITIONS:
        reverse = name.startswith('strr')
        folded = 'i' in name
        yield f'{name}("aBAba","aba")', (2 if reverse else 0) if folded else None
        yield f'{name}("abc","ab")', 0
        yield f'{name}("","")', 0
        yield f'{name}("","x")', None
        yield f'{name}("aBa","a",3)', None
        yield f'{name}("aBa","",1)', 3 if reverse else 1
        yield f'{name}("aBa","",-1)', 2
        yield f'{name}("ababa","aba",-4)', 0 if reverse else 2
        yield f'{name}("ababa","aba",1)', 2
        yield f'{name}("ababa","aba",3)', None
        yield f'{name}("ababa","aba",-5)', 0
        yield f'{name}("a\\0b","\\0B",0)', 1 if folded else None
        yield f'{name}("é","É")', None
    yield 'strpos($s,"a",mutate($s))', 0
    yield 'strpos($s,"changed")', 0
    yield 'position_forward()', 0
    yield 'string_forward()', b'abc'
    yield 'strstr("abca","b")', b'bca'
    yield 'strstr(needle:"a", haystack:"abc", before_needle:true)', b''
    yield 'strstr("","")', b''
    yield 'strchr("abc","x")', None
    yield 'strchr("abc","c",true)', b'ab'
    yield 'stristr("AbCd","bC")', b'bCd'
    yield 'stristr("AbCd","Bc",true)', b'A'
    yield 'stristr("AbCd","x",true)', None
    yield 'strrchr("abac","ax")', b'ac'
    yield 'strrchr("abac","ax",true)', b'ab'
    yield r'strrchr("a\0b\0c","")', b'\0c'
    yield 'strrchr("abc","")', None
    yield r'strpbrk("a\0b","x\0")', b'\0b'
    yield 'strpbrk("abc","xyz")', None
    yield 'hex2bin("")', b''
    yield 'hex2bin("0")', None
    yield 'hex2bin("gh")', None
    yield 'hex2bin("AaFf00")', b'\xaa\xff\0'
    yield 'hex2bin("' + ('67' * 64) + '6z")', None
    yield 'hex2bin("' + bytes(range(256)).hex() + '")', bytes(range(256))


def program():
    lines = [r'''
function mutate(string &$s):int { $s = "changed"; return 0; }
function position_forward():result_or_false<int> { return strpos("abc","a"); }
function string_forward():result_or_false<string> { return strstr("abc","a"); }
$s = "abc";
$args = cli_arguments();
''']
    expected = {}
    failures = [(name + '("abc","",' + index + ')', 'Search offset outside subject')
                for name in POSITIONS for index in ('-9223372036854775808', '9223372036854775807')]
    failures.append(('strpbrk("","")', 'strpbrk(): characters must be non-empty'))
    for i, (expr, message) in enumerate(failures):
        lines.append(f'if ($args[1] === "{i}") {{ take($bad{i}, $ok{i}) = {expr}; return 2; }}')
        expected[str(i)] = (1, b'', message.encode() + b'\n')
    output = bytearray()
    for i, (expr, value) in enumerate(examples()):
        lines.append(f'if (take($v{i}) = {expr}) {{ echo "S", $v{i}; }} else {{ echo "F"; }} echo "|";')
        if isinstance(value, int):
            value = str(value).encode()
        output.extend((b'F' if value is None else b'S' + value) + b'|')
    expected['ok'] = (0, bytes(output), b'')
    return '\n'.join(lines + ['return 0;']), expected


def check_imports(pkg, out):
    profile = json.loads((pkg / 'interface.json').read_text())['collections']
    exports = json.loads((pkg / 'runtime-fields' / profile['fields'] / 'interface.json').read_text())['functions']
    aliases = profile['aliases']
    assert aliases['php:func:strstr'] == aliases['php:func:strchr']
    names = {name for key in POSITIONS + STRINGS for name in aliases['php:func:' + key]}
    symbols = {exports['fields\\' + name]['symbol'] for name in names}
    assert len(symbols) == 16, symbols
    objects = list((out / 'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert symbols <= imports, symbols - imports


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='search-', dir=work))
    source, expected = program()
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('search', source)
        check_imports(client.pkg, out)
        programs = [out / 'bin/program']
        if sanitized:
            programs.append(client.instrument(out, paths, sanitized))
        for executable in programs:
            for key, wanted in expected.items():
                result = observe(executable, key, host_exception=key != 'ok' and executable.parent.name == 'instrument')
                assert result == wanted, (client.name, key, result, wanted)
        print(client.name, len(list(examples())), 'search results and', len(expected) - 1, 'errors passed', flush=True)


if __name__ == '__main__':
    main()
