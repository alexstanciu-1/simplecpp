"""Managed arguments, receiver dispatch and failure before shared result publication."""
from pathlib import Path
import sys

from support import run_case


SOURCE = """
#[Specialize]
function tagged<T>(T $x, string $tag): T where T: Integer {
    echo $tag;
    if ($x == (T)7) throw new Exception("stop");
    return $x + $x;
}
function calculate<T>(T $x, string $s): T where T: Integer { return tagged<T>($x, $s); }
function relay<U>(U $x, string $s): U where U: Integer { return calculate<U>($x, $s); }
data struct Box<T> where T: Integer {
    public T $value;
    public function grow(): T { return tagged<T>($this->value, "G"); }
}
$a Box<uint8> = {value:130};
$b Box<uint16> = {value:130};
echo $a->grow(), "|", $b->grow(), "|", $a->grow(), "|";
echo relay<uint8>(130, "this tag exceeds inline text storage"), "|";
$v uint8 = 9;
try { $v = relay<uint8>(7, "throw after acquiring the managed value"); }
catch (Exception $e) { echo $e->get_message(), $v; }
"""


def main(sdk: Path):
    ir = run_case(sdk, SOURCE, 'G4|G260|G4|this tag exceeds inline text storage4|throw after acquiring the managed valuestop9')
    bodies = [line for line in ir.splitlines() if line.startswith('define ')]
    for symbol, count in (('@fn_g.calculate(', 1), ('@fn_g.relay(', 1), ('_Box_member_4_grow(', 1),
                          ('_generic_internal_6_tagged_', 2)):
        if sum(symbol in line for line in bodies) != count:
            raise AssertionError(('Wrong number of definitions', symbol, count))


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
