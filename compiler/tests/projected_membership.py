"""Python membership consumes the needle once and keeps a projected collection live through the scan."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import revisions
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
'''
entry = 'echo check(),"|",literal(),"|",missing(),"|",present(),"|",ordered(),"|",early(),"|",chained(),"|",boxed_key(),"|",boxed_literal(),"|",boxed_equal();return 8;'
changed = api.replace('nums[]=1', 'nums[]=4').replace('prices[1]', 'prices[4]')
base = b'D1D2A4|AD34|D4D5A4|AD64|D1D2D3A4|D2D19|D0D1D3A4|D1D2A4|AD34|D4D5A4'
updated = b'D1D29|D39|D4D59|D69|D1D2D3A4|D2D19|D0D1D39|D1D2A4|AD34|D4D5A4'
edits = [(None, None, base), ('ops', changed, updated)]
if llvm:
    edits.append((None, None, updated))
with tempfile.TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'ops': api, 'main': entry}, edits, support_sources={'checks.py': checks},
              **({'restart_before': (1,), 'rebuilt': {1: ['ops'], 2: []}} if llvm else {}))
