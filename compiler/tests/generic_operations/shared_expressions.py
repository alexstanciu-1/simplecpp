"""Compare selected arms, retained effects and text output in shared and ordinary PHS bodies."""
import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import definitions, verify_ir
from writable_inline_paths import llvm


# Both inputs reach one safe arm. Evaluating a skipped arm would divide by zero.
SELECTORS = {
    'ternary': '$z>0 ? 12/(int)$z : 7',
    'match': 'match((int)$z) {2=>12/(int)$z, 0=>7, default=>1/$zero}',
}


def probes():
    for name, expression in SELECTORS.items():
        setup = '$zero=0; ' if name == 'match' else ''
        yield Probe(name, setup + f'return {expression};', '6|7')
        yield Probe('saved_' + name, setup + f'$saved={expression}; return $saved;', '6|7')
    yield Probe('elvis', 'return (int)$z ?: 7;', '2|7')
    yield Probe('presence', '$a vector<int>=[2];return isset($a[(int)$z]) ? 2 : 3;', '3|2')
    yield Probe('branch', 'if ($z>0) {return 12/(int)$z;} return 7;', '6|7')
    # A true left operand reaches only the first increment. A false one reaches
    # only the second. Separate counters expose both duplicate and missing effects.
    yield Probe('logical', '''
        $a=0; $b=0;
        if ($z && ++$a) {$a+=2;}
        if ($z || ++$b) {$b+=3;}
        return 10*$a+$b;
    ''', '33|4')
    yield Probe('skipped_trap', '''
        $zero=0;
        if ($z>2 && 1/$zero>0) {return 1;}
        if ($z<3 || 1/$zero>0) {return 5;}
        return 6;
    ''', '5|5')
    yield Probe('text', '''
        $text="a managed string beyond inline capacity";
        $saved=$text;
        $text.="!";
        echo $saved,":",$text."?";
        return (int)$z;
    ''', 'a managed string beyond inline capacity:a managed string beyond inline capacity!?2'
         '|a managed string beyond inline capacity:a managed string beyond inline capacity!?0')


# Exercise the same call site before and at the failure boundary. The prefix
# proves that the earlier calls and their output completed before the trap.
FAILURES = {
    'narrow': b'integer_cast_out_of_range\n',
    'reached_trap': b'division_by_zero\n',
}
CASES = (
    *comparisons('expressions', '', probes(), main='echo probe<int>(2),"|",probe<int>(0);'),
    *comparisons('expressions', '', [
        Probe('narrow', 'return (int)(byte)(int)$z;', '0|255|'),
        Probe('reached_trap', 'if ($z && 1/((int)$z-256)>0) {return 1;} return 0;', '0|0|'),
    ], main='echo probe<int>(0),"|",probe<int>(255),"|",probe<int>(256);'),
)


def verify(sdk, selected):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-expressions-') as tmp:
            folder = Path(tmp)
            error = FAILURES.get(case.name, b'')
            llvm(folder, sdk, case.source, (1 if error else 8, case.output.encode(), error))
            verify_ir(folder)
            definitions(folder, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case)
