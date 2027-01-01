"""Compare lifetime and stored state of concrete PHS locals inside shared and ordinary bodies."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


# The first call returns before the second local is reached. The second call
# observes both values and must retire them in reverse acquisition order.
TRACKED = """
struct Slot {
    public int $n=3;
    public string $text="original managed string longer than inline storage";
    public function __destruct() {echo "[",$this->n,":",$this->text,"]";}
}
"""
OWNER = """
class Owner {
    public int $n=4;
    public function __destruct() {echo "D",$this->n;}
}
"""
ORIGINAL = '[3:original managed string longer than inline storage]'
CASES = (
    *comparisons('locals', '', [
        Probe('scalar', '$a=3; $b=$a; $a=7; return 10*$a+$b;', '73'),
        Probe('float', '$x=2.5; return (int)$x;', '2'),
        Probe('nullable', '$x ?int=0; $y ?int=null; return 10*($x ?? 3)+($y ?? 7);', '7'),
    ]),
    *comparisons('locals', 'struct Slot {public int $n=3;} ', [
        Probe('default', '$a Slot; return $a->n;', '3'),
        Probe('copy', '$a Slot; $b=$a; $b->n=7; return 10*$a->n+$b->n;', '37'),
    ]),
    *comparisons('locals', TRACKED, [
        Probe('managed', '''
            $a Slot;
            if ($z>1) {return $a->n;}
            $b=$a;
            $b->n=7;
            $b->text="replaced";
            return 10*$a->n+$b->n;
        ''', ORIGINAL + '3|[7:replaced]' + ORIGINAL + '37'),
    ], main='echo probe<int>(2),"|",probe<int>(1);'),
    # Only the first owner exists on failure. Cleanup precedes the caller's
    # handler, and the failed call must leave the previous result untouched.
    *comparisons('locals', TRACKED, [
        Probe('failure', '''
            $a Slot;
            if ($z<1) {throw new Exception("stop");}
            $b Slot;
            return $b->n;
        ''', ORIGINAL + 'stop|9'),
    ], main='''$result=9;
        try {$result=probe<int>(0);}
        catch(Exception $e) {echo $e->get_message(),"|",$result;}'''),
    *comparisons('locals', OWNER, [
        Probe('owner', '$a=new Owner(); $b=$a; $b->n=7; return $a->n;', 'D77'),
    ]),
)


def verify(sdk, selected):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-locals-') as tmp:
            check(Path(tmp), sdk, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case)
