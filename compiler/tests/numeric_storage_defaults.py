"""Prepared scalar conversions apply to initial field and namespace storage."""
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = '''
global $quota int=true;
struct Entry {public int $price="42"; public int $enabled=true; public float $rate=2;}
function quota():int {return $quota;}
'''
entry = '$a Entry;$b=$a;$a->price=1;echo $a->price,",",$b->price,",",$b->enabled,",",(int)$b->rate,",",quota();return 8;'
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': entry, 'model': model}, [
        (None, None, b'1,42,1,2,1'),
        ('model', model.replace('"42"', '"81"').replace('int=true', 'int=false'), b'1,81,1,2,0'),
        (None, None, b'1,81,1,2,0')], **({'rebuilt': {1: ['model'], 2: []}} if '--llvm' in sys.argv else {}))
