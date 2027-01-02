"""Typed adapter argument order, exact references and omitted defaults."""
from pathlib import Path
import sys

from support import reject_case, run_case


REFERENCES = """
#[Specialize]
function adjust<T>(T &$x, const T &$alias):T where T:Integer {
    $x=$x+$x;
    return $alias;
}
function update<T>(T &$x):T where T:Integer {return adjust<T>(alias:$x,x:$x);}
function forward<T>(T &$x):T where T:Integer {return update<T>($x);}
"""

ORDER = """
function mark<T>(T $x,int $n):T where T:Integer {echo $n;return $x+(T)$n;}
#[Specialize]
function difference<T>(T $a,T $b,int $offset=3,bool $add=true):T where T:Integer {
    $d=$a-$b;
    return $add ? $d+(T)$offset : $d;
}
function compute<T>(T $x):T where T:Integer {
    return difference<T>(b:mark<T>($x,1),a:mark<T>($x,2));
}
"""


def verify(sdk):
    # The readonly input is an alias, so a detached copy would return the old value.
    inputs = """
    $a uint8=130; $b int=130;
    echo forward<uint8>($a), "|", $a, "|", forward<int>($b), "|", $b;
    """
    ir = run_case(sdk, REFERENCES + inputs, '4|4|260|260')
    if 'call { i64, i64 } %adapter0(ptr %p0, ptr %p0)' not in ir:
        raise AssertionError('The adapter must receive the same borrowed input twice')
    reject_case(sdk, REFERENCES + inputs.replace('uint8', 'uint16'),
                'Incompatible specialized reference layout for adjust: uint16')
    calls = 'echo compute<uint8>(10), "|", compute<uint16>(10);'
    run_case(sdk, ORDER + calls, '124|124')
    explicit = ORDER.replace('b:mark', 'add:false,b:mark')
    run_case(sdk, explicit + calls, '121|121')
    print('Exact adapter aliases, reordered effects and defaults passed')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
