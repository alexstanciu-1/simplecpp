"""Run one retained-versus-fresh shared-body fixture in an isolated workspace."""
import argparse
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory


parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument('fixture', choices=('local', 'member', 'collection', 'call', 'projection', 'effect'))
parser.add_argument('--sdk', required=True, type=Path)
args = parser.parse_args()
fixture = Path(__file__).with_name(f'shared_{args.fixture}_edits.php')
with TemporaryDirectory(prefix='shared-edit-') as folder:
    subprocess.run(['php', fixture, folder, args.sdk.resolve()], check=True,
                   env={**os.environ, 'XDEBUG_MODE': 'off'})
