"""Known kind tests still evaluate calls once, preserve throws, and consume vector results."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

api = """
function sample():int {echo "I";return 7;}
function items():vector<int> {echo "V";return [2,3];}
class Cut extends Exception {}
function failure():int {echo "F";throw new Cut();}
"""
main = """
if(is_int(sample())){echo "1";}
if(!is_string(sample())){echo "2";}
if(is_array(items())){echo "3";}
if(is_null(null)){echo "4";}
try {if(is_float(failure())){echo "bad";}} catch(Cut $e){echo "C";}
return 8;
"""
with tempfile.TemporaryDirectory() as work:
    initial = b'I1I2V34FC'
    edited = initial.replace(b'I', b'X')
    revisions(Path(work), 'php', {'ops': api, 'main': main}, [
        (None, None, initial), ('ops', api.replace('"I"', '"X"'), edited), (None, None, edited),
    ], **({'executable_prefix': memcheck_prefix(work), 'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
