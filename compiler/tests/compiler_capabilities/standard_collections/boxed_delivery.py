"""K-C scalar peer and managed result gate. Use numeric-enabled SDKs as in numeric.py.

    python3 -B compiler/tests/compiler_capabilities/standard_collections/boxed_delivery.py WORK --sanitize --libcxxabi-workaround
"""
from pathlib import Path
import sys
import tempfile

from boxed_elements import implementations
from fields import clients, observe


# Exercise signed extension and the top bit of every unsigned peer.
PEERS = [('byte', 255), ('int8', -127), ('int16', -32767), ('int32', -2147483647),
         ('uint16', 65535), ('uint32', 4294967295), ('int', -4294967297)]


def peers():
    source = []
    results = []
    for family in ('mixed', 'dynamic'):
        for index, (width, n) in enumerate(PEERS):
            tag = f'{family}{index}'
            source.append(f'''
$x{tag} {family} = 5;
$n{tag} {width} = {n};
$count{tag} {width} = 2;
echo (int)($x{tag} + $n{tag}), ":", (int)($n{tag} - $x{tag}), ":", (int)($x{tag} - $n{tag}), ":";
echo (int)($x{tag} * $n{tag}), ":", (int)($n{tag} / $x{tag}), ":", (int)($n{tag} % $x{tag}), ":";
echo $x{tag} & $n{tag}, ":", $n{tag} | $x{tag}, ":", $x{tag} ^ $n{tag}, ":";
echo $x{tag} << $count{tag}, ":", $count{tag} << $x{tag}, ":", $x{tag} >> $count{tag}, ":";
echo $n{tag} < $x{tag}, ":", $x{tag} <= $n{tag}, ":", $n{tag} >= $x{tag}, ":", $x{tag} > $n{tag}, ":";
$x{tag} = 0.5;
echo (float)($x{tag} + $n{tag}), ":", (float)($n{tag} - $x{tag}), ";";
''')
            q = (abs(n) // 5) * (-1 if n < 0 else 1)
            row = (5 + n, n - 5, 5 - n, 5 * n, q, n - 5 * q, 5 & n, n | 5, 5 ^ n,
                   20, 64, 1, n < 5, 5 <= n, n >= 5, 5 > n, n + 0.5, n - 0.5)
            results.append(':'.join(str(x).lower() for x in row) + ';')
    return ''.join(source) + 'return 0;', ''.join(results).encode()


DELIVERY = r'''
function duplicate<T>(T $x): T { return $x; }
function choose<T>(T $a, T $b, int $n): T {
    if ((10 / $n) === 0) { return $a; }
    return $b;
}
function right_count(mixed &$x): int8 { echo "R"; $x = 0; return 2; }
function first(): dynamic { echo "L"; return "wrong"; }
function second(): int16 { echo "R"; return 64; }
function partial(mixed $x): Iterator<int> {
    foreach ($x as $item) { yield (int)$item; }
}
function complete(dynamic $x): Iterator<int> {
    foreach ($x as $item) { yield (int)$item; }
}

function exercise(mixed &$m, dynamic &$d, bool $fail): void {
    $ma = duplicate($m);
    $da = duplicate($d);
    $ma["x"] = 7;
    $da["x"] = 9;
    duplicate($ma);
    duplicate($da);
    $m = duplicate($m);
    $d = duplicate($d);
    if ($fail) { throw new Exception("rollback"); }
    echo (int)$ma["x"], (int)$da["x"];
}

$mode = cli_argc() - 1;
$b mixed = 13;
$y dynamic = 64;
$minus int8 = -1;
$high uint32 = 4294967295;
$one byte = 1;
if ($mode === 1) { echo $b << $minus; }
if ($mode === 2) { echo $one >> $y; }
if ($mode === 3) { echo first() << second(); }
if ($mode === 4) { echo $y >> $high; }
if ($mode === 5) {
    $old mixed = "owned value beyond inline storage";
    try { $old = choose($old, $b, 0); }
    finally { echo (string)$old; }
}
if ($mode === 6) { $y = ["key" => "heap-backed owned value"]; choose($y, $y, 0); }
echo $b << right_count($b), (int)$b, ":";
$y = 40;
echo $one << $y, ":";
$m mixed = ["x" => 1];
$d dynamic = ["x" => 2];
try { exercise($m, $d, true); }
catch (Exception $error) { echo (int)$m["x"], (int)$d["x"]; }
exercise($m, $d, false);
echo (int)$m["x"], (int)$d["x"], ":";
$s mixed = "ab\0c";
$t dynamic = "ab\0d";
echo $s . "!", "?" . $t, $s < "ab\0d", "ab\0c" < $t;
$m["y"] = 3;
$d["y"] = 4;
foreach (partial($m) as $i) { echo $i; break; }
foreach (complete($d) as $j) { echo $j; }
return 0;
'''


def check_delivery(client):
    out, _, _ = client.build('direct', '''
function duplicate<T>(T $x): T where T: Copyable { return $x; }
$x mixed = 1;
$y dynamic = 2;
$a = duplicate($x);
$b = duplicate($y);
echo (int)$a, (int)$b, $a & $x, $b << $y;
return 0;
''')
    assert observe(out / 'bin/program') == (0, b'1218', b'')
    gen = out / 'gen'
    llvm = client.target == 'llvm'
    text = '\n'.join(path.read_text() for path in gen.rglob('*.ll' if llvm else '*.cpp'))
    for symbol in ('boxed_bit_and_mixed_mixed', 'boxed_shift_left_dynamic_dynamic'):
        expected = '@scpp_' + symbol + '(' if llvm else 'scpp::' + symbol + '_value('
        assert expected in text, (out, expected)
    if llvm:
        assert text.count('define void @scpp_g_duplicate(') == 1, out
        assert '%generic.out.' not in text and '_box_null(' not in text, out
        assert not list(gen.rglob('runtime_bindings.cpp')), out


def verify(exe):
    shift = b'shift_count_out_of_range\n'
    expected = [(0, b'R520:1099511627776:197919:ab\0c!?ab\0dtruetrue194', b''),
                (1, b'', shift), (1, b'', shift), (1, b'LR', b'boxed_scalar_kind\n'),
                (1, b'', shift), (1, b"owned value beyond inline storage", b"division_by_zero\n"),
                (1, b"", b"division_by_zero\n")]
    for count, result in enumerate(expected):
        actual = observe(exe, *(['x'] * count), host_exception=count != 0)
        assert actual == result, (exe, count, actual, result)


if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='box-delivery-', dir=root))
    source, expected = peers()
    for client, sanitized in clients(root, work):
        check_delivery(client)
        for label, code in [('peers', source), ('delivery', DELIVERY)]:
            out, _, paths = client.build(label, code, modules=['numeric'])
            if label == 'delivery':
                implementations(out, 'boxed_delivery')
            executables = [out / 'bin/program']
            if sanitized:
                executables.append(client.instrument(out, paths, sanitized))
            for program in executables:
                if label == 'peers':
                    result = observe(program)
                    assert result == (0, expected, b''), (program, result, expected)
                else:
                    verify(program)
            print(client.name, label, 'passed', flush=True)
