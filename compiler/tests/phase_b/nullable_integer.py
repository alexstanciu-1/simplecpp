"""One shared Integer body must preserve active payloads across every supported nullable width."""
from pathlib import Path
import sys

from support import run_case


OPERATIONS = """
function maybe<T>(T $x,bool $ok):?T where T:Integer {
    if (!$ok) return null;
    $value ?T=$x;
    return $value;
}
function identity<T>(?T $x):?T where T:Integer {return $x;}
function relay<U>(U $x,bool $ok):?U where U:Integer {return identity<U>(maybe<U>($x,$ok));}
function read<T>(?T $x,T $fallback):T where T:Integer {
    if (!isset($x)) return $fallback;
    $v T=$x;
    return $v;
}
"""
WIDTHS = {
    'int8': -128, 'uint8': 255, 'int16': -32768, 'uint16': 65535,
    'int32': -2147483648, 'uint32': 4294967295, 'int': -10000000000,
}


def verify(sdk):
    source = OPERATIONS
    expected = ''
    for word, limit in WIDTHS.items():
        source += f"""
$yes_{word}=relay<{word}>(({word})({limit}),true);
$zero_{word}=maybe<{word}>(({word})0,true);
$none_{word}=relay<{word}>(({word})1,false);
echo (int)read<{word}>($yes_{word},({word})7),"|";
echo (int)read<{word}>($zero_{word},({word})7),"|";
echo (int)read<{word}>($none_{word},({word})7),"|";
"""
        expected += f'{limit}|0|7|'
    ir = run_case(sdk, source, expected)
    for name in ('maybe', 'identity', 'relay', 'read'):
        if ir.count(f'@fn_g.{name}(') < 2 or f'_generic_internal_{len(name)}_{name}_' in ir:
            raise AssertionError(name)
    print(expected)


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
