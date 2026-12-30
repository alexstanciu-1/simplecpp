"""Check direct nominal dumps and producer cleanup through ordinary source units."""

import argparse
from pathlib import Path
import subprocess


def child(indent):
    return (
        b'object(Child)(2) {\n'
        + indent + b'  ["a"]=>\n'
        + indent + b'  int(1)\n'
        + indent + b'  ["label"]=>\n'
        + indent + b'  string(44) "a\x00b: heap-backed text after an embedded null"\n'
        + indent + b'}\n'
    )


EXPECTED = (
    b'point|object(Point)(2) {\n  ["n"]=>\n  int(7)\n  ["ok"]=>\n  bool(true)\n}\n'
    b'NULL\n'
    b'object(Point)(2) {\n  ["n"]=>\n  int(12)\n  ["ok"]=>\n  bool(false)\n}\n'
    b'NULL\n'
    b'child|' + child(b'')
    + b'D|child|object(Base)(1) {\n  ["a"]=>\n  int(1)\n}\n'
    b'object(Pair)(2) {\n  ["left"]=>\n  ' + child(b'  ')
    + b'  ["right"]=>\n  ' + child(b'  ')
    + b'}\nD|done'
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('program', nargs='+', type=Path)
    for program in parser.parse_args().program:
        for arguments, expected in (([], EXPECTED), (['fail'], b'start|point|producer failed|end')):
            result = subprocess.run([program.resolve(), *arguments], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
            print(program, arguments, repr(result.stdout))


if __name__ == '__main__':
    main()
