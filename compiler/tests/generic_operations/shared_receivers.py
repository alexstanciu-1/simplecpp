"""Check indexed calls through a borrowed vector in ordinary and shared PHS bodies."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


MODEL = """
struct Slot {
    public int $n=3;
    public function add(int $by):int {$this->n+=$by; return $this->n+10;}
    public function fail():void {$this->n=9; throw new Exception("stop");}
}
function add(int &$n,int $by):int {$n+=$by; return $n+20;}
function fail(int &$n):void {$n=7; throw new Exception("stop");}
function clearRows(vector<Slot> &$a):int {$a=[]; return 2;}
function &expose(int &$n):int {return $n;}
"""
PARAMETERS = 'T $z,vector<Slot> &$a'
SETUP = '$x Slot; $y Slot; $y->n=6; $a vector<Slot>=[$x,$y]; '
STATE = 'echo "|",$a[0]->n,":",$a[1]->n,":",$x->n,":",$y->n;'
MAIN = SETUP + 'echo probe<int>(2,$a);' + STATE
CATCH = SETUP + 'try {echo probe<int>(2,$a);} catch(Exception $e) {echo "caught";}' + STATE
ALIASES = """
class Session {public static ?self $current=null; public vector<Slot> $rows;}
struct Slot {
    public int $n=3;
    public function reset():int {$other=Session::$current ?? new Session(); $other->rows=[]; return $this->n;}
}
function reset(int &$n):int {$other=Session::$current ?? new Session(); $other->rows=[]; return $n;}
"""
CASES = (
    *comparisons('receivers', ALIASES, [
        Probe('alias_method', 'return $a[0]->reset();', '',
              source_error='Cannot prove the selected element survives the call to reset()'),
        Probe('alias_reference', 'return reset($a[0]->n);', '',
              source_error='Cannot prove the selected element survives the call to reset()'),
    ], parameters=PARAMETERS, main='$s=new Session(); Session::$current=$s; $x Slot; $s->rows[]=$x; '
                                  'echo probe<int>(2,$s->rows);'),
    *comparisons('receivers', MODEL, [
        # Selector and later argument each increment once. The result differs from the stored field.
        Probe('method', '$i=0; return $a[$i++]->add(++$i);', '15|5:6:3:6'),
        Probe('reference', '$i=0; return add($a[$i++]->n,++$i);', '25|5:6:3:6'),
        Probe('later_method', 'return $a[0]->add(clearRows($a));', '',
              source_error='Cannot prove the indexed method receiver survives the call'),
        Probe('later_reference', 'return add($a[0]->n,clearRows($a));', '',
              source_error='Cannot prove the projected reference survives the call'),
        Probe('escape', '$escaped =& expose($a[0]->n); return $escaped;', '',
              source_error='Reference argument requires stable variable storage'),
    ], parameters=PARAMETERS, main=MAIN),
    *comparisons('receivers', MODEL, [
        Probe('throw_method', '$a[0]->fail(); return 0;', 'caught|9:6:3:6'),
        Probe('throw_reference', 'fail($a[0]->n); return 0;', 'caught|7:6:3:6'),
    ], parameters=PARAMETERS, main=CATCH),
    *comparisons('receivers', MODEL, [
        Probe('readonly_method', 'return $a[0]->add(2);', '',
              source_error='Indexed method receiver requires stable collection storage'),
        Probe('readonly_reference', 'return add($a[0]->n,2);', '',
              source_error='Reference argument requires stable variable storage'),
    ], parameters='T $z,const vector<Slot> &$a', main=MAIN),
)


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-receivers-') as tmp:
            check(Path(tmp), sdk, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
