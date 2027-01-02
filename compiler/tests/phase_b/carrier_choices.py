"""A lazy arm alone can require the payload range and its conversion descriptor."""
from pathlib import Path
import sys
from support import run_case, reject_case


SOURCE = """
function maybe<T>(int $x,bool $ok):?T where T:Integer {return $ok?$x:null;}
function checked<T>(int $x,bool $ok):result<T> where T:Integer {return $ok?$x:new Exception("bad");}
function read_optional<T>(?T $x):int where T:Integer {return (int)$x;}
function read_checked<T>(T $x):int where T:Integer {$local result<T>=$x; return (int)$local;}
$one=maybe<int16>(200,true);
$two=checked<int16>(200,true);
if (isset(maybe<int8>(200,false)) || is_success(checked<int8>(200,false))) return 1;
echo read_optional<int16>($one),"|",read_checked<int16>((int16)$two);
"""


def verify(sdk):
    run_case(sdk, SOURCE, '200|200')
    for wrapper, other in [('?T', 'null'), ('result<T>', 'new Exception("bad")')]:
        reject_case(sdk, f"""
function invalid<T>(bool $ok):{wrapper} where T:Integer {{return $ok?200:{other};}}
$value=invalid<int8>(false);
""", 'Conversion is outside int8 range (constant 200 for T)')
    print('Nullable and checked arm conversions, inactive alternatives and constant ranges passed')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
