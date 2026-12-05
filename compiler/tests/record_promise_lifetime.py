"""Inspect moved-from payloads when an inline record crosses a finally or task boundary."""
from pathlib import Path
import tempfile
import sys

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

model = '''
struct R {
    public string $s="long heap backed string value";
    public function __destruct(){echo "D",strlen($this->s);}
}
function build():R {$v R;return $v;}
'''
api = '''
function counted(int $count):R {
    $v R;
    while ($count>0){if ($count===1){return $v;} $count--;}
    return $v;
}
function choose(bool $local):R {$v R; if ($local) {return $v;} return build();}
function saved():R {try {return build();} finally {echo "S";}}
async function plain():R {return build();}
async function pending():R {try {return build();} finally {await async_sleep_ms(1); echo "F";}}
'''
entry = '''
{ $v=counted(2);echo "N",strlen($v->s); }
{ $v=choose(true);echo "V",strlen($v->s); }
{ $v=saved();echo "V",strlen($v->s); }
{ $v=async_wait(plain());echo "V",strlen($v->s); }
{ $v=await pending();echo "V",strlen($v->s); }
return 8;
'''
expected = b'N29D29D0V29D29SD0V29D29D0D0V29D29FD0D0D0V29D29'
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': entry, 'api': api, 'model': model}, [
        (None, None, expected),
        ('api', api.replace('echo "F"', 'echo "X"'), expected.replace(b'F', b'X')),
        (None, None, expected.replace(b'F', b'X')),
    ], **({'restart_before': (1,), 'rebuilt': {1: ['api'], 2: []}} if llvm else {}))
