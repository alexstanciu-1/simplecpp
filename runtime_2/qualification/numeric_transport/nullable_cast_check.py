"""Check nullable numeric casts through the ordinary installed launcher."""

import argparse
from pathlib import Path

from check import build, make_project, run


SOURCE = Path(__file__).with_name('nullable_casts.phs')
ABSENT = b'carrier_no_value\n'
RANGE = b'integer_cast_out_of_range\n'
CASES = (
    (0, b'-128|127|-128|127|0|255|17|0101', b''),
    (1, b'I|retained:-9', ABSENT),
    (1, b'I|retained:-9', RANGE),
    (1, b'F|retained:-11', ABSENT),
    (1, b'F|retained:-11', RANGE),
    (1, b'F|retained:221', RANGE),
    (1, b'F|retained:221', RANGE),
    (1, b'F|retained:221', RANGE),
)


def observe(executable):
    for count, expected in enumerate(CASES):
        result = run(executable, *['arg'] * count)
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)


def verify(stage, work, native):
    work.mkdir()
    launcher = stage / 'scpp'
    source = SOURCE.read_text()
    project = make_project(work, 'nullable-casts', source, ['numeric'])
    if native is not None:
        observe(native)
    for mode in ('debug', 'release'):
        observe(build(launcher, project, mode))
        print(f'{mode} nullable numeric casts and prior destinations verified', flush=True)
    no_numeric = make_project(work, 'without-numeric', source, [])
    result = run(launcher, 'check', no_numeric)
    assert result.returncode == 1 and b'requires module runtime-numeric' in result.stderr, result


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Native preview executable of nullable_casts.phs')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
