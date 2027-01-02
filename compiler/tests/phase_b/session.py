"""One name index and one owned table, observed through a second shared handle."""
from pathlib import Path
import sys

from support import reject_case, run_case


SOURCE = """
data struct Row { public string $name; public int $revision; }
class Session {
    public vector<Row> $rows;
    public hash<int,string> $index;
    public function __destruct() {echo "D";}
}
function first<T>(const vector<T> &$values): T where T:Element {return $values[0];}
function change(int $n):int {return $n+1;}
function resize(Session $session):int {$session->rows=[];return 3;}
function run():void {
    $s=new Session();
    $row Row={name:"long symbol name stored outside inline text",revision:2};
    $s->rows[]=$row;
    $s->index[$row->name]=0;
    $alias=$s;
    $i=$s->index[$row->name];
    UPDATE
    echo $alias->rows[$i]->revision,"|",$row->revision;
}
run();
"""


def verify(sdk):
    for expr in ('change(2)', 'first<Row>($s->rows)->revision'):
        for saved in (False, True):
            setup = f'$next={expr};' if saved else ''
            update = setup + '$s->rows[$i]->revision+=' + ('$next' if saved else expr) + ';'
            source = SOURCE.replace('UPDATE', update)
            if not saved and expr.startswith('first'):
                # The current storage summary cannot prove retirement of a managed generic result.
                reject_case(sdk, source, 'Cannot prove the selected collection element survives')
                run_case(sdk, source.replace('$s->rows[$i]->revision+=', '$n=2; $n+=')
                         .replace('echo $alias', '$s->rows[$i]->revision=$n; echo $alias'), '4|2D')
            else:
                run_case(sdk, source, '5|2D' if expr == 'change(2)' else '4|2D')
    reject_case(sdk, SOURCE.replace('UPDATE', '$s->rows[$i]->revision+=resize($alias);'),
                'Cannot prove the selected collection element survives')


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
