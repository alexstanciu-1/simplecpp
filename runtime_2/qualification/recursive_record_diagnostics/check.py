"""Check native and installed recursive nominal diagnostics byte for byte."""

import argparse
from pathlib import Path
import subprocess


ROOT_HEADER = (b'  ["id"]=>\n  int(1)\n  ["text"]=>\n  string(4) "root"\n')
CHILD_HEADER = (b'  ["id"]=>\n  int(2)\n  ["text"]=>\n'
                b'  string(30) "a\x00b: descendant with heap text"\n')
LEFT = b'  ["left"]=>\n'
RIGHT = b'  ["right"]=>\n'
CYCLE = b'  *RECURSION*\n'
ABSENT = b'  NULL\n'


def nested(value):
    return b''.join(b'  ' + line for line in value.splitlines(keepends=True))


def node(fields):
    return b'object(Node)(4) {\n' + fields + b'}\n'


def expected():
    child = node(CHILD_HEADER + LEFT + CYCLE + RIGHT + ABSENT)
    root = node(ROOT_HEADER + LEFT + nested(child) + RIGHT + nested(child))
    revisited_root = node(ROOT_HEADER + LEFT + CYCLE + RIGHT + CYCLE)
    from_child = node(CHILD_HEADER + LEFT + nested(revisited_root) + RIGHT + ABSENT)
    return b'before|' + root + b'second|' + from_child + b'F|done|D2|D1|'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('paths', type=Path, nargs='+')
    for path in parser.parse_args().paths:
        run = subprocess.run([path.resolve()], capture_output=True, timeout=5)
        assert (run.returncode, run.stdout, run.stderr) == (0, expected(), b''), (path, run)
        print(path, 'matched')


if __name__ == '__main__':
    main()
