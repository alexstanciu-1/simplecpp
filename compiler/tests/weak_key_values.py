"""Cross-backend weak identity value and lifetime contract."""
import argparse
import os
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions


def llvm(work, sdk, source, expected):
    (work / 'module.json').write_text('{"name":"app","general_api":true}')
    (work / 'main.phs').write_text(source)
    result = subprocess.run([sdk / 'scpp', 'run', work], capture_output=True)
    assert (result.returncode, result.stdout, result.stderr) == expected, result


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('--edits', action='store_true')
parser.add_argument('--sdk', type=Path)
args = parser.parse_args()
source = Path(__file__).with_suffix('.phs').read_text()
expected = b'ADBSDEC9T42:4294967299'
with TemporaryDirectory(prefix='weak-key-values-') as tmp:
    if args.edits:
        command = [os.getenv('PHP_EXECUTABLE', 'php'), Path(__file__).with_name('weak_key_edits.php'), tmp]
        subprocess.run(command + ([args.sdk.resolve()] if args.sdk else []), check=True)
    elif args.sdk:
        llvm(Path(tmp), args.sdk.resolve(), source, (8, expected, b''))
    else:
        revisions(Path(tmp), 'php', {'main': source}, [(None, None, expected)])
