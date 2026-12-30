"""Check typed maps against callback effects, ordered results and failure rollback."""

import argparse
from pathlib import Path
import subprocess


CASES = (
    ([], b'S|original heap-backed suffix!|original heap-backed suffix!|'
         b'S|replacement heap-backed suffix?|replacement heap-backed suffix?|'
         b'2|1|two\x00key:two heap-backed mapped result|one:one\x00heap-backed mapped result|'
         b'1|-5|mapper failed|two heap-backed mapped result|one\x00heap-backed mapped result'),
    (['replace'], b'arm|2|1|commit|observe|incoming long key past inline:two heap-backed mapped result|'
                  b'next long key past inline:one\x00heap-backed mapped result|'),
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
