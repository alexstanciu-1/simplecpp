"""Python membership consumes the needle once and keeps a projected collection live through the scan."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import revisions

api = '''
class Probe {
    public mixed $m;public mixed $mapping;public int $n;public vector<int> $nums;public hash<int,int> $prices;
    public function __destruct(){echo "D",$this->n;}
}
function item(int $n):Probe {
    $p=new Probe();$p->n=$n;$p->m=$n;$p->mapping=[1];$p->nums[]=1;$p->prices[1]=7;return $p;
}
function empty_slot():vector<?Probe> { $v vector<?Probe> = [null]; return $v; }
function fail_group():vector<Probe> {echo "G";throw Exception::make("group");}
function fail_arm():int {echo "F";throw Exception::make("stop");}
function arm():int {echo "A";return 4;}
'''
checks = '''
def check() -> int:
    return arm() if item(1).n in item(2).nums else 9
def literal() -> int:
    return arm() if 1 in item(3).nums else 9
def missing() -> int:
    return arm() if item(4).n not in item(5).prices else 9
def ordered() -> int:
    return arm() if item(1).n < item(2).n < item(3).n else 9
def early() -> int:
    return arm() if item(2).n < item(1).n < item(3).n else 9
def chained() -> int:
    return arm() if item(0).n < item(1).n in item(3).nums else 9
def boxed_key() -> int:
    return arm() if item(1).m not in item(2).mapping else 9
def boxed_literal() -> int:
    return arm() if 0 in item(3).mapping else 9
def boxed_equal() -> int:
    return arm() if item(4).m != item(5).m else 9
def present() -> int:
    return arm() if 1 in item(6).prices else 9
def thrown() -> int:
    return fail_arm() if 1 in item(8).nums else 7
def scalars() -> int:
    nums: vector<int> = [1, 9007199254740993]
    words: vector<string> = ["away", "here"]
    flags: vector<bool> = [False, True]
    fractions: vector<float> = [2.5, 9007199254740992.0]
    if 1.0 not in flags or 2 in flags or 2.5 not in fractions or 9007199254740993 in fractions:
        return 6
    return 8 if True in nums and 1.0 in nums and 9007199254740992.0 not in nums and "here" in words else 7
def disjoint() -> int:
    words: vector<string> = ["4"]
    return 8 if item(9) not in item(0).nums and None not in item(7).nums and 4 not in words else 7
def owners() -> int:
    first: Probe = item(1)
    same: Probe = first
    other: Probe = item(1)
    group: vector<Probe> = [first]
    return 8 if same in group and other not in group and None not in group and None in empty_slot() else 7
def owner_throw() -> int:
    return 8 if item(6) in fail_group() else 7
def boxed() -> int:
    row: mixed = [2, 4]
    pair: dynamic = (3, 5)
    return 8 if 4 in row and 0 not in row and 5 in pair else 7
'''
entry = 'echo check(),"|",literal(),"|",missing(),"|",present(),"|",ordered(),"|",early(),"|",chained(),"|",boxed_key(),"|",boxed_literal(),"|",boxed_equal();return 8;'
entry = entry.replace('return 8;', 'echo "|",scalars(),boxed(),"|",disjoint(),"|",owners(),"|"; try {echo owner_throw();} catch(Exception $e) {echo $e->get_message(),"|";} try {echo thrown();} catch(Exception $e) {echo $e->get_message();} return 8;')
changed = api.replace('nums[]=1', 'nums[]=4').replace('prices[1]', 'prices[4]')
base = b'D1D2A4|AD34|D4D5A4|AD64|D1D2D3A4|D2D19|D0D1D3A4|D1D2A4|AD34|D4D5A4'
updated = b'D1D29|D39|D4D59|D69|D1D2D3A4|D2D19|D0D1D39|D1D2A4|AD34|D4D5A4'
base += b'|88|D0D9D78|D1D18|GD6group|FD8stop'
updated += b'|88|D0D9D78|D1D18|GD6group|D87'
edits = [(None, None, base), ('ops', changed, updated)]
if llvm:
    edits.extend([('ops', api, base), (None, None, base)])
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits, support_sources={'checks.py': checks},
              **({'restart_before': (2,), 'rebuilt': {1: ['ops'], 2: ['ops'], 3: []}, 'executable_prefix': memcheck_prefix(work)} if llvm else {}))
