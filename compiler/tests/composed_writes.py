"""Assignment and update snapshots, continued destinations and partial commits."""
import argparse
import os
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions
from writable_inline_paths import llvm


CASES = {
    'writes': b'5:7:11:12|17:17:19:19:19|10:12:15:19:19:20:4|20:3:4:6|F22:17',
    'values': b'PPP5:8:10:11|c:cd:cd|x:y|5:7:8|2.5:2.5:3.5|R4:5:6|9:2|5:4|5:4|4:3:abc|foobar:foobar',
}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('case', choices=(*CASES, 'edits'))
    args = parser.parse_args()
    with TemporaryDirectory(prefix='composed-writes-') as tmp:
        if args.case == 'edits':
            command = [os.getenv('PHP_EXECUTABLE', 'php'), Path(__file__).with_name('composed_write_edits.php'), tmp]
            subprocess.run(command + ([args.sdk.resolve()] if args.sdk else []), check=True)
        else:
            source = Path(__file__).with_name(f'composed_{args.case}.phs').read_text()
            expected = CASES[args.case]
            if args.sdk:
                llvm(Path(tmp), args.sdk.resolve(), source, (8, expected, b''))
            else:
                revisions(Path(tmp), 'php', {'main': source}, [(None, None, expected)])
