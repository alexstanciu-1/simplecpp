"""Checked Integer carriers crossing shared calls and local extraction."""
from pathlib import Path
import sys

from support import reject_case, run_case


SOURCE = """
function collect<T>(T $x, bool $ok): result<T> where T: Integer {
    if (!$ok) return new Exception("bad");
    return $x;
}
function relay<U>(U $x, bool $ok): result<U> where U: Integer {
    return collect<U>($x, $ok);
}
function read_value<T>(T $x, bool $ok): T where T: Integer {
    $local result<T> = relay<T>($x, $ok);
    if (!is_success($local)) return $x;
    $result T = $local;
    return $result;
}
function cast_value<T>(T $x): T where T: Integer {
    $local result<T> = $x;
    return (T)$local;
}
function narrow<T>(int $x): result<T> where T: Integer {
    return $x;
}
function publish<T>(T &$held, T $x): void where T: Integer {
    take($held, $err, $done) = collect<T>($x, true);
}
function fresh<T>(T $x): T where T: Integer {
    take($held, $err, $done) = collect<T>($x, true);
    if (!$done) return $x;
    return $held;
}
$first int8 = relay<int8>(-123, true);
$second uint32 = relay<uint32>(4294967295, true);
$third int16 = relay<int16>(-32000, true);
echo $first, "|", $second, "|", $third, "|";
echo read_value<int16>(-13, true), "|", read_value<uint32>(4294967295, false), "|";
echo cast_value<int8>(-15), "|", cast_value<uint32>(4294967295), "|";
$held int8 = 7;
take($held, $err, $done) = relay<int8>(-11, false);
if ($done) return 1;
echo $err->get_message(), $held;
publish<int8>($held, -11);
$narrow int8 = narrow<int8>(-9);
echo "|", $held, "|", fresh<int16>(-31000), "|", $narrow;
"""


def main(sdk: Path):
    ir = run_case(sdk, SOURCE, '-123|4294967295|-32000|-13|4294967295|-15|4294967295|bad7|-11|-31000|-9')
    for body in ('return 200;', '$local result<T> = 200; return $local;'):
        source = f'function number<T>(): result<T> where T: Integer {{ {body} }} $v = number<int8>();'
        reject_case(sdk, source, 'Conversion is outside int8 range (constant 200 for T)')
    for name in ('collect', 'relay'):
        if ir.count(f'define {{ i64, i64 }} @fn_g.{name}(') != 1:
            raise AssertionError(('Expected one shared checked body', name))


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
