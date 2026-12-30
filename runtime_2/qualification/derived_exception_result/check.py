"""Check the two trace paths of the derived exception Result fixture."""

import argparse
from pathlib import Path
import subprocess


CASES = (
    ((), b"take:91|base|finally|derived:37:-71|last-owner|destroy:37|expired|done"),
    (("nonmatching",), b"take:91|unmatched-finally|derived:37:-71|last-owner|destroy:37|expired|done"),
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("program", nargs="+", type=Path)
    for executable in parser.parse_args().program:
        for arguments, expected in CASES:
            result = subprocess.run([executable.resolve(), *arguments], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b""), result
            print(executable, arguments, repr(result.stdout))


if __name__ == "__main__":
    main()
