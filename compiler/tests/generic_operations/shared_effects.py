"""Compare exceptional exits and cleanup across ordinary and shared PHS bodies."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


GUARD = """
struct Guard {
    public int $id;
    public function __construct(int $id) {$this->id=$id;}
    public function __destruct() {echo "D",$this->id;}
}
"""
PAIR = """
class Child {
    public int $id;
    public function __construct(int $id) {$this->id=$id;}
    public function __destruct() {echo "D",$this->id;}
}
class Pair {
    public Child $first;
    public Child $second;
    public function __construct(int $n) {
        $this->first=new Child(1);
        if ($n<0) {throw new Exception("first");}
        $this->second=new Child(2);
        if ($n<1) {throw new Exception("incomplete");}
    }
    public function __destruct() {echo "P";}
}
"""
CATCH = '''$result=9;
try {$result=probe<int>(2);}
catch (Exception $e) {echo $e->get_message(),"|",$result;}
'''
CASES = (
    *comparisons('effects', '', [
        Probe('catch', 'try {throw new Exception("x");} catch(Exception $e) {return 5;}', '5'),
        Probe('finally', '''
            $n=(int)$z;
            try {return ++$n;} finally {$n+=5; echo "F",$n;}
        ''', 'F83'),
        Probe('unknown', 'try {return absent();} finally {echo "F";}', '',
              source_error='Unknown function: absent'),
        Probe('suspend', 'await async_sleep_ms(1); return 5;', '',
              source_error='Async timer requires an async function'),
    ]),
    *comparisons('effects', '', [
        Probe('message', '$prefix="dynamic"; throw new Exception($prefix." message");', 'dynamic message|9'),
        Probe('rethrow', '''
            try {throw new Exception("original");}
            catch (Exception $e) {echo "C"; throw $e;}
            finally {echo "F";}
        ''', 'CForiginal|9'),
        Probe('replacement', 'try {return 5;} finally {throw new Exception("replace");}', 'replace|9'),
    ], main=CATCH),
    *comparisons('effects', GUARD, [
        Probe('reverse', '$a Guard(1); $b Guard((int)$z); return $b->id;', 'D2D12'),
        Probe('nested', '''
            $a Guard(1);
            try {
                $b Guard(2);
                try {$c Guard(3); return (int)$z;} finally {echo "I";}
            } finally {echo "O";}
        ''', 'D3ID2OD12'),
        Probe('unwind', '''
            $a Guard(1);
            try {$b Guard(2); throw new Exception("x");}
            catch (Exception $e) {echo "C"; return (int)$z;}
            finally {echo "F";}
        ''', 'D2CFD12'),
    ]),
    # A failed constructor retires its initialized fields without running the
    # enclosing destructor. A completed instance first runs its own destructor.
    *comparisons('effects', PAIR, [
        Probe('constructor', '$pair=new Pair((int)$z); return $pair->second->id;',
              'D1first|D2D1incomplete|PD2D12'),
    ], main='''
        try {echo probe<int>(-1);} catch(Exception $e) {echo $e->get_message(),"|";}
        try {echo probe<int>(0);} catch(Exception $e) {echo $e->get_message(),"|";}
        echo probe<int>(2);'''),
)


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-effects-') as tmp:
            check(Path(tmp), sdk, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
