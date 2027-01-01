"""Check argument order, conversion, cleanup and callee selection inside shared PHS bodies."""
import argparse
from dataclasses import replace
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


HELPERS = """
function two():int {return 2;}
function step(int $n):int {return $n+1;}
function digits(int $first,int $middle=4,int $last=5):int {
    return 100*$first+10*$middle+$last;
}
function identity<U>(U $x):U where U:Integer {return $x;}
"""
GUARDS = """
class Guard {
    public int $n=6;
    public function __construct() {echo "C";}
    public function __destruct() {echo "D";}
}
function guarded(int $n,Guard $owner=new Guard()):int {echo "B";return $n+$owner->n;}
function mark():int {echo "A";return 2;}
"""
CASES = (
    *(replace(case, source=case.source.replace('where T:Integer', 'where T:Element'))
      for case in comparisons('calls', HELPERS + 'function pick<U>(U $x):U where U:Element {return $x;} ', [
          Probe('whole_direct', 'return two();', '2'),
          Probe('whole_closed', 'return pick<int>(two());', '2'),
          Probe('whole_managed', '$v=pick<string>("the quick brown fox jumps"); echo $v; return 2;',
                'the quick brown fox jumps2'),
      ])),
    *(replace(case, source=case.source.replace('where T:Integer', 'where T:Element'))
      for case in comparisons('calls', '', [
          Probe('whole_word', 'return $n;', '3'),
      ], parameters='T $z,int $n', main='echo probe<int>(2,3);')),
    *comparisons('calls', """
        function hello():string {return "the quick brown fox jumps";}
        function pick<U>(U $a):U {return $a;}
        function mixed<U>(U $a,string $text):int where U:Integer {echo $text;return 3;}
    """, [
        Probe('nested_managed', '$v=pick<string>(hello());echo $v;return 5;', 'the quick brown fox jumps5'),
        Probe('mixed_managed', 'return mixed<T>($z,hello());', 'the quick brown fox jumps3'),
    ]),
    *comparisons('calls', HELPERS, [
        Probe('direct', 'return two();', '2'),
        Probe('saved', '$n=two(); return $n;', '2'),
        Probe('inline_child', 'return step((int)identity<T>($z));', '3'),
        Probe('saved_child', '$n=identity<T>($z); return step((int)$n);', '3'),
        Probe('defaults', 'return digits((int)$z,last:7);', '247'),
        # Named arguments are evaluated in source order before binding the omitted middle value.
        Probe('order', '$i=0; $n=digits(last:++$i,first:++$i); return 10*$n+$i;', '2412'),
        Probe('converted', '$small byte=6; return step($small);', '7'),
    ]),
    *comparisons('calls', GUARDS, [
        Probe('managed_default', 'return guarded(mark());', 'ACBD8'),
        Probe('managed_local', '$owner=new Guard(); return guarded(mark(),$owner);', 'CABD8'),
    ]),
    *comparisons('calls', '''
        struct Number {
            public int $n;
            public function __construct(int $n) {echo "C",$n; $this->n=$n+1;}
            public function __destruct() {echo "D",$this->n;}
        }
    ''', [
        Probe('constructor', '$a Number((int)$z); return $a->n;', 'C2D33'),
    ]),
    *comparisons('calls', 'class Helper {public static function step(int $n):int {return $n+1;}} ', [
        Probe('static', 'return Helper::step((int)$z);', '3'),
    ]),
    *comparisons('calls', '#[Specialize]\nfunction child<U>(U $x):U {return $x;} ', [
        Probe('physical', 'return child<int>((int)$z);', '2'),
    ]),
)


def check_child(folder):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    names = re.findall(r'^define [^@\n]+@([^ (]+)\(', ir, re.M)
    if 'fn_g.child' in names or sum('_generic_internal_5_child_internal_64_' in name for name in names) != 1:
        raise AssertionError(f'Expected exactly one explicitly specialized child in {names}')


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-calls-') as tmp:
            folder = Path(tmp)
            check(folder, sdk, case)
            if case.name == 'physical':
                check_child(folder)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
