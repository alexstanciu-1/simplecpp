"""Check borrowed record elements and authored lifetime through typed dump visits."""

import argparse
from pathlib import Path
import subprocess


def collection(first, second, depth=0):
    indent = b'  ' * depth

    def element(key, number, truth):
        return (
            indent + b'  [' + key + b']=>\n'
            + indent + b'  object(Point)(2) {\n'
            + indent + b'    ["n"]=>\n'
            + indent + b'    int(%d)\n' % number
            + indent + b'    ["ok"]=>\n'
            + indent + b'    bool(' + truth + b')\n'
            + indent + b'  }\n'
        )

    return b'array(2) {\n' + element(first, 7, b'true') + element(second, 12, b'false') + indent + b'}\n'


RECORDS = (
    b'V|' + collection(b'0', b'1')
    + b'V|H|' + collection(b'"second"', b'"first\x00key"')
    + b'object(Packet)(2) {\n  ["points"]=>\n  ' + collection(b'0', b'1', 1)
    + b'  ["labels"]=>\n  ' + collection(b'"second"', b'"first\x00key"', 1) + b'}\n'
)
MANAGED = (
    b'D7|V|array(1) {\n  [0]=>\n  object(Entry)(2) {\n    ["id"]=>\n    int(7)\n'
    b'    ["text"]=>\n    string(44) "a\x00b: heap-backed text within a copied record"\n'
    b'  }\n}\nstored|7|D7|D7|end|3'
)


def shared_leaves(first, second):
    value = (
        b'    ["id"]=>\n    int(7)\n'
        b'    ["text"]=>\n    string(25) "a\x00b: owner with heap text"\n  }\n'
    )
    header = b']=>\n  object(Leaf)(2) {\n'
    return b'array(2) {\n  [' + first + header + value + b'  [' + second + header + value + b'}\n'


OWNERS = shared_leaves(b'0', b'1') + shared_leaves(b'"two"', b'"one\x00key"') + b'F|done|D7|'


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--records', type=Path, action='append', default=[])
    parser.add_argument('--managed', type=Path, action='append', default=[])
    parser.add_argument('--owners', type=Path, action='append', default=[])
    args = parser.parse_args()
    if not (args.records or args.managed or args.owners):
        parser.error('pass at least one --records, --managed, or --owners executable')
    for paths, regular, failure in (
        (args.records, RECORDS, b'start|V|producer failed|end'),
        (args.managed, MANAGED, b'D7|D7|D7|producer failed|end|3'),
        (args.owners, OWNERS, b'producer failed|F|done|D7|'),
    ):
        for path in paths:
            for argv, expected in (([], regular), (['fail'], failure)):
                result = subprocess.run([path.resolve(), *argv], capture_output=True, timeout=5)
                assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
                print(path, argv, 'matched')


if __name__ == '__main__':
    main()
