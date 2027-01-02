"""One shared Element caller with direct string delivery and compact signed and unsigned bridges."""
from pathlib import Path
import sys

from support import run_case


SOURCE = """
#[Specialize]
function copy_one<T>(T $x): T where T: Element { return $x; }
function relay<U>(U $x): U where U: Element { return copy_one<U>($x); }
#[Specialize]
function refuse<T>(T $x): T where T: Element { throw new Exception("stop"); }
function reject_one<U>(U $x): U where U: Element { return refuse<U>($x); }
echo relay<string>("managed payload larger than inline"), "|", relay<uint8>(255), "|",
    relay<int16>(-31014), "|", relay<uint32>(4294967295), "|", relay<int>(-1234), "|";
$s = "prior";
try { $s = reject_one<string>("a managed string exceeding inline capacity"); }
catch (Exception $e) { echo $e->get_message(), $s; }
$v int16 = -9;
try { $v = reject_one<int16>(-123); }
catch (Exception $e) { echo $e->get_message(), $v; }
"""


def main(sdk: Path):
    ir = run_case(sdk, SOURCE, 'managed payload larger than inline|255|-31014|4294967295|-1234|stoppriorstop-9')
    bodies = [line for line in ir.splitlines() if line.startswith('define ')]
    for symbol, count in (('@fn_g.relay(', 1), ('@fn_g.reject_one(', 1), ('@element.adapter.', 5)):
        if sum(symbol in line for line in bodies) != count:
            raise AssertionError(('Wrong number of definitions', symbol, count))


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
