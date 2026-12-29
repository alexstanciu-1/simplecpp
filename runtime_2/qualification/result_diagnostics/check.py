"""Check counted Result diagnostics and typed rethrow over ordinary source units."""

import argparse
from pathlib import Path
import subprocess


def success(value):
    return b'object(result)(1) {\n  ["success"]=>\n  ' + value + b'\n}\n'


def failure(name, message, file, line):
    def text(value):
        return b'string(%d) "%s"\n' % (len(value), value)

    return (
        b'object(result)(1) {\n  ["failure"]=>\n  object(%s)(3) {\n' % name
        + b'    ["message"]=>\n    ' + text(message)
        + b'    ["file"]=>\n    ' + text(file)
        + b'    ["line"]=>\n    int(%d)\n  }\n}\n' % line
    )


EXPECTED = (
    success(b'int(0)')
    + failure(b'BookingFailure', b'Exception', b'result_diagnostics/main.phs', 1)
    + success(b'string(3) "a\x00b"')
    + failure(b'Exception', b'root\x00error', b'result_diagnostics/producer.phs', 18)
    + b''.join(success(b'float(' + value + b')') for value in (b'-0', b'1e-05', b'1e-04', b'1e+05', b'10000'))
    + b'original\n'
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('program', nargs='+', type=Path)
    for program in parser.parse_args().program:
        for arguments, expected in (([], EXPECTED), (['identity'], b'original\n')):
            result = subprocess.run([program.resolve(), *arguments], capture_output=True, timeout=5)
            assert (result.returncode, result.stdout, result.stderr) == (0, expected, b''), result
            print(program, arguments, repr(result.stdout))


if __name__ == '__main__':
    main()
