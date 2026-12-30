"""Check direct scalar, nullable, and packed boxed diagnostics."""

import argparse
from pathlib import Path
import subprocess


SCALARS = (
    b'int(-9223372036854775808)\nu|int(14695981039346656037)\n'
    b'i|int(-32768)\nint(65535)\nint(-128)\nint(4294967295)\n'
    b'float(-0)\nfloat(1e-04)\nbool(false)\nbool(true)\n'
    b'string(44) "a\x00b: heap-backed text after an embedded null"\nstring(0) ""\n'
    b'NULL\nn|NULL\no|NULL\no|int(-32768)\nNULL\nint(65535)\n'
    b'NULL\nbool(false)\nfloat(-0)\nNULL\nNULL\nstring(0) ""\nstring(3) "v\x00x"\n'
)
BOXES = (
    b'array(0) {\n}\n'
    b'array(2) {\n  ["second"]=>\n  string(3) "x\x00y"\n  ["first"]=>\n  int(3)\n}\n'
    b'm|array(4) {\n  ["z"]=>\n  bool(false)\n  [7]=>\n  string(3) "a\x00b"\n'
    b'  ["nested"]=>\n  array(3) {\n    [0]=>\n    bool(true)\n    [1]=>\n    NULL\n    [2]=>\n    float(1e-04)\n  }\n'
    b'  ["01"]=>\n  int(12)\n}\n'
    b'd|object(dynamic)(3) {\n  [7]=>\n  string(3) "one"\n  ["word"]=>\n  bool(false)\n'
    b'  ["nested"]=>\n  object(dynamic)(3) {\n    [0]=>\n    bool(true)\n    [1]=>\n    NULL\n    [2]=>\n    float(1e-04)\n  }\n'
    b'}\nNULL\nstring(3) "v\x00x"\n'
    b'object(dynamic)(3) {\n  ["self"]=>\n  *RECURSION*\n'
    b'  ["first"]=>\n  object(dynamic)(1) {\n    ["label"]=>\n    string(1) "x"\n  }\n'
    b'  ["second"]=>\n  object(dynamic)(1) {\n    ["label"]=>\n    string(1) "x"\n  }\n'
    b'}\n'
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--scalar', action='append', type=Path, default=[])
    parser.add_argument('--boxed', action='append', type=Path, default=[])
    args = parser.parse_args()
    if not (args.scalar or args.boxed):
        parser.error('pass at least one --scalar or --boxed executable')
    for paths, expected in ((args.scalar, SCALARS), (args.boxed, BOXES)):
        for path in paths:
            result = subprocess.run([path.resolve()], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
            print(path, 'matched')


if __name__ == '__main__':
    main()
