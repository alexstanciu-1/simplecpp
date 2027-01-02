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
OWNER = """
class Node {
    public int $n=2;
    public function __destruct() {echo "D",$this->n;}
}
function selectIndex():int {echo "K";return 0;}
function failNode(vector<Node> &$v):int {
    echo "X";
    $v[0]=new Node();
    throw new Exception("stop");
}
function replaceNode(vector<Node> &$v):int {
    echo "R";
    $v[0]=new Node();
    return 3;
}
"""
CASES = (
    *comparisons('calls', MODEL + """
        function advance(int &$counter,int $step=1):int {$counter+=$step;return $counter;}
        function relay(int &$counter):int {return advance($counter);}
    """, [
        Probe('independent', SETUP + '''
            $counter=3;
            $s->rows[index()]->n=relay($counter);
            echo $counter,"|";
            return $alias->rows[0]->n;
        ''', 'I4|4'),
        Probe('named', SETUP + '''
            $counter=3;
            $s->rows[index()]->n=advance(step:2,counter:$counter);
            echo $counter,"|";
            return $alias->rows[0]->n;
        ''', 'I5|5'),
    ]),
    *comparisons('calls', MODEL + '''
        function throwAfter(int &$n):void {$n++;throw new Exception("stop");}
    ''', [
        Probe('visible', '''
            $x Slot;$a vector<Slot>=[$x];
            try {throwAfter($a[index()]->n);}
            catch (Exception $e) {echo "C";}
            return $a[0]->n;
        ''', 'IC2'),
    ]),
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
    *comparisons('retention', OWNER, [
        Probe('unwind', '''
            $v vector<Node>=[new Node()];
            try {$v[selectIndex()]->n+=failNode($v);}
            catch (Exception $e) {echo "C",$v[0]->n;}
            return (int)$z;
        ''', 'KXD2C2D22'),
        Probe('retained', '''
            $v vector<Node>=[new Node()];
            $v[selectIndex()]->n+=replaceNode($v);
            echo "S",$v[0]->n;
            return (int)$z;
        ''', 'KRD5S2D22'),
    ]),
    *comparisons('keyed', 'function key():string {echo "K";return "x";} ', [
        Probe('previous', 'return (int)($items[key()]++);', 'K2|3'),
    ], parameters='hash<T,string> &$items',
       main='$a hash<int,string>=["x"=>2];echo probe<int>($a),"|",$a["x"];'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
