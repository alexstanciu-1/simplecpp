"""Compare live shared argument storage with the physical bytes reserved by LLVM 2."""
import argparse
from dataclasses import dataclass
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from policy import check as diagnostic
from shared_cases import Probe, comparisons
from shared_comparisons import check
from shared_owned_record_arguments import FIELDS, FILENAME, INIT


@dataclass(frozen=True)
class Frame:
    calls: int
    width: int
    fields: int = 1
    copies: int = 1


def buffers():
    # A 128-element int buffer uses 1032 bytes including its tag and padding.
    # One fits in the shared frame. Two simultaneous copies exceed 2048 bytes.
    for name, extent, body, output, calls in (
        ('control', 128, 'return leaf<T>($a);', '2', 1),
        ('small', 2, '$r=leaf<T>($a);return $r+leaf<T>($a);', '4', 2),
        ('sequential', 128, '$r=leaf<T>($a);return $r+leaf<T>($a);', '4', 2),
        ('branch', 128, 'if ($p) {return leaf<T>($a);}else{return leaf<T>($a)+1;}', '2|3', 2),
        ('ternary', 128, 'return $p?leaf<T>($a):leaf<T>($a)+1;', 'L2|L3', 2),
        # A bool variable cannot be the dispatch subject. Predicate arms use literal true.
        ('match', 128, 'return match(true){$p=>leaf<T>($a),default=>leaf<T>($a)+1};', 'L2|L3', 2),
        ('short_circuit', 128, 'if(leaf<T>($a)==2 && ($p || leaf<T>($a)==3))return 4;return 5;', 'L4|LL5', 2),
        ('loop', 128, '$r=0;while($r<4) {$r+=leaf<T>($a);}return $r;', '4', 1),
        ('finally', 128, 'try{return leaf<T>($a);}finally{echo leaf<T>($a);}', '22', 2),
    ):
        # A marker exposes eager evaluation of inactive arms and skipped logical operands.
        lazy = name in ('ternary', 'match', 'short_circuit')
        marker = 'echo "L";' if lazy else ''
        source = f"""
            data struct Box<X> {{public buffer<X,{extent}> $nodes;}}
            function leaf<U>(Box<U> $x):int where U:Integer {{
                {marker}$x->nodes->grow_to(2);$x->nodes->construct_next((U)4);
                return $x->nodes->initialized_count();
            }}
        """
        main = f'$v buffer<int,{extent}>;$v->grow_to(1);$v->construct_next(2);$a Box<int>={{nodes:$v}};'
        main += 'echo probe<int>($a,true)'
        if lazy or name == 'branch':
            main += ',"|",probe<int>($a,false)'
        for case in comparisons('relay', source, [Probe(name, body, output + '|1')],
                                parameters='Box<T> $a,bool $p', main=main + ',"|",$a->nodes->initialized_count();'):
            yield case, Frame(calls, 1032 if extent == 128 else 24)


def scopes():
    # The leaf borrows the two local snapshots, so it needs no additional copy.
    # Read the first local after the second is initialized to detect premature aliasing.
    scoped = """
        $r=0;
        {$x Box<T>=$a;$r=leaf<T>($x);}
        {$y Box<T>=$b;$r=$r*10+leaf<T>($y);}
        return $r;
    """
    retained = '$x Box<T>=$a;$y Box<T>=$b;return leaf<T>($x)*10+leaf<T>($y);'
    for name, extent, body, copies, error in (
        ('scoped', 128, scoped, 1, None),
        ('retained', 120, retained, 2, None),
        ('oversized', 128, retained, 2, 'plan.record_provider'),
    ):
        source = f'data struct Box<X> {{public buffer<X,{extent}> $nodes;}}' + """
            function leaf<U>(const Box<U> &$x):int where U:Integer {return $x->nodes->initialized_count();}
        """
        main = f'$v buffer<int,{extent}>;' + """
            $v->construct_next(2);$a Box<int>={nodes:$v};
            $v->construct_next(3);$b Box<int>={nodes:$v};
            echo probe<int>($a,$b),"|",$a->nodes->initialized_count(),"|",$b->nodes->initialized_count();
        """
        for case in comparisons('relay', source, [Probe(name, body, '12|1|2', shared_error=error)],
                                parameters='Box<T> $a,Box<T> $b', main=main):
            yield case, Frame(2, 1032 if extent == 128 else 968, copies=copies)


