"""Compare split rows and contiguous owners across calls, selections and indexed reads."""
import argparse
import json
import os
from pathlib import Path
import re
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check


ROW = 'data struct Row<X> {public X $value;public string $tag;} '
READ = 'function read<U>(Row<U> $x):int where U:Integer {return (int)$x->value;} '
IDENTITY = 'function id<X>(X $x):X where X:Element {return $x;} '
TEXT = 'managed sibling beyond inline string storage'
PAIR = f'$a Row<int>={{value:2,tag:"{TEXT}"}};$b Row<int>={{value:8,tag:"second"}};'
ROWS = PAIR + '$rows vector<Row<int>>=[$a,$b];'
VISIT = 'function position():int {echo "I";return 0;} '
INSPECT = '$out=probe<int>($rows);$rows[0]->tag="changed";echo $out->value,"|",$out->tag;'


def indexed():
    # Keep both the selector effect and the managed sibling observable.
    for form, prefix, source in (
        ('inline', '', '$rows[position()]'),
        ('named', '$row=$rows[position()];', '$row'),
    ):
        for group, helper, body, result, entry, output in (
            ('index', '', 'return SOURCE;', 'Row<T>', INSPECT, 'I2|' + TEXT),
            ('read', READ, 'return read<T>(SOURCE);', 'int', 'echo probe<int>($rows);', 'I2'),
            ('append', '', '$v vector<Row<T>>=[];$v[]=SOURCE;return (int)$v[0]->value;',
             'int', 'echo probe<int>($rows);', 'I2'),
            ('id', IDENTITY, '$out=id<Row<T>>(SOURCE);return (int)$out->value;',
             'int', 'echo probe<int>($rows);', 'I2'),
            ('relay_id', IDENTITY, 'return id<Row<T>>(SOURCE);', 'Row<T>', INSPECT, 'I2|' + TEXT),
        ):
            yield from comparisons(group, ROW + VISIT + helper, [
                Probe(group + '_' + form, prefix + body.replace('SOURCE', source), output),
            ], parameters='vector<Row<T>> &$rows', result=result, main=ROWS + entry)


def selected():
    # A two-field destination must branch once, even when both members are copied.
    choose = 'function choose(int $n):bool {echo "S";return $n>1;} '
    decision = 'choose((int)$z)'
    selection = decision + '?$a:$b'
    parameters = 'T $z, Row<T> $a, Row<T> $b'
    yield from comparisons('selection', ROW + READ + choose, [
        Probe('read_branch', f'if ({decision}) return read<T>($a);return read<T>($b);', 'S2|S8'),
        Probe('read_select', f'return read<T>({selection});', 'S2|S8'),
        Probe('read_local', f'$row Row<T>={selection};return read<T>($row);', 'S2|S8'),
    ], parameters=parameters, main=PAIR + 'echo probe<int>(2,$a,$b),"|",probe<int>(0,$a,$b);')
    observed = f'SS2|{TEXT}|8|second'
    yield from comparisons('selection', ROW + choose, [
        Probe('return_branch', f'if ({decision}) return $a;return $b;', observed),
        Probe('return_select', f'return {selection};', observed),
        Probe('return_local', f'$row Row<T>={selection};return $row;', observed),
    ], parameters=parameters, result='Row<T>', main=PAIR + '''
        $x=probe<int>(2,$a,$b);$y=probe<int>(0,$a,$b);
        $a->tag="changed";$b->tag="changed";
        echo $x->value,"|",$x->tag,"|",$y->value,"|",$y->tag;
    ''')


