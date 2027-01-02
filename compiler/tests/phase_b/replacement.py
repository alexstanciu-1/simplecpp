"""B07.G direct field controls alongside generic_operations/replacement.py's three helper modes."""
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import compile_case, verified_units


SOURCE = """
class Session {
    public Item $current;
    public function __construct() { $this->current=new Item(); }
}
class Item {
    public int $n=1;
    public ?Session $owner=null;
    public function __destruct() {
        $s=$this->owner;
        if ($s!==null) {
            echo "D",$s->current->n;
            $s->current=new Item();
            $s->current->n=9;
        }
        echo "R",$this->n;
    }
}
function produce(int $divisor):Item {
    $incoming=new Item();
    $incoming->n=2;
    echo "P";
    $check=1/$divisor;
    return $incoming;
}
$s=new Session();
$s->current->owner=$s;
if (cli_argc()>1) {
    try { $s->current=produce(0); }
    finally {
        echo "F",$s->current->n;
        $s->current->owner=null;
    }
} else {
    $saved=($s->current=produce(1));
    echo "S",$saved->n,"C",$s->current->n;
}
"""


def verify(sdk: Path) -> None:
    with TemporaryDirectory(prefix='replacement-') as tmp:
        folder = Path(tmp)
        compile_case(folder, sdk, SOURCE)
        verified_units(folder / '.scpp/debug/compiler/generated')
        exe = folder / 'build/debug' / folder.name
        for args, expected in (
            ([], (0, b'PD2R1S2C9R2R9', b'')),
            (['fail'], (1, b'PR2F1R1', b'division_by_zero\n')),
        ):
            result = subprocess.run([exe, *args], capture_output=True, timeout=5)
            if (result.returncode, result.stdout, result.stderr) != expected:
                raise AssertionError((expected, result))
        print('Reentrant field assignment and failed producer preserved both release traces.')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
