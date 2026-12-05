"""String return ABI accepts prepared paths that all return or throw."""
from pathlib import Path
import sys
import tempfile

if '--llvm' in sys.argv:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = r'''
function select_text(string $key):string {
    switch ($key) {
        case "first": return "A\0B";
        case "bad": throw Exception::make("bad key");
        default: return $key;
    }
}
function fallback():string {return select_text("other");}
class Guard {public function __destruct(){echo "D";}}
function snapshot(string $value):string {
    try {
        $guard=new Guard();
        try {return $value;} finally {$value.="!";echo "I";}
    } finally {echo "O";}
}
function interrupted(string &$value):string {
    try {return $value;} finally {$value.="!";throw Exception::make("stop");}
}
'''
main = r'''
echo select_text("first"),fallback();
try {echo select_text("bad");} catch(Exception $e) {echo $e->get_message();}
$original="0123456789abcdef0123456789abcdef\0tail";
echo "|",snapshot($original),"|",$original,"|";
try {echo interrupted($original);} catch(Exception $e) {echo $e->get_message(),$original;}
return 8;
'''
edit = api.replace(r'A\0B', r'Q\0Z')
invalid = edit.replace('default: return $key;', '')
original = b'0123456789abcdef0123456789abcdef\0tail'
suffix = b'|IDO' + original + b'|' + original + b'|stop' + original + b'!'
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': main, 'api': api}, [
        (None, None, b'A\0Botherbad key'+suffix), ('api', edit, b'Q\0Zotherbad key'+suffix),
        ('api', invalid, 'Non-void function requires a value return'), ('api', edit, b'Q\0Zotherbad key'+suffix)],
        **({'rebuilt': {1: ['api'], 3: []}} if '--llvm' in sys.argv else {}))
