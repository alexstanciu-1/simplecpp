"""Check class-owned result delivery and cleanup across ordinary source units."""

import argparse
from pathlib import Path
import subprocess


EXPECTED = (
    b"M7|P0|8|M-1|caught-original|M9|inner|D9|caught-cancel|outer|8|"
    b"M10|late|D10|caught-arg|D8|drops=3\n"
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("program", nargs="+", type=Path)
    for program in parser.parse_args().program:
        result = subprocess.run([program.resolve()], capture_output=True, timeout=5)
        assert (result.returncode, result.stdout, result.stderr) == (0, EXPECTED, b""), result
        print(program, repr(result.stdout))


if __name__ == "__main__":
    main()
