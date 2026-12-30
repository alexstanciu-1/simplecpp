"""Check inert JSON fields, independent reader defaults and shared copies."""

import argparse
from pathlib import Path
import subprocess


CASES = (
    ([], b'false|false|0:0:0|false|42|false|19|47|duplicate_key|10'),
    (['arg'], b'arm|commit|observe|false|'),
    (['arg', 'arg'], b'arm|commit|observe|false|'),
    (['arg', 'arg', 'arg'], b'arm|commit|observe|83|duplicate_key|'),
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('paths', type=Path, nargs='+')
    for path in parser.parse_args().paths:
        for arguments, expected in CASES:
            result = subprocess.run([path.resolve(), *arguments], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), (path, result)
        print(path, 'matched')


if __name__ == '__main__':
    main()
