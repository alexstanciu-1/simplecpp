"""Verify interface key retirement publishes a consistent cache before destructors run."""

import argparse
from pathlib import Path
import shutil
import sys

HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE.parent))
from owned_text_startup.check import built, observe, process
from ordinal_check import verify_retirement

CASES = (
    ([], b'seed:1:true|expire:0:true|seen:0|inner:0|1|end\nretired:true:true:true|'),
    (['neighbor'], b'seed:2:true|expire:0:true|seen:0|inner:second drop|1|1|end\nretired:true:true:true|'),
)


def verify(sdk, work):
    app = work / 'reentrant'
    shutil.copytree(HERE / 'reentrant', app)
    for mode in ('debug', 'release'):
        executable, generated, receipt = built(sdk, app, mode)
        observed, env = observe(generated, receipt, work / (mode + '_allocator'))
        for args, expected in CASES:
            assert process([executable, *args]) == (0, expected, b'')
            status, stdout, stderr = process([observed, *args], env=env)
            assert (status, stdout) == (0, expected), (status, stdout, stderr)
            verify_retirement(stderr)
        print(f'{mode}: key destructor sees the committed erase and recursive prune counts only rows it removes.')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('work', type=Path)
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.work.resolve())
