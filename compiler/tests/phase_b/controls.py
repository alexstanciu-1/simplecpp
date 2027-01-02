"""B00 positive and negative controls for forwarded arithmetic and hash keys."""
from pathlib import Path
import sys

from support import reject_case, run_case


FORWARD = """
function twice<T>(T $x):T where T:Integer {return $x+$x;}
function relay<T>(T $x):T where T:Integer {return twice<T>($x);}
echo (int)relay<uint8>((uint8)130),"|",(int)relay<uint16>((uint16)130);
"""
INVALID_KEY = """
function lookup<K>(const hash<int,K> &$table,K $key):int where K:Element {
    return $table[$key];
}
$table hash<int,string>=["key"=>42];
echo lookup<string>($table,"key");
"""


def main(sdk: Path) -> None:
    reject_case(sdk, "function add<T,U>(T $x,U $y):int where T:Integer,U:Integer {return $x+$y;}",
                "Unsupported binary operands")
    reject_case(sdk, INVALID_KEY, 'must satisfy HashKey: K (missing hash key policy)')
    ir = run_case(sdk, FORWARD, '4|260')
    for name in ('twice', 'relay'):
        if ir.count(f'define i64 @fn_g.{name}(') != 1:
            raise AssertionError(f'Expected one shared definition for {name}')
    print('Shared relay executed 4|260. Element-only hash key rejected by check and build.')


if __name__ == '__main__':
    main(Path(sys.argv[1]))
