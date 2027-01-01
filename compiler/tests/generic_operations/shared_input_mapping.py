"""Preserve source parameter positions when a collection and scalar share a binder."""

import argparse
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check
from shared_signatures import SLOT


def mapping(name, body, expected, result='int', read='$r', *, reverse=False, prelude=''):
    parameters = 'T $z,vector<T> &$v' if reverse else 'vector<T> &$v,T $z'
    arguments = '2,$v' if reverse else '$v,2'
    main = f'$v vector<int>=[1];$r=probe<int>({arguments});echo {read},"|",$v[0];'
    yield from comparisons('mapping', prelude, [Probe(name, body, expected + '|1')],
                           parameters=parameters, result=result, main=main)


def vectors():
    # Keep both parameters in the signature even when the body reads neither.
    for name, reverse in (('literal', False), ('reverse', True)):
        for case, value, expected in (
            (name, '7', '7'),
            ('late' if reverse else 'scalar', '(int)$z', '2'),
            ('bothrev' if reverse else 'both', '(int)$v[0]+(int)$z', '3'),
        ):
            yield from mapping(case, f'$a vector<int>=[{value}];return $a;', expected,
                               'vector<int>', '$r[0]', reverse=reverse)


def fixed_results():
    # Keep the same caller and result while changing where the vector is constructed.
    for name, body, expected in (
        ('direct_literal', 'return [7];', '7'),
        ('direct_scalar', 'return [(int)$z];', '2'),
        ('lexical', '$f=fn(T $x):int=>(int)$x;return [$f($z)];', '2'),
        ('lexical_borrow', '$f=fn(const T &$x):int=>(int)$x;return [$f($z)];', '2'),
    ):
        yield from mapping(name, body, expected, 'vector<int>', '$r[0]')

    yield from mapping('fixed_helper', 'return fixed((int)$z);', '2', 'vector<int>', '$r[0]',
                       prelude='function fixed(int $n):vector<int> {return [$n];} ')

    # The leaf reverses the inputs. Its unused collection contributes no physical place.
    yield from comparisons('relay', """
        function leaf<U>(U $x,vector<U> &$a):vector<int> where U:Integer {return [(int)$x];}
    """, [
        Probe('relay', 'return leaf<T>($z,$v);', '2|1'),
    ], parameters='vector<T> &$v,T $z', result='vector<int>',
       main='$v vector<int>=[1];$r=probe<int>($v,2);echo $r[0],"|",$v[0];')

    # A and B have different storage. The scalar must retain B's width and position
    # whether the intervening collection contributes zero places or one.
    yield from comparisons('mapping', '', [
        Probe('unrelated', 'return [(int)$z];', '2|1'),
        Probe('unrelated_read', 'return [(int)$v[0]+(int)$z];', '3|1'),
    ], parameters='A $unused,vector<B> &$v,B $z', result='vector<int>',
       binders=('A', 'B'), type_arguments=('string', 'byte'), constraints='B:Integer', main="""
        $v vector<byte>=[1];
        $r=probe<string,byte>("unrelated string beyond inline storage",$v,2);
        echo $r[0],"|",(int)$v[0];
    """)


CASES = (
    *vectors(),
    *fixed_results(),
    *mapping('word', 'return 7;', '7'),
    *mapping('wordboth', 'return (int)$v[0]+(int)$z;', '3'),
    *mapping('hash', '$h hash<int,string>=["k"=>7];return $h;', '7', 'hash<int,string>', '$r["k"]'),
    *mapping('float', 'return 1.5;', '1.5', 'float'),
    *mapping('nullable', 'return null;', '9', '?int', '($r??9)'),
    *mapping('record', '$x Slot;return $x;', '7', 'Slot', '$r->n', prelude=SLOT),
)


def verify(sdk, selected, mode):
    os.environ['XDEBUG_MODE'] = 'off'
    count = 0
    for case in CASES:
        if (selected and case.name != selected) or (mode and case.mode != mode):
            continue
        # The original failure also occurred without any visibility override.
        smoke = case.name == 'literal' and case.mode == 'shared'
        for visibility in (('default', 'shared') if smoke else ('shared',)):
            if visibility == 'default':
                os.environ.pop('SCPP_GENERIC_VISIBILITY', None)
            else:
                os.environ['SCPP_GENERIC_VISIBILITY'] = visibility
            print(case.name, case.mode, f'visibility={visibility}', flush=True)
            with TemporaryDirectory(prefix='shared-input-mapping-') as tmp:
                check(Path(tmp), sdk, case, probe_only=True)
            count += 1
    print(f'{count} LLVM 2 comparison programs passed')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared', 'explicit'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
