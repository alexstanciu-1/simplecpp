"""Grouped scalar text conformance and lifetime checks. Use fields.py's SDK layout.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/scalar_text.py WORK --sanitize
"""
import codecs
import json
from pathlib import Path
import sys
import tempfile
from urllib.parse import quote_from_bytes

from census import FIXTURES, compile_one
from fields import clients, observe
from run import FLAGS, ROOT, TARGETS, run


def byte_transforms():
    # Keep an independent byte oracle even when both consumers share one SDK.
    data = bytes(range(256))
    raw = quote_from_bytes(data, safe='').encode('ascii')
    form = raw.replace(b'~', b'%7E').replace(b'%20', b'+')
    rotated = codecs.encode(data.decode('latin1'), 'rot_13').encode('latin1')
    escaped = ''.join(f'%{byte:02x}' for byte in data)
    source = r'''
function transform_input(string $value, int &$calls): string {
    $calls++;
    return $value;
}
$bytes = "";
for ($i = 0; $i < 256; $i++) { $bytes .= chr($i); }
$calls = 0;
echo strrev(""), str_rot13(""), urlencode(""), rawurlencode(""), urldecode(""), rawurldecode(""), "|";
echo strrev(transform_input($bytes, $calls)), "|", str_rot13(transform_input($bytes, $calls)), "|";
echo urlencode(string: transform_input($bytes, $calls)), "|", rawurlencode(string: transform_input($bytes, $calls)), "|";
$escapes = "@ESCAPES@";
echo urldecode(string: transform_input($escapes, $calls)), "|", rawurldecode(string: transform_input($escapes, $calls)), "|";
echo $calls, "|", urldecode($bytes), "|", rawurldecode($bytes), "|";
$bad = "%+%0G%G0%%41%2%42%252F%2B+%00Z%f";
echo urldecode($bad), "|", rawurldecode($bad), "|", urldecode("%"), "|", rawurldecode("%"), "|";
$saved = $bytes;
$bytes = strrev($bytes);
echo $bytes, "|", $saved, "|", rawurldecode(rawurlencode(str_rot13(str_rot13($saved))));
'''.replace('@ESCAPES@', escaped)
    expected = b'|'.join([b'', data[::-1], rotated, form, raw, data, data, b'6',
                          data.replace(b'+', b' '), data,
                          b'% %0G%G0%A%2B%2F+ \0Z%f', b'%+%0G%G0%A%2B%2F++\0Z%f',
                          b'%', b'%', data[::-1], data, data])
    return source, expected


def programs():
    # Keep the PHP binding checks independent of the filesystem fixture and
    # run the two other language member suites as their own application units.
    php = (FIXTURES/'format.phs').read_text()
    php = php[php.index('function check_string_bindings()'):].replace('return check_padding();', 'return 0;')
    php += (FIXTURES/'text.phs').read_text()
    php += r'''
if (check_string_bindings() !== 0 || check_text_helpers() !== 0) { return 1; }
$decimal = "+123";
echo (int)$decimal, ":", (string)3.5, ":", (string)null, ":", (string)false, "\n";
echo chr(255), chr(-1), ord(""), ord("A"), str_repeat("xy",2);
$s string="";
take($s,$ok) = stristr("abcdefghijklmnopqrstuvwxyz", "B");
if (!$ok || $s !== "bcdefghijklmnopqrstuvwxyz") { return 2; }
take($s,$ok) = stristr("short","missing");
if ($ok || $s !== "bcdefghijklmnopqrstuvwxyz") { return 3; }
take($d,$ok) = hex2bin("410042");
if (!$ok) { return 4; }
if ($d !== "A\0B") { return 4; }
'''
    yield 'phs', php + byte_transforms()[0]
    for name, suffix in [('members.cpp','cpp'), ('js_members.js','js')]:
        yield suffix, (FIXTURES/name).read_text() + f'\nreturn check_{suffix}_members();\n'


def check_text_imports(client, out):
    profile = json.loads((client.pkg/'interface.json').read_text())['collections']
    package = client.pkg/'runtime-fields'/profile['fields']
    exports = json.loads((package/'interface.json').read_text())['functions']
    expected = set()
    for name in ('strrev', 'str_rot13', 'urlencode', 'rawurlencode', 'urldecode', 'rawurldecode'):
        target, = profile['aliases']['php:func:' + name]
        expected.add(exports['fields\\' + target]['symbol'])
    objects = list((out/'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert len(expected) == 6 and expected <= imports, expected - imports
    if client.target == 'llvm':
        assert not list((out/'gen').rglob('*.cpp'))
    definitions = run('nm', '-C', '--defined-only', client.pkg/'provider.a').stdout
    for name in ('reverse_bytes', 'ascii_rot13', 'urlencode', 'rawurlencode', 'rawurldecode'):
        assert ' T scpp::str::' + name + '(' not in definitions, name


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='scalar-text-', dir=work))
    print('Scalar text trial', trial, flush=True)
    config = trial/'production.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference', cache=str(trial/'cache'),
                                      flags=[*FLAGS,'-I',str(ROOT/'runtime/generated/public')])))
    expected = {}
    for suffix, source in programs():
        for target in TARGETS:
            result = compile_one(ROOT, ROOT/'build/clang', config, trial/(suffix+'-'+target), source, target, suffix)
            assert result[:2] == ['run', 0] and not result[3], (suffix, target, result)
            assert expected.setdefault(suffix, bytes.fromhex(result[2])) == bytes.fromhex(result[2])
    assert expected['phs'].endswith(b'123:3.5:null:false\n\xff\xff065xyxy' + byte_transforms()[1])
    for client, sanitized in clients(work, trial):
        for suffix, source in programs():
            out, _, paths = client.build('text-'+suffix, source, suffix=suffix)
            if suffix == 'phs':
                check_text_imports(client, out)
            programs_to_test = [out/'bin/program']
            if sanitized:
                programs_to_test.append(client.instrument(out, paths, sanitized))
            for program in programs_to_test:
                actual = observe(program)
                assert actual == (0,expected[suffix],b''), (program, actual, expected[suffix])
            print(client.name, suffix, 'passed', flush=True)


if __name__ == '__main__':
    main()