def row_sources():
    # Replacing a local must release its previous tag without modifying the source row.
    parameters = 'bool $z,vector<Row<T>> &$rows'
    inspect = """
        $out=probe<int>(true,$rows);
        echo $rows[0]->value,"|",$rows[0]->tag,"|";
        $rows[0]->tag="changed";$rows[1]->tag="changed";
        echo $out->value,"|",$out->tag;
    """
    for name, body, expected in (
        ('assignsplit', '$a=$rows[0];$a={value:(T)0,tag:""};return $a;', '0|'),
        ('assignwhole', '$a=$rows[0];$a=$rows[1];return $a;', '8|second'),
        ('namedcopy', '$a=$rows[0];$b Row<T>=$a;return $b;', '2|' + TEXT),
        ('assign', '$a Row<T>={value:(T)0,tag:""};$a=$rows[0];return $a;', '2|' + TEXT),
    ):
        yield from comparisons('replacement', ROW, [
            Probe(name, body, f'2|{TEXT}|{expected}'),
        ], parameters=parameters, result='Row<T>', main=ROWS + inspect)

    # Acquiring the second field fails after a managed first field has been staged.
    yield from comparisons('replacement', """
        data struct Row<X> {public string $tag;public X $value;}
        function bad():int {echo "I";throw new Exception("stop");}
    """, [
        Probe('partial', """
            $a=$rows[0];
            try {$a={tag:"new managed string beyond inline capacity",value:(T)bad()};}
            catch (Exception $e) {echo $e->get_message(),"|";}
            return $a;
        """, f'Istop|2|{TEXT}|2|{TEXT}'),
    ], parameters=parameters, result='Row<T>', main=ROWS + inspect)

    # Read each arm once and detach both stored results from the borrowed vector.
    inspect = """
        $x=probe<int>(true,$rows);$y=probe<int>(false,$rows);
        $rows[0]->tag="changed";$rows[1]->tag="changed";
        echo $x->value,"|",$x->tag,"|",$y->value,"|",$y->tag;
    """
    for name, body in (
        ('index', 'return $z?$rows[0]:$rows[1];'),
        ('id', 'return $z?id<Row<T>>($rows[0]):$rows[1];'),
        ('local', '$a Row<T>=$z?$rows[0]:$rows[1];return $a;'),
        ('named', '$a=$rows[0];return $z?$a:$rows[1];'),
    ):
        yield from comparisons('relay_id' if name == 'id' else 'arms', ROW + (IDENTITY if name == 'id' else ''), [
            Probe(name, body, f'2|{TEXT}|8|second'),
        ], parameters=parameters, result='Row<T>', main=ROWS + inspect)

    yield from comparisons('arms', ROW, [
        Probe('byte', '$a=$rows[0];return $z?$a:$rows[1];', f'255|{TEXT}|8|second'),
    ], parameters=parameters, result='Row<T>', type_arguments=('byte',), main=f"""
        $a Row<byte>={{value:255,tag:"{TEXT}"}};$b Row<byte>={{value:8,tag:"second"}};
        $rows vector<Row<byte>>=[$a,$b];
        $x=probe<byte>(true,$rows);$y=probe<byte>(false,$rows);
        $rows[0]->value++;$rows[1]->tag="changed";
        echo (int)$x->value,"|",$x->tag,"|",(int)$y->value,"|",$y->tag;
    """)


CASES = (*indexed(), *selected(), *row_sources())


def check_identity(folder):
    """LLVM permits a null pointer in the signature, but id writes its whole result there."""
    generated = folder / '.scpp/debug/compiler/generated'
    manifest = json.loads((generated / 'llvm-manifest.json').read_text())
    ir = '\n'.join((generated / path).read_text() for path in manifest['sources'].values())
    definitions = re.findall(r'^define [^@\n]+@fn_g\.id\(', ir, re.M)
    calls = re.findall(r'\bcall [^@\n]+@fn_g\.id\(([^)]*)\)', ir)
    if len(definitions) != 1 or len(calls) != 1:
        raise AssertionError(f'Expected one shared id definition and call, got {len(definitions)} and {len(calls)}')
    if not re.search(r', ptr %[-.\w]+$', calls[0]):
        raise AssertionError(f'Missing whole-row destination for id: {calls[0]}')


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
        with TemporaryDirectory(prefix='shared-row-') as tmp:
            check(Path(tmp), args.sdk.resolve(), case, probe_only=True)
            if case.group in ('id', 'relay_id'):
                check_identity(Path(tmp))
    print(f'{len(cases)} LLVM 2 row delivery programs passed')
