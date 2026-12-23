"""K-B checked scalar boundaries. Run after numeric SDK publication as in numeric.py."""
from pathlib import Path
import sys
import tempfile

from fields import clients, observe


def program():
    source = ['''
function to_box(int16 $n):mixed { return $n; }
function to_narrow(dynamic $d):int16 { return $d; }
function take_narrow(int16 $value):int { return (int)$value; }
function counted(int &$calls):mixed { ++$calls; return 128; }
$mode = cli_argc() - 1;
if ($mode === 1) {
    $old int8 = 8;
    $calls int = 0;
    try { $old = (int8)counted($calls); }
    finally { echo $calls, ":", (int)$old; }
    return 1;
}
if ($mode === 2) { $text dynamic = "2"; $bad int16 = $text; return 2; }
if ($mode === 3) {
    $kept mixed = 13;
    $object dynamic = [7];
    try { $kept = (mixed)$object; }
    finally { echo (int)$kept; }
    return 3;
}
''']
    for family in ('mixed', 'dynamic'):
        for width, n in [('byte', 255), ('int8', -128), ('int16', -32768), ('int32', -2147483648),
                         ('uint16', 65535), ('uint32', 4294967295), ('int', -4294967296)]:
            k = f'{family}_{width}'
            source.append(f'''
$n{k} {width} = {n};
$x{k} {family} = $n{k};
$a{k} {width} = $x{k};
$b{k} = ({width})$x{k};
if ((int)$a{k} !== {n} || (int)$b{k} !== {n}) {{ return 4; }}
$x{k} = $n{k};
if ((int)$x{k} !== {n}) {{ return 5; }}
''')
    source.append('''
$short int16 = -71;
$table mixed = [$short];
$peer dynamic = (dynamic)$table[0];
$back mixed = (mixed)$peer;
$f dynamic = -4.75;
$as_word int8 = $f;
$flag mixed = true;
$as_byte byte = $flag;
$typed_bool bool = $flag;
if (!$typed_bool || !(bool)$flag) { return 6; }
$record dynamic = ["k" => $short];
$record["k"] = $short;
$optional ?int16 = $short;
$wrapped mixed = $optional;
$none ?int16 = null;
$empty dynamic = $none;
echo (int)to_box($short), (int)to_narrow($peer), take_narrow($back), (int)$as_word,
     (int)$as_byte, (int)$record["k"], (int)$wrapped, is_null($empty);
return 0;
''')
    return ''.join(source)


def verify(exe):
    expected = [(0, b'-71-71-71-41-71-71true', b''),
                (1, b'1:8', b'integer_cast_out_of_range\n'),
                (1, b'', b'boxed_scalar_kind\n'),
                (1, b'13', b'boxed_container_family_conversion\n')]
    for count, result in enumerate(expected):
        actual = observe(exe, *(['x'] * count), host_exception=count != 0)
        assert actual == result, (exe, count, actual, result)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='box-conversions-', dir=root))
    for client, sanitized in clients(root, work):
        for source, error in [
            ('$n int16=1; $x mixed=2; $n=$x;', 'Unsupported boxed conversion'),
            ('$x mixed=2; $y dynamic=$x;', 'Unsupported boxed conversion'),
            ('$x=(mixed)(dynamic)[1];', 'Cannot convert a boxed container'),
            ('function f(int16 &$v):void {} $x mixed=1; f($x);', 'Reference argument requires exact'),
            ('function f(uint64 $x):mixed { return $x; }', 'Unsupported boxing'),
            ('$x dynamic=1; $y uint64=$x;', 'Unsupported boxed conversion'),
        ]:
            client.build('conversion', source, error=error, modules=['numeric'])
        out, _, links = client.build('conversion', program(), modules=['numeric'])
        verify(out / 'bin/program')
        if sanitized:
            verify(client.instrument(out, links, sanitized))
        print(client.name, 'boxed scalar conversions passed', flush=True)
