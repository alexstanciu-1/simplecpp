"""Check nullable scalar text conversion through the ordinary installed launcher."""

import argparse
from pathlib import Path

from check import build, make_project, run


SOURCE = Path(__file__).with_name('nullable_formats.phs')
ABSENT = b'carrier_no_value\n'
CASES = (
    (0, b'-9223372036854775808|-128|0|255|-0|0.125|inf|-inf|nan|false|true', b''),
    (1, b'B|kept', ABSENT),
    (1, b'F|kept', ABSENT),
    (1, b'T|kept', ABSENT),
)


def observe(executable):
    for count, expected in enumerate(CASES):
        result = run(executable, *['arg'] * count)
        assert (result.returncode, result.stdout, result.stderr) == expected, (count, result)


def verify(stage, work, native):
    work.mkdir()
    project = make_project(work, 'nullable-formats', SOURCE.read_text(), ['numeric'])
    if native is not None:
        observe(native)
    for mode in ('debug', 'release'):
        observe(build(stage / 'scpp', project, mode))
        print(f'{mode} nullable scalar formatting and prior destinations verified', flush=True)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('stage', type=Path)
    parser.add_argument('work', type=Path)
    parser.add_argument('--native', type=Path, help='Native preview executable of nullable_formats.phs')
    args = parser.parse_args()
    verify(args.stage.resolve(), args.work.resolve(), args.native.resolve() if args.native else None)
