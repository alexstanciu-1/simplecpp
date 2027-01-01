"""Measure probe storage across repeated reads and managed argument deliveries."""
import argparse
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check
from shared_frame_delivery import ENTRY, HELPERS, check_helpers


def scaling():
    for name, counts, statement, bound in (
        ('read', (2, 48, 90), '$n+=(int)$a->nodes[0];', 24),
        ('inline', (2, 12, 24, 48), 'change<T>(id<Unit<T>>($a));', 104),
        ('scoped', (2, 12, 48), '{$b=id<Unit<T>>($a);change<T>($b);}', 152),
        ('direct', (2, 12, 48), 'change<T>($a);', 72),
    ):
        for count in counts:
            if name == 'read':
                body = '$n=0;' + statement * count + 'return $n;'
                output = f'{2 * count}|A21'
            else:
                body = statement * count + 'return (int)$a->nodes[0];'
                output = '2|A21'
            probe = Probe(f'{name}_{count}', body, output)
            for case in comparisons(name, HELPERS, [probe], parameters='Unit<T> $a', main=ENTRY):
                yield case, bound


def controls():
    # Keep the first argument live while the second identity call constructs a distinct row.
    pair = """
        function combine<U>(Unit<U> $x,Unit<U> $y):int where U:Integer {
            $x->nodes[0]++;
            return 10*(int)$x->nodes[0]+(int)$y->nodes[0];
        }
    """
    rollback = """
        function fail<U>(Unit<U> $x):int where U:Integer {
            $x->nodes[0]++;echo (int)$x->nodes[0];throw new Exception("stop");
        }
    """
    overlap = Probe('overlap', 'return combine<T>(id<Unit<T>>($a),id<Unit<T>>($b));', '37|A21|B71')
    for case in comparisons('control', HELPERS + pair, [overlap], parameters='Unit<T> $a,Unit<T> $b', main="""
        $v vector<int>=[2];$a Unit<int>={filename:"A",nodes:$v};
        $w vector<int>=[7];$b Unit<int>={filename:"B",nodes:$w};
        echo probe<int>($a,$b),"|",$a->filename,$a->nodes[0],count($a->nodes),
             "|",$b->filename,$b->nodes[0],count($b->nodes);
    """):
        yield case, 120
    for probe, extra, bound in (
        (Probe('nested', """
            $n=change<T>(id<Unit<T>>(id<Unit<T>>($a)));
            return $n+change<T>(id<Unit<T>>(id<Unit<T>>($a)));
        """, '64|A21'), '', 120),
        (Probe('selected', """
            return (int)$a->nodes[0]==2 ? change<T>(id<Unit<T>>($a)) : fail<T>(id<Unit<T>>($a));
        """, '32|A21'), rollback, 104),
        (Probe('rollback', """
            try {fail<T>(id<Unit<T>>($a));}catch(Exception $e){echo $e->get_message(),"|";}
            return change<T>(id<Unit<T>>($a));
        """, '3stop|32|A21'), rollback, 80),
    ):
        for case in comparisons('control', HELPERS + extra, [probe], parameters='Unit<T> $a', main=ENTRY):
            yield case, bound


CASES = (*scaling(), *controls())


def measure(folder, case, bound):
    """Report concrete allocas separately from the shared element scratch budget."""
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    symbol = {'ordinary': 'fn_probe', 'explicit': r'fn_Q_\w+_generic_internal_5_probe_internal_64_\w+',
              'shared': r'fn_g\.probe'}[case.mode]
    (signature, body), = re.findall(rf'^define [^@\n]+@{symbol}\(([^)]*)\).*?\n(.*?)^}}', ir, re.M | re.S)
    count = body.count(' = alloca ')
    words = body.count(' = alloca i64,')
    rows = len(re.findall(r' = alloca %\w+_4_Unit_internal_', body))
    print(f'  allocas={count} i64={words} concrete_units={rows}', flush=True)
    if case.mode != 'shared':
        return

    actual = re.search(r'call i64 @fn_g\.probe\(([^)]*)\)', ir)[1]
    bindings = dict(zip(signature.split(', '), actual.split(', '), strict=True))
    descriptors = dict(re.findall(r'^(@[-.\w]+) = .*?constant %physical \{i64 (\d+),', ir, re.M))
    widths = {}
    for value, formal in re.findall(r'(%[-.\w]+) = load i64, (ptr %[-.\w]+),', body):
        if formal in bindings and bindings[formal][4:] in descriptors:
            widths[value] = int(descriptors[bindings[formal][4:]])
    slots = {}
    for slot, fixed, size in re.findall(r'(%[-.\w]+) = alloca (?:\[(\d+) x i8\]|i8, i64 ([-.%\w]+)), align 8', body):
        slots[slot] = int(fixed or size) if fixed or size.isdigit() else widths[size]
    total = sum(slots.values())
    print(f'  element backings={len(slots)} bytes={total}', flush=True)
    if not slots or total > bound or rows:
        raise AssertionError(f'Expected at most {bound} bytes of shared scratch, got {slots} and {rows} concrete rows')

    aliases = dict(re.findall(r'(%[-.\w]+) = getelementptr i8, ptr (%[-.\w]+), i64 0', body))
    live_result = None
    for call in re.findall(r'call i64 @fn_g\.id\(([^)]*)\)', body):
        # The input must survive construction of the result, including failure.
        roots = {aliases.get(arg[4:], arg[4:]) for arg in call.split(', ')[-2:]}
        if len(roots) != 2 or not roots <= slots.keys():
            raise AssertionError(f'Overlapping or untracked identity operands {call} in {slots}')
        if case.name == 'overlap':
            if live_result in roots:
                raise AssertionError(f'First identity result {live_result} reused by second identity call')
            result = call.split(', ')[-1][4:]
            live_result = aliases.get(result, result)
    reads = re.findall(r'call i64 @fn_g\.\w+_RuntimeVector_member_2_at\(([^)]*)\)', body)
    if case.group == 'read' and len(reads) != case.source.count('$n+=(int)$a->nodes[0]'):
        raise AssertionError(f'Unexpected indexed read count {len(reads)}')
    for args in reads:
        dest = args.split(', ')[-1][4:]
        if aliases.get(dest, dest) not in slots:
            raise AssertionError(f'Untracked indexed result {dest} in {slots}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--group', choices=sorted({case.group for case, _ in CASES}))
    parser.add_argument('--case', choices=sorted({case.name for case, _ in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    cases = [(case, bound) for case, bound in CASES if (args.group is None or case.group == args.group)
             and (args.case is None or case.name == args.case)
             and (args.mode is None or case.mode == args.mode)]
    if not cases:
        parser.error('No matching comparison programs')
    for case, bound in cases:
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-scaling-') as tmp:
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            check_helpers(Path(tmp), case)
            measure(Path(tmp), case, bound)
    print(f'{len(cases)} LLVM 2 scaling programs passed')
