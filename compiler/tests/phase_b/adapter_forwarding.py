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


# Both targets and both binders share the same width. Only identity and position distinguish them.
IDENTITIES = """
#[Specialize]
function twice<T>(T $x):T where T:Integer {return $x+$x;}
#[Specialize]
function once<T>(T $x):T where T:Integer {return $x;}
function combine<A,B>(A $a,B $b):A where A:Integer,B:Integer {
    $left=twice<A>($a);
    $right=twice<B>($b);
    echo (int)$right, ":";
    return $left+once<A>($a);
}
function relay<U,V>(V $b,U $a):U where U:Integer,V:Integer {return combine<U,V>($a,$b);}
echo relay<uint8,int8>(80,90),"|",relay<int8,uint8>(80,90);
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
    signed = run_case(sdk, IDENTITIES, '-96:14|160:14')
    definitions = [line for line in signed.splitlines() if line.startswith('define ')]
    for target in ('_generic_internal_5_twice_', '_generic_internal_4_once_'):
        if sum(target in line for line in definitions) != 2:
            raise AssertionError(('Wrong number of equal-width targets', target))
    for index in range(3):
        if signed.count(f'call {{ i64, i64 }} %adapter{index}(') != 1:
            raise AssertionError(('Incorrect repeated or equal-width adapter', index))
    print('Reordered and repeated typed targets passed')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
