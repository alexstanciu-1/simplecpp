"""Compare callback environments and nested callable publication in ordinary and shared PHS bodies."""
import argparse
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


OWNER = """
class Owner {
    public int $n=3;
    public function accepts(int $x):bool {return $x>$this->n;}
    public function __destruct() {echo "D",$this->n;}
}
"""
APPLY = 'function apply(int $n,function<int(int)> $op):int {return $op($n);} '
CASES = (
    *comparisons('callbacks', '', [
        Probe('local', '$f=fn(int $x):int=>$x+1; return $f((int)$z);', '3'),
        Probe('scalar', '$base=3; $f=fn(int $x):int=>$x+$base; $base=9; return $f((int)$z);', '5'),
        Probe('reference', '''
            $n=3;
            $f=function(int $x) use (&$n):int {$n+=$x; return $n;};
            $result=$f((int)$z);
            return 10*$result+$n;
        ''', '55'),
        Probe('inline_reference', '''
            $a vector<int>=[2,4];
            $n=0;
            $b=collection_map($a,function(int $x) use (&$n):int {$n++; return $x+$n;});
            return 100*$n+10*$b[0]+$b[1];
        ''', '236'),
        Probe('nested', '''
            $base=3;
            $outer=function(int $x) use ($base):int {
                $inner=fn(int $y):int=>$base+$y;
                return $inner($x);
            };
            return $outer((int)$z);
        ''', '5'),
    ]),
    *comparisons('callbacks', 'function plus(int $n):int {return $n+1;} ', [
        Probe('parameter', '$f=fn(int $y):int=>$y+1; return $f($cb($z));', '4'),
    ], parameters='T $z,callback<int,T> $cb', main='echo probe<int>(2,plus(...));'),
    *comparisons('callbacks', APPLY, [
        Probe('inline_scalar', '$base=3; return apply((int)$z,fn($x)=>$x+$base);', '5'),
        Probe('later', '$base=3; return apply(op:fn($x)=>$x+$base,n:++$base);', '7'),
        Probe('escape', '$n=3; return apply(2,function(int $x) use (&$n):int {return $x+$n;});', '',
              source_error='cannot erase a borrowed environment'),
    ]),
    *comparisons('callbacks', '', [
        Probe('throw', '''
            $n=3;
            $f=function(int $x) use (&$n):int {$n+=$x; echo $n; throw new Exception("stop");};
            return $f((int)$z);
        ''', '5stop'),
    ], main='try {echo probe<int>(2);} catch(Exception $e) {echo $e->get_message();}'),
    *comparisons('callbacks', OWNER + APPLY, [
        Probe('inline_owner', '$box=new Owner(); return apply((int)$z,fn($x)=>$x+$box->n);', 'D35'),
    ]),
    *comparisons('callbacks', OWNER, [
        Probe('owner', '''
            $box=new Owner();
            $f=fn(int $x):int=>$x+$box->n;
            $box->n=5;
            return $f((int)$z);
        ''', 'D57'),
        Probe('predicate', '''
            $box=new Owner();
            $a vector<int>=[2,4,6];
            $kept=collection_filter($a,fn($x)=>$box->accepts($x));
            return 10*$kept[0]+$kept[1];
        ''', 'D346'),
    ]),
)


def check_nested(folder):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = (generated / manifest['sources'][manifest['entry']]).read_text()
    lambdas = re.findall(r'^define [^@\n]+@(fn_Q_lambda_\w+)\(', ir, re.M)
    if len(lambdas) != 2 or len(set(lambdas)) != 2:
        raise AssertionError(f'Expected one outer and one inner callable, got {lambdas}')


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-callbacks-') as tmp:
            check(Path(tmp), sdk, case)
            if case.name == 'nested':
                check_nested(Path(tmp))


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
