"""A provider can lose its private-reader proof without invalidating the caller."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

fixture = Path(__file__).parent / 'fixtures/lowered_ir/private_readers'
sources = {source.stem: source.read_text() for source in fixture.glob('*.phs')}
reader = sources['reader']
edits = [
    (None, None, b'2:2:468:M6:9'),
    ('reader', reader.replace('return count($items);', 'clean($items);return count($items);'), b'0:0:468:M6:9'),
    ('reader', reader.replace('return count($items);', 'clean($items);throw new Exception("stop");'), b'E:E:468:M6:9'),
    ('reader', None, None),
    ('reader', reader, b'2:2:468:M6:9'),
]
with TemporaryDirectory(prefix='scpp-ir-private-readers-') as folder:
    revisions(Path(folder), 'php', sources, edits, compiler_options=('--ir-cpp',), unaffected_source='main.phs', unaffected_revisions={1, 2})
