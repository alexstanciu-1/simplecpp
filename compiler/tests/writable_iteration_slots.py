"""Borrowed slots preserve writes through continue, break and exception edges."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions, memcheck_prefix
else:
    from collection_goal_native import revisions

provider = '''
struct Rate {public int $price=4;}
function suffix(string &$s):void {$s.="!";}
function visit(vector<string> &$names,vector<Rate> &$rates,vector<float> &$scores):void {
    foreach ($names as $key=>&$s) {$key=99;suffix($s);continue;}
    foreach ($rates as &$r) {$r->price=9;break;}
    foreach ($scores as &$n) {$n=2.5;throw new Exception("stop");}
}
'''
entry = '''
$r Rate;$rates vector<Rate>=[$r];$saved=$rates;$names vector<string>=["a","b"];
$scores vector<float>=[1.0];try {visit($names,$rates,$scores);} catch(Exception $e){echo $e->get_message();}
echo $names[0],$names[1],$rates[0]->price,$saved[0]->price;if ($scores[0]===2.5){echo "F";}return 8;
'''
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    expected = b'stopa!b!94F'
    edits = [(None, None, expected), ('provider', provider.replace('"!"', '"?"'), expected.replace(b'!', b'?')),
             ('provider', provider, expected), (None, None, expected),
             ('provider', provider.replace('suffix($s);', '$names[]="x";'), 'during writable foreach'),
             ('provider', provider, expected)]
    revisions(work, 'php', dict(main=entry, provider=provider), edits if llvm or '--all-edits' in sys.argv else edits[:1],
              **({'restart_before': (2,), 'rebuilt': {1: ['provider'], 2: ['provider'], 3: []},
                  'executable_prefix': memcheck_prefix(work)} if llvm else {}))
