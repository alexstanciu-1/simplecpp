"""Compile the weak key and cache-lifetime contract through the project frontend."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

source = Path(__file__).with_suffix('.phs').read_text()
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(main=source), [(None, None, b'')])
