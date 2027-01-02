"""Verify direct PHS output over every active Integer, with one shared implementation."""
from pathlib import Path
import sys

from integer_carriers import providers
from support import run_case, reject_case


def verify(sdk):
    source = 'function show<T>(T $x):void where T:Integer {$w int=$x;echo $x,":",$x+$x,":",$w,"|";}\n'
    expected = []
    for name, info in providers(sdk).items():
        value = -7 if info['signed'] else (1 << info['bits']) - 1
        twice = value * 2 if value < 0 else value - 1
        source += f'show<{name}>({value});\n'
        expected.append(f'{value}:{twice}:{value}|')
    ir = run_case(sdk, source, ''.join(expected))
    if ir.count('define i64 @fn_g.show(') != 1 or '_generic_internal_4_show_' in ir:
        raise AssertionError('Expected one shared output implementation')
    reject_case(sdk, 'function show<T>(T $x):void where T:Element {echo $x;}',
                'Echo requires a printable scalar or Stringable value')
    print('Integer output', ''.join(expected))


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
