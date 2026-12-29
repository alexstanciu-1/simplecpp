"""Check typed filter truth, callback effects and detached output ownership."""

import argparse
from pathlib import Path
import subprocess


CASES = (
    ([], b'two\x00key:heap-backed value beyond inline limit|last:yes|4:1:'
         b'heap-backed value beyond inline limit:stop'),
    (['replace'], b'arm|commit|observe|incoming long key past inline:'
                  b'incoming long value past the inline threshold|'
                  b'next long key past inline:next long value past the inline threshold|'),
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
