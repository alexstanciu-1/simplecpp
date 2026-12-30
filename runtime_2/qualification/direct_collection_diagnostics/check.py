"""Check borrowed typed collection diagnostics and producer unwinding."""

import argparse
from pathlib import Path
import subprocess


WORDS = (
    b'array(2) {\n  [0]=>\n  string(3) "a\x00b"\n'
    b'  [1]=>\n  string(43) "this heap-backed text outlives the producer"\n}\n'
)
SCORES = (
    b'array(3) {\n  ["second"]=>\n  int(21)\n  ["a\x00b"]=>\n  int(30)\n'
    b'  ["first"]=>\n  int(40)\n}\n'
)
EMPTY = b'array(0) {\n}\n'


def nested(value):
    first, *lines = value.splitlines(keepends=True)
    return first + b''.join(b'  ' + line for line in lines)


EXPECTED = (
    b'array(2) {\n  [0]=>\n  int(17)\n  [1]=>\n  int(-4)\n}\n'
    b'V|' + WORDS + b'H|' + SCORES
    + b'array(2) {\n  [17]=>\n  int(20)\n  [-5]=>\n  int(30)\n}\n'
    b'array(2) {\n  [-5]=>\n  int(30)\n  [17]=>\n  int(40)\n}\n'
    b'array(2) {\n  [0]=>\n  bool(false)\n  [1]=>\n  bool(true)\n}\n'
    b'array(2) {\n  [0]=>\n  float(-0)\n  [1]=>\n  float(1e-04)\n}\n'
    + EMPTY + EMPTY
    + b'V|object(Packet)(2) {\n  ["words"]=>\n  ' + nested(WORDS)
    + b'  ["scores"]=>\n  ' + nested(SCORES)
    + b'}\nNULL\n' + EMPTY + WORDS
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('program', type=Path, nargs='+')
    for program in parser.parse_args().program:
        for arguments, expected in (([], EXPECTED), (['fail'], b'start|V|producer failed|end')):
            result = subprocess.run([program.resolve(), *arguments], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
            print(program, arguments, 'matched')


if __name__ == '__main__':
    main()
