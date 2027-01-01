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


CASES = (
    *vectors(),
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
