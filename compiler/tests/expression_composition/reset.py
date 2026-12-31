"""Check managed map reset independently of clear and of authored callback support."""
import argparse
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from run import run


NESTED = """
struct Detail {
    public string $name="a rather long string that lives outside inline storage";
    public int $id=4;
}
struct Row {
    public Detail $first;
    public Detail $second;
    @drop@
}
$row Row;
$map hash<Row,string> = [];
$map["a"]=$row;
$row->first->id=7;
$map["b"]=$row;
echo $map["a"]->second->id;
@reset@
echo "|",count($map);
return 8;
"""

# The last strong reference to Item belongs to the displaced table. Its
# destructor must see an empty table and its insertion must survive clean.
REENTRY = """
class Group { public hash<Row,string> $items; }
class Item {
    public ?Group $parent=null;
    public function __destruct() {
        $group=$this->parent;
        if ($group !== null) {
            echo "D",count($group->items);
            $fresh Row;
            $fresh->n=9;
            $group->items["new"]=$fresh;
        }
    }
}
struct Row { public ?Item $item; public int $n=1; }
function fill(Group $group):void {
    $old Row;
    $item=new Item();
    $item->parent=$group;
    $old->item=$item;
    $group->items["old"]=$old;
}
function reset_items(hash<Row,string> &$items):void {
    $alias =& $items;
    clean($alias);
    echo ":",count($items);
}
$group=new Group();
fill($group);
reset_items($group->items);
echo ":",$group->items["new"]->n;
return 8;
"""


def denied(sdk, source):
    # The staged composed reset grant requires callback-free retirement.
    with TemporaryDirectory(prefix='expression-reset-') as tmp:
        app = Path(tmp)
        (app / 'module.json').write_text('{"name":"app","general_api":true}')
        (app / 'main.phs').write_text(source)
        result = subprocess.run([sdk / 'scpp', 'run', app], capture_output=True)
        assert result.returncode and b'Cannot clean storage of type hash<Row, string>' in result.stderr, result


def verify(case, sdk):
    if case == 'reentry':
        source, expected = REENTRY, b'D0:1:9'
    else:
        drop = 'public function __destruct() {echo "D",$this->first->id;}' if case != 'plain' else ''
        reset = '$map->clear();' if case == 'clear' else 'clean($map);'
        source = NESTED.replace('@drop@', drop).replace('@reset@', reset)
        expected = b'4D4D4D7|0D7' if drop else b'4|0'
    if sdk and case in ('clean', 'reentry'):
        denied(sdk, source)
    else:
        run(case, source, expected, sdk)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', type=Path)
    parser.add_argument('case', choices=('clear', 'clean', 'plain', 'reentry'))
    args = parser.parse_args()
    verify(args.case, args.sdk)
