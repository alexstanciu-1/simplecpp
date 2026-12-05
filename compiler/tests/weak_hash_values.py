"""Identity keys retain their allocation while weak hash values observe expiry across copies."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
else:
    from collection_goal_native import revisions

api = '''
struct Point {public int $n=7;}
struct Index {public hash<weak<Point>,string> $named;}
function observe(shared<Point> $p):hash<weak<Point>,string> {
    $rows hash<weak<Point>,string>=["item"=>weak($p)];return $rows;
}
function lookup(hash<weak<Point>,string> $rows):int {
    $seen=lock($rows["item"]);if($seen){return $seen->n;}return -1;
}
'''
entry = '''
$p=new Point();$key=new Point();$wk=weak($key);
$index Index;$index->named=observe($p);$copy=$index;
$index->named->clear();echo lookup($copy->named);
$byId hash<weak<Point>,uint32>=[];$id uint32=4294967295;$byId[$id]=weak($p);
$byNumber hash<weak<Point>,int>=[];$byNumber[]=weak($p);
$byKey hash<weak<Point>,shared<Point>>=[];$byKey[$key]=weak($p);
$nested vector<hash<weak<Point>,string>>=[];$nested[]=$copy->named;
if(lock($byId[$id]) && lock($byNumber[0]) && lock($byKey[$key])){echo "L";}
$p=null;echo lookup($copy->named),lookup($nested[0]);
if(!lock($byId[$id]) && !lock($byNumber[0]) && !lock($byKey[$key])){echo "E";}
foreach($byNumber as $watch){if(!$watch->is_empty()){echo "W";}}
$key=null;if(lock($wk)){echo "K";}$byKey->clear();if(!lock($wk)){echo "X";}
return 8;
'''
manifest = {'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'}
base = b'7L-1-1EWKX'
changed = b'9L-1-1EWKX'
edits = [(None, None, base)]
if llvm:
    edits.extend([('api', api.replace('$n=7', '$n=9'), changed), (None, None, changed)])
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'main': entry, 'api': api}, edits, support_sources=manifest,
              **({'restart_before': (1,), 'rebuilt': {1: ['api'], 2: []}} if llvm else {}))
