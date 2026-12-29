"""Qualify synchronous managed record returns through an installed LLVM 2 SDK."""

import argparse
import json
import os
from pathlib import Path
import shutil
import subprocess
import tempfile


EXPECTED = (
    b'finally|Dmade|Dlate|caught:prior|finally|Dlate|105|'
    b'inner|outer|Dmade|instead:prior|inner|outer|factory:prior|'
    b'inner|outer|105|Dmade|Dmade|Dprio|'
)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path, help='path to the staged SDK')
    args = parser.parse_args()
    launcher = (args.sdk / 'scpp').resolve()
    fixture = Path(__file__).with_name('main.phs')
    with tempfile.TemporaryDirectory(prefix='scpp-record-finally-') as scratch:
        project = Path(scratch)
        shutil.copyfile(fixture, project / 'main.phs')
        (project / 'module.json').write_text(json.dumps({
            'name': 'record-finally-return',
            'entry': 'main.phs',
            'general_api': True,
            'sources': ['main.phs'],
        }))
        for profile, flags in [('debug', []), ('release', ['--release'])]:
            result = subprocess.run(
                [launcher, 'run', project, *flags], capture_output=True,
                env=os.environ | {'XDEBUG_MODE': 'off'}, timeout=15,
            )
            assert (result.returncode, result.stdout, result.stderr) == (0, EXPECTED, b''), (profile, result)
    print('Protected synchronous record returns passed in Debug and Release.')


if __name__ == '__main__':
    main()
