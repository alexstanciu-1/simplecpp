"""RT3.2 grouped byte tests. Use fields.py's SDK layout and sanitizer options."""
import json
from pathlib import Path
import sys
import tempfile

from census import compile_one
from fields import clients, observe
from run import FLAGS, ROOT, TARGETS, run


MIGRATED = ('ord', 'chr', 'bin2hex', 'addslashes', 'stripslashes',
            'quoted_printable_encode', 'quoted_printable_decode', 'str_increment')

SOURCE = r'''
function observed_bytes(string $value, int &$calls):string {
    ++$calls;
    return $value;
}
$args = cli_arguments();
if (count($args) > 1) {
    if ($args[1] === "empty") { echo str_increment(""); }
    if ($args[1] === "invalid") { echo str_increment("x!1"); }
    if ($args[1] === "underflow") { echo str_decrement("01"); }
    return 2;
}
$bytes = "";
for ($i = 0; $i < 256; ++$i) {
    $char = chr($i - 256);
    if (ord($char) !== $i || chr($i + 256) !== $char) { return 3; }
    $bytes .= $char;
}
echo ord(""), ord("Az"), chr(0), chr(-1), "|";
echo bin2hex($bytes), "|", addslashes(string: $bytes), "|";
echo stripslashes(addslashes($bytes)), "|", stripslashes("a\\qb\\0c\\\\"), "|";
echo stripslashes("trailing" . chr(92)), "|";
echo quoted_printable_decode(quoted_printable_encode($bytes)), "|";
echo quoted_printable_decode(string: "a=00b=Ff=  \t\r\nc=\rd=\ne=Z=41=0!\0ignore"), "|";
echo quoted_printable_decode("="), quoted_printable_decode("x= \t"), "|";
echo quoted_printable_encode("a \r\n\t=\0\rb\n "), "|";
$calls = 0;
$s = "9Zz";
$s = str_increment(string: observed_bytes($s, $calls));
echo $s, "|", $calls, "|", str_increment("0099"), "|", str_increment("aZ9"), "|";
echo str_decrement($s), "|";
echo addslashes(""), stripslashes(""), bin2hex(""), quoted_printable_encode(""), quoted_printable_decode("");
'''

# Room required before the escape differs from bytes actually written.
BOUNDARIES = [(75, 65, b'=\r\nA'), (72, 61, b'=3D'), (73, 61, b'=\r\n=3D'),
              (69, 128, b'=80'), (70, 223, b'=\r\n=DF'), (66, 224, b'=E0'),
              (67, 239, b'=\r\n=EF'), (63, 240, b'=F0'), (64, 244, b'=\r\n=F4'),
              (75, 245, b'=F5'), (75, 255, b'=FF')]


def program():
    source = SOURCE
    data = bytes(range(256))
    escaped = b''.join(b'\\0' if b == 0 else (b'\\' if b in (34, 39, 92) else b'') + bytes([b])
                       for b in data)
    expected = b'|'.join([b'065\x00\xff', data.hex().encode(), escaped, data, b'aqb\x00c\\',
                          b'trailing', data, b'a\x00b\xffcde=ZA=0!', b'x', b'a=20\r\n=09=3D=00=0Db=0A ',
                          b'10Aa', b'1', b'0100', b'bA0', b'9Zz', b''])
    for n, b, suffix in BOUNDARIES:
        source += f'echo quoted_printable_encode("{"X" * n}" . chr({b})), "|";\n'
        expected += b'X' * n + suffix + b'|'
    return source, expected


def check_imports(client, out):
    profile = json.loads((client.pkg/'interface.json').read_text())['collections']
    package = client.pkg/'runtime-fields'/profile['fields']
    exports = json.loads((package/'interface.json').read_text())['functions']
    expected = set()
    for name in MIGRATED:
        target, = profile['aliases']['php:func:' + name]
        expected.add(exports['fields\\' + target]['symbol'])
    objects = list((out/'bin').rglob('*.o'))
    imports = {line.split()[-1] for line in run('nm', '-u', *objects).stdout.splitlines()
               if line.strip().startswith('U ')}
    assert len(expected) == len(MIGRATED) and expected <= imports, expected - imports
    if client.target == 'llvm':
        assert not list((out/'gen').rglob('*.cpp'))


def main():
    work = Path(sys.argv[1]).resolve()
    trial = Path(tempfile.mkdtemp(prefix='transforms-', dir=work))
    config = trial/'production.json'
    config.write_text(json.dumps(dict(cxx='clang++', runtime_provider='native-reference', cache=str(trial/'cache'),
                                      flags=[*FLAGS, '-I', str(ROOT/'runtime/generated/public')])))
    source, expected = program()
    errors = {}
    for target in TARGETS:
        out = trial/('reference-' + target)
        result = compile_one(ROOT, ROOT/'build/clang', config, out, source, target)
        assert result == ['run', 0, expected.hex(), ''], (out, result)
        for key in ('empty', 'invalid', 'underflow'):
            actual = observe(out/'bin/program', key)
            assert actual[0] == 1 and actual[2] and errors.setdefault(key, actual) == actual, actual
    for client, sanitized in clients(work, trial):
        out, _, paths = client.build('transforms', source)
        check_imports(client, out)
        programs = [out/'bin/program']
        if sanitized:
            programs.append(client.instrument(out, paths, sanitized))
        for exe in programs:
            actual = observe(exe)
            assert actual == (0, expected, b''), (exe, actual)
            for key, wanted in errors.items():
                actual = observe(exe, key, host_exception=exe.parent.name == 'instrument')
                assert actual == wanted, (exe, key, actual, wanted)
        print(client.name, len(expected), 'bytes and exact errors passed', flush=True)


if __name__ == '__main__':
    main()
