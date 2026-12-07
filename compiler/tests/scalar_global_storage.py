"""Static initializer edits rebuild the defining unit; readers import one mutable slot."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

model = r'''class Ledger {public static int $amount=4;public static byte $tag=255;
    public static float $rate=2.5;public static bool $enabled=true;
    public static string $label="012345678901234567890123456789\0A";
    public static dynamic $row;}'''
reader = '''function read_amount():int {return Ledger::$amount;}
function bump():int {Ledger::$amount+=10;return Ledger::$amount;}
function replace_label():void {Ledger::$label="new";
    $row dynamic={"n":1};Ledger::$row=$row;Ledger::$row["n"]=4;}
function apply():void {Ledger::$amount+=bump();}'''
entry = '''echo read_amount(),"/";apply();echo read_amount(),"/",Ledger::$tag;
    if (Ledger::$enabled && Ledger::$rate===2.5){echo "F",is_null(Ledger::$row),false,Ledger::$rate;}$saved string=Ledger::$label;replace_label();
    echo $saved,strlen(Ledger::$label),Ledger::$label,(int)Ledger::$row["n"];return 8;'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    tail = b"12.5012345678901234567890123456789\0A3new4"
    edits = [(None, None, b'4/18/255F' + tail), ('model', model.replace('amount=4', 'amount=7').replace('789\\0A','789\\0B'), b'7/24/255F' + tail.replace(b'\0A', b'\0B')),
             ('model', model, b'4/18/255F' + tail), (None, None, b'4/18/255F' + tail),
             ('model', model.replace('public static byte', 'private static byte'), 'private static property'),
             ('model', model, b'4/18/255F' + tail)]
    revisions(work, 'php', dict(main=entry, reader=reader, model=model), edits,
              **({'executable_prefix': memcheck_prefix(work), 'restart_before': (2,), 'rebuilt': {1: ['model'], 2: ['model'], 3: []}} if llvm else {}))
