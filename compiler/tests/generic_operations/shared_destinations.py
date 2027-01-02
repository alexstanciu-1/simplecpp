"""Observe selected storage, source effects and isolation across all three conventions."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


MODEL = """
struct Slot { public int $n=1; public string $tag="live"; }
class Session { public vector<Slot> $rows; }
function index():int {echo "I";return 0;}
function bump(int &$n):void {$n++;}
function offset():int {echo "R";return 3;}
function erase(Session $s):int {$s->rows=[];return 0;}
"""
SETUP = '$s=new Session();$x Slot;$s->rows[]=$x;$alias=$s;'
CASES = (
    *comparisons('storage', MODEL, [
        Probe('selected', SETUP + '''
            $s->rows[index()]->n+=offset();
            echo $alias->rows[0]->tag,"|";
            return $alias->rows[0]->n;
        ''', 'IRlive|4'),
    ]),
    *comparisons('alias', MODEL, [
        Probe('origins', SETUP + '''
            $other=7;
            bump((int)$z>1 ? $alias->rows[index()]->n : $other);
            echo $other,"|";
            return $s->rows[0]->n;
        ''', 'I7|28|1'),
    ], main='echo probe<int>(2),probe<int>(0);'),
    *comparisons('storage', MODEL, [
        Probe('invalidated', SETUP + '''
            $s->rows[0]->n=erase($alias);
            return 0;
        ''', '', source_error='survives the right-hand side'),
    ]),
    *comparisons('keyed', 'function key():string {echo "K";return "x";} ', [
        Probe('previous', 'return (int)($items[key()]++);', 'K2|3'),
    ], parameters='hash<T,string> &$items',
       main='$a hash<int,string>=["x"=>2];echo probe<int>($a),"|",$a["x"];'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