def managed():
    source = 'data struct CompilationUnit<X> {' + FIELDS + '}' + """
        function leaf<U>(CompilationUnit<U> $x):int where U:Integer {
            echo $x->filename,"|";$x->nodes[]=(U)3;return count($x->nodes);
        }
    """
    main = INIT + 'echo probe<int>($a),"|",count($a->nodes),"|",$a->filename;'
    for name, n in (('managed', 2), ('scale', 48)):
        body = '$r=0;' + '$r+=leaf<T>($a);' * n + 'return $r;'
        output = (FILENAME + '|') * n + f'{2*n}|1|{FILENAME}'
        for case in comparisons('relay', source, [Probe(name, body, output)],
                                parameters='CompilationUnit<T> $a', main=main):
            yield case, Frame(n, 24, fields=2)

    # The first snapshot retires on an exceptional edge, before the next acquisition.
    source = 'data struct CompilationUnit<X> {' + FIELDS + '}' + """
        function leaf<U>(bool $fail,CompilationUnit<U> $x):int where U:Integer {
            echo $x->filename,"|";$x->nodes[]=(U)3;
            if($fail)throw new Exception("stop");return count($x->nodes);
        }
    """
    body = """
        try {leaf<T>(true,$a);} catch(Exception $e) {echo $e->get_message(),"|";}
        return leaf<T>(false,$a);
    """
    output = f'{FILENAME}|stop|{FILENAME}|2|1|{FILENAME}'
    for case in comparisons('relay', source, [Probe('throw', body, output)],
                            parameters='CompilationUnit<T> $a', main=main):
        yield case, Frame(2, 24, fields=2)


def fixed_slots():
    # Keep both fields of every local alive until the last copy has succeeded.
    source = 'data struct CompilationUnit<X> {' + FIELDS + '} '
    for n, error in ((42, None), (43, 'element.record_scratch')):
        locals_ = ''.join(f'$x{i} CompilationUnit<T>=$a;' for i in range(n))
        reads = '+'.join(f'count($x{i}->nodes)' for i in range(n))
        probe = Probe('slots_' + str(n), locals_ + 'return ' + reads + ';', str(n), shared_error=error)
        for case in comparisons('slots', source, [probe], parameters='CompilationUnit<T> $a',
                                main=INIT + 'echo probe<int>($a);'):
            yield case, None


CASES = (*buffers(), *scopes(), *managed(), *fixed_slots())


def verify_capacity(folder, sdk, case):
    error = diagnostic(folder, sdk, case.source)
    # Both the concrete call and the original declaration must identify the failed binding.
    if case.reason == 'plan.record_provider':
        expected = (r'Unavailable descriptor for probe<T=int64> because a snapshot of buffer<int64,128,32> '
                    r'requires 1032 bytes, exceeding the (\d+)-byte limit per copy in the 2048-byte shared frame')
    else:
        expected = (r'Unavailable shared implementation for probe<T=int64> because 86 scratch slots '
                    r'require at least 2064 bytes, exceeding the 2048-byte shared frame')
    location = r'.*main\.phs:\d+:\d+'
    match = re.fullmatch(location + ': ' + expected + r' \(' + re.escape(case.reason) + ' at ' + location + r'\)\n', error)
    if not match or (match.groups() and not 0 < int(match[1]) < 1032) or any(folder.rglob('*.ll')):
        raise AssertionError(f'Expected a source-located capacity failure before emission, got {error}')



def verify_frame(folder, frame):
    """Trace each borrowed leaf input to its allocation, including zero-offset aliases."""
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    signature, body = re.findall(r'^define [^@\n]+@fn_g\.probe\(([^)]*)\).*?\{\n(.*?)^\}', ir, re.M | re.S)[0]
    # Resolve dynamic widths from the descriptors actually supplied by the entry.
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
    aliases = dict(re.findall(r'(%[-.\w]+) = getelementptr i8, ptr (%[-.\w]+), i64 0', body))
    calls = re.findall(r'call i64 @fn_g\.leaf\(([^)]*)\)', body)
    if len(calls) != frame.calls:
        raise AssertionError(f'Expected {frame.calls} leaf calls, found {len(calls)}')
    used = set()
    for call in calls:
        # Projected record fields precede the indirect scalar result.
        fields = call.split(', ')[-frame.fields-1:-1]
        roots = {aliases.get(arg[4:], arg[4:]) for arg in fields}
        if len(roots) != frame.fields or not roots <= slots.keys():
            raise AssertionError(f'Expected independent scratch for {fields}, got {roots} in {slots}')
        used.update(roots)
    expected = [frame.width] * (frame.fields * frame.copies)
    if used != slots.keys() or sorted(slots.values()) != expected:
        raise AssertionError(f'Expected {expected} backing bytes, got {slots} with leaf inputs {used}')
    print(f'  {len(used)} backings, {sum(slots.values())} bytes')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case, _ in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case, frame in CASES:
        if (args.case and case.name != args.case) or (args.mode and case.mode != args.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-frame-') as tmp:
            if case.reason:
                verify_capacity(Path(tmp), args.sdk.resolve(), case)
                continue
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            if case.shared_count and frame:
                verify_frame(Path(tmp), frame)
