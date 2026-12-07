"""An incomplete literal releases its first owner and skips all later elements."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import guard, memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

provider = '''
class Item {
    public int $n;
    public function __destruct(){echo "D",$this->n;}
}
function item(int $n,int $d):Item {
    echo "M",$n;
    $value=new Item();$value->n=$n;$checked=6/$d;
    return $value;
}
function items(int $d):vector<Item> {return [item(1,1),item(2,$d),item(3,1)];}
'''
main = '$v=items(1);echo "V",$v[0]->n,$v[1]->n,$v[2]->n;return 8;'
with tempfile.TemporaryDirectory() as directory:
    work = Path(directory)
    options = dict(executable_prefix=memcheck_prefix(work)) if llvm else {}
    guard(work, 'php', 'partial', provider + main.replace('items(1)', 'items(0)'),
          'division_by_zero', expected_stdout=b'M1M2D2D1', **options)
    revisions(work, 'php', dict(main=main, provider=provider),
              [(None, None, b'M1M2M3V123D3D2D1'),
               ('provider', provider.replace('item(3,1)', 'item(4,1)'), b'M1M2M4V124D4D2D1'),
               ('provider', provider, b'M1M2M3V123D3D2D1'), (None, None, b'M1M2M3V123D3D2D1')],
              **options, **(dict(restart_before=(2,), rebuilt={1: ['provider'], 2: ['provider'], 3: []}) if llvm else {}))
