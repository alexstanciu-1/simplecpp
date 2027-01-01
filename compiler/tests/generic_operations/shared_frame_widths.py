"""Qualify two simultaneous inline buffer snapshots using their concrete widths."""
import argparse
from dataclasses import replace
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from policy import check as diagnostic
from shared_cases import Probe, comparisons
from shared_comparisons import check


LEAF = """
    function leaf<U>(Box<U> $x):int where U:Integer {
        return 10*$x->big->initialized_count()+$x->small->initialized_count();
    }
"""
MIDDLE = """
    function middle<V>(const Box<V> &$y):int where V:Integer {return leaf<V>($y);}
"""
BYTE = """
    $v2 buffer<byte,128>;$v2->construct_next((byte)2);$v2->construct_next((byte)5);
    $w2 buffer<byte,2>;$w2->construct_next((byte)3);
    $b Box<byte>={big:$v2,small:$w2};echo probe<byte>($b);
"""


def programs():
    # Physical owner bytes include the trailing tag and padding. Keep these
    # expected widths independent of the compiler's header size calculation.
    for name, big, small, widths in (
        ('unequal', 128, 2, (1032, 24)),
        ('reversed', 128, 2, (24, 1032)),
        ('fits', 128, 120, (1032, 968)),
        ('equal', 120, 120, (968, 968)),
        ('exact', 127, 127, (1024, 1024)),
        ('unequal_exact', 128, 126, (1032, 1016)),
        ('near_over', 128, 127, (1032, 1024)),
        ('excess', 128, 128, (1032, 1032)),
        ('forward', 128, 2, (1032, 24)),
        ('forward_value', 128, 2, (1032, 24)),
        ('forward_over', 128, 128, (1032, 1032)),
    ):
        fields = [f'public buffer<X,{big}> $big;', f'public buffer<X,{small}> $small;']
        if name == 'reversed':
            fields.reverse()
        source = 'data struct Box<X> {' + ''.join(fields) + '}' + LEAF
        target = 'leaf'
        if name.startswith('forward'):
            source += MIDDLE.replace('const Box<V> &', 'Box<V> ') if name == 'forward_value' else MIDDLE
            target = 'middle'
        main = f"""
            $v buffer<int,{big}>;$v->construct_next(2);
            $w buffer<int,{small}>;$w->construct_next(3);$w->construct_next(4);
            $a Box<int>={{big:$v,small:$w}};echo probe<int>($a);
        """
        reason = 'plan.record_provider' if sum(widths) > 2048 else None
        probe = Probe(name, f'return {target}<T>($a);', '12', shared_error=reason)
        for case in comparisons('relay', source, [probe], parameters='Box<T> $a', main=main):
            # A concrete caller still needs the shared middle body and its frame.
            if name == 'forward_over' and case.mode != 'shared':
                case = replace(case, reason=reason, instance='middle<V=int64>')
            yield case, (widths,)
            # The same shared definition must serve both layouts in either demand order.
            if name in ('unequal', 'forward') and case.mode == 'shared':
                for order, entry, output, frames in (
                    ('int_first', main + 'echo "|";' + BYTE, '12|21', (widths, (136, 24))),
                    ('byte_first', BYTE + 'echo "|";' + main, '21|12', ((136, 24), widths)),
                ):
                    yield replace(case, name=name + '_' + order, source=case.source.replace(main, entry),
                                  output=output), frames


CASES = tuple(programs())


def function(ir, name):
    (signature, body), = re.findall(rf'^define [^@\n]+@fn_g\.{name}\(([^)]*)\).*?\{{\n(.*?)^\}}',
                                    ir, re.M | re.S)
    return signature.split(', '), body


def calls(ir, name):
    return [args.split(', ') for args in re.findall(rf'call i64 @fn_g\.{name}\(([^)]*)\)', ir)]


def verify_arguments(body, target, bindings, descriptors, expected):
    widths = {}
    for local, formal in re.findall(r'(%[-.\w]+) = load i64, (ptr %[-.\w]+),', body):
        if bindings.get(formal) in descriptors:
            widths[local] = descriptors[bindings[formal]]
    slots = {}
    for slot, fixed, size in re.findall(r'(%[-.\w]+) = alloca (?:\[(\d+) x i8\]|i8, i64 ([-.%\w]+)), align 8', body):
        slots['ptr ' + slot] = int(fixed or size) if fixed or size.isdigit() else widths[size]
    call, = calls(body, target)
    # Field inputs immediately precede the indirect int result.
    fields = call[-3:-1]
    if len(set(fields)) != 2 or set(fields) != slots.keys() or tuple(slots[f] for f in fields) != expected:
        raise AssertionError(f'Expected independent {target} widths {expected}, got {fields} in {slots}')


def verify_widths(folder, frames, name):
    """Follow descriptor substitution through the optional borrowing relay to each leaf input."""
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    descriptors = {'ptr ' + name: int(size) for name, size in re.findall(
        r'^(@[-.\w]+) = .*?constant %physical \{i64 (\d+),', ir, re.M)}
    formals, probe = function(ir, 'probe')
    for args, expected in zip(calls(ir, 'probe'), frames, strict=True):
        bindings = dict(zip(formals, args, strict=True))
        body = probe
        if name.startswith('forward'):
            # The by-value relay needs the same independent pair in two separate frames.
            if name == 'forward_value':
                verify_arguments(probe, 'middle', bindings, descriptors, expected)
            relay = calls(probe, 'middle')
            actual, = relay
            params, body = function(ir, 'middle')
            bindings = {p: bindings.get(a, a) for p, a in zip(params, actual, strict=True)}
        verify_arguments(body, 'leaf', bindings, descriptors, expected)
        print(f'  {expected[0]} + {expected[1]} = {sum(expected)} bytes')


def verify_excess(folder, sdk, case, widths):
    error = diagnostic(folder, sdk, case.source)
    parts = (f'Unavailable descriptor for {case.instance}', f'{sum(widths)} bytes', '2048-byte shared frame',
             '(plan.record_provider at ')
    if not all(part in error for part in parts) or any(folder.rglob('*.ll')):
        raise AssertionError(f'Expected a concrete frame overflow before emission, got {error}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case, _ in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    selected = [(case, frames) for case, frames in CASES if (not args.case or case.name == args.case)
                and (not args.mode or case.mode == args.mode)]
    if not selected:
        parser.error('No matching comparison programs')
    for case, frames in selected:
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-widths-') as tmp:
            if case.reason:
                verify_excess(Path(tmp), args.sdk.resolve(), case, frames[0])
                continue
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            if case.shared_count:
                verify_widths(Path(tmp), frames, case.name)
