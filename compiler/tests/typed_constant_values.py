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
struct Policy {public const byte FIRST=true;public const string LABEL="A\\0B";}
'''
reader = '''
function report():void {
    echo (int)MASK,",",(int)OFFSET,",",(int)CEILING,",",(int)ENABLED,",",(int)(FACTOR*2.0),",",(int)Policy::FIRST,Policy::LABEL;
}
'''
output = b'255,-2147483648,4294967295,1,5,1A\0B'
factor_edit = constants.replace('2.5', '4.5')
factor_output = output.replace(b',5,', b',9,')
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'constants': constants, 'reader': reader, 'main': 'report(); return 8;'}, [
        (None, None, output), ('constants', factor_edit, factor_output),
        (None, None, factor_output),
        ('constants', factor_edit.replace('LABEL', 'OTHER'), 'LABEL'),
        ('constants', factor_edit.replace('A\\0B', 'C\\0D'),
         factor_output.replace(b'A\0B', b'C\0D'))],
        support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'},
        **({'restart_before': (3,), 'rebuilt': {1: ['reader'], 2: [], 4: ['reader']}} if '--llvm' in sys.argv else {}))
