"""Cross-file reads of prepared scalar constants outside switch and match labels."""
from pathlib import Path
import sys
import tempfile

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

constants = '''
const byte MASK=255;
const int32 OFFSET=-2147483648;
const uint32 CEILING=4294967295;
const bool ENABLED=true;
const float64 FACTOR=2.5;
struct Policy {public const byte FIRST=true;}
'''
reader = '''
function report():void {
    echo (int)MASK,",",(int)OFFSET,",",(int)CEILING,",",(int)ENABLED,",",(int)(FACTOR*2.0),",",(int)Policy::FIRST;
}
'''
output = b'255,-2147483648,4294967295,1,5,1'
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'constants': constants, 'reader': reader, 'main': 'report(); return 8;'}, [
        (None, None, output), ('constants', constants.replace('2.5', '4.5'), output.replace(b',5,', b',9,')),
        (None, None, output.replace(b',5,', b',9,'))],
        support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'},
        **({'rebuilt': {1: ['reader'], 2: []}} if '--llvm' in sys.argv else {}))
