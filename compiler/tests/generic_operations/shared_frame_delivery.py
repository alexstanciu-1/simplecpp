"""Preserve live row values across calls to shared identity and mutation helpers."""
import argparse
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


HELPERS = """
    data struct Unit<X> {
        public string $filename;
        public vector<X> $nodes;
    }
    function id<U>(U $a):U where U:Element { return $a; }
    function change<U>(Unit<U> $a):int where U:Integer {
        $a->nodes[0]++;
        $a->nodes[]=(U)8;
        return 10*(int)$a->nodes[0]+count($a->nodes);
    }
"""
ENTRY = """
    $v vector<int>=[2];
    $a Unit<int>={filename:"A",nodes:$v};
    echo probe<int>($a),"|",$a->filename,$a->nodes[0],count($a->nodes);
"""
SAVED = '$b=id<Unit<T>>($a);'
CHANGE = '$n=change<T>($b);'
OBSERVE = 'echo $a->filename,(int)$a->nodes[0],count($a->nodes),"|";'
RETURN = OBSERVE + 'return $n;'

CASES = (
    *comparisons('frame', HELPERS, [
        Probe('inferred', SAVED + CHANGE + RETURN, 'A21|32|A21'),
        Probe('typed', '$b Unit<T>=id<Unit<T>>($a);' + CHANGE + RETURN, 'A21|32|A21'),
        Probe('inline', '$n=change<T>(id<Unit<T>>($a));' + RETURN, 'A21|32|A21'),
        Probe('double_inline', '$n=change<T>(id<Unit<T>>(id<Unit<T>>($a)));' + RETURN, 'A21|32|A21'),
        Probe('direct_copy', '$b Unit<T>=$a;' + CHANGE + RETURN, 'A21|32|A21'),
        Probe('no_echo', SAVED + CHANGE + 'return $n;', '32|A21'),
        Probe('filename', SAVED + CHANGE + 'echo $a->filename,"|";return $n;', 'A|32|A21'),
        Probe('direct_return', SAVED + 'return change<T>($b);', '32|A21'),
    ], parameters='Unit<T> $a', main=ENTRY),
    *comparisons('successive', HELPERS, [
        Probe('same_twice', SAVED + CHANGE + """
            echo $n,"|";$n=change<T>($b);
            echo $b->filename,(int)$b->nodes[0],count($b->nodes),"|";
        """ + RETURN, '32|A21|A21|32|A21'),
        Probe('named_then_nested', SAVED + CHANGE + """
            echo $n,"|";$b->nodes[0]++;
            $n=change<T>(id<Unit<T>>($b));
        """ + RETURN, '32|A21|42|A21'),
    ], parameters='Unit<T> $a', main=ENTRY),
    *comparisons('cleanup', HELPERS + """
        function fail<U>(Unit<U> $a):int where U:Integer {
            $a->nodes[0]++;echo (int)$a->nodes[0];
            throw new Exception("stop");
        }
    """, [
        Probe('throw_retry', SAVED + """
            try {fail<T>(id<Unit<T>>($b));}catch(Exception $e){echo $e->get_message(),"|";}
        """ + CHANGE + RETURN, '3stop|managed_filename_longer_than_inline21|32|managed_filename_longer_than_inline21'),
    ], parameters='Unit<T> $a', main=ENTRY.replace('"A"', '"managed_filename_longer_than_inline"')),
)


def check_helpers(folder, case):
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    for name in ('id', 'change', 'fail'):
        expected = case.source.count(name + '<') - case.source.count('function ' + name + '<')
        definitions = re.findall(rf'^define [^@\n]+@fn_g\.{name}\(', ir, re.M)
        calls = re.findall(rf'\bcall [^@\n]+@fn_g\.{name}\(', ir)
        if len(definitions) != int(expected > 0) or len(calls) != expected:
            raise AssertionError(f'Expected {expected} shared {name} calls, saw {len(definitions)} definitions '
                                 f'and {len(calls)} calls')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--group', choices=sorted({case.group for case in CASES}))
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    cases = [case for case in CASES if (args.group is None or case.group == args.group)
             and (args.case is None or case.name == args.case)
             and (args.mode is None or case.mode == args.mode)]
    if not cases:
        parser.error('No matching comparison programs')
    for case in cases:
        print(case.group, case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-frame-') as tmp:
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            check_helpers(Path(tmp), case)
    print(f'{len(cases)} LLVM 2 frame delivery programs passed')
