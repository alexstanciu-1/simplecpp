"""One shared owner per source declaration, even across permuted and repeated adapter demands."""
from pathlib import Path
import sys

from support import run_case


SOURCE = """
#[Specialize]
function twice<A,B>(A $unused,B $x):B where A:Integer,B:Integer {return $x+$x;}
function calculate<T,V>(T $x,V $y):T where T:Integer,V:Integer {return twice<V,T>($y,$x);}
function relay<U,V>(U $y,V $x):V where U:Integer,V:Integer {return calculate<V,U>($x,$y);}
echo relay<uint8,uint16>(12,130), "|", relay<uint16,uint8>(12,130), "|", relay<uint16,uint8>(12,129);
"""


def verify(sdk):
    ir = run_case(sdk, SOURCE, '260|4|2')
    definitions = [line for line in ir.splitlines() if line.startswith('define ')]
    for name in ('calculate', 'relay'):
        owners = [line for line in definitions if f'@fn_g.{name}(' in line]
        if len(owners) != 1 or 'ptr %adapter0' not in owners[0] or 'ptr %adapter1' in owners[0]:
            raise AssertionError(('Wrong shared owner or adapter count', name, owners))
        if any(f'_generic_internal_{len(name)}_{name}_' in line for line in definitions):
            raise AssertionError(('Unexpected caller specialization', name))
    concrete = [line for line in definitions if '_generic_internal_5_twice_' in line]
    if len(concrete) != 2 or '@fn_g.twice(' in ir:
        raise AssertionError(('Wrong specialized target count', concrete))
    if ir.count('call { i64, i64 } %adapter0(') != 1:
        raise AssertionError('The relay must forward the pointer to the one invoking body')
    print('Reordered and repeated typed targets passed')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
