"""BP02 inference, carrier composition and source permissions on a numeric Runtime 2 SDK."""
from pathlib import Path
import sys

from support import reject_case, run_case


def verify(sdk, wrapper):
    family = 'result' if wrapper.startswith('result') else 'nullable'
    helper = f'function wrap<T>(T $x):{wrapper} where T:Integer {{ return $x; }}'
    relay = f'function forward<U>(U $x):{wrapper.replace("T", "U")} where U:Integer {{ return wrap($x); }}'
    # A bare first argument infers T. A carrier argument supplies its own type, never its payload.
    source = f'#[Specialize]\n{helper}\n#[Specialize]\n{relay}\n$v=forward(0); $n int=$v; echo $n;'
    run_case(sdk, source, '0')
    reject_case(sdk, helper + '$v=wrap(null);', 'A null argument requires an explicit type argument')
    reject_case(sdk, helper + '$v=wrap("bad");', 'Generic argument must satisfy Integer: string')
    reject_case(sdk, helper + '$v=wrap<?int>(0);', 'Generic argument must satisfy Integer: nullable<int64>')
    reject_case(sdk, helper.replace('Integer', 'Element').replace('return $x;', 'return $x+1;'),
                'Unsupported binary operands or operator')
    reject_case(sdk, helper + 'function insufficient<U>(U $x):void where U:Element { $v=wrap($x); }',
                'Generic argument must satisfy Integer: U')
    reject_case(sdk, helper + f'function read<U>(U $x):void where U:Integer {{ $v {wrapper.replace("T", "U")}=$x; $n=wrap($v); }}',
                f'Generic argument must satisfy Integer: {family}<U>')
    print(family, 'inference and capability checks passed', flush=True)


def composition(sdk):
    for form in ('nullable<?T>', 'nullable<result<T>>', 'result<result<T>>'):
        source = f'function invalid<T>(T $x):{form} where T:Integer {{return $x;}}'
        reason = 'nullable cannot wrap' if form.startswith('nullable') else 'a result cannot wrap another result'
        reject_case(sdk, source, reason)
    reject_case(sdk, 'function read<T>(?T $x):int where T:Integer {return 2;} echo read(1);',
                'Generic function requires an explicit type argument: read')
    reject_case(sdk, 'function read<T>(result<T> $x):int where T:Integer {return 2;}', 'Result parameters are unavailable')
    print('nested carriers and input restrictions passed', flush=True)


if __name__ == '__main__':
    sdk = Path(sys.argv[1]).resolve()
    for wrapper in ('?T', 'result<T>'):
        verify(sdk, wrapper)
    composition(sdk)
