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
BORROW = """
class Cell {public int $n=1;public function __destruct(){echo "D",$this->n;}}
function nextCell(Cell &$x):int {echo "R";$x=new Cell();return 5;}
function visit(int &$n,int $i):void {echo "V",$i;$n=$i;}
function stop(Cell &$x):int {echo "X";$x=new Cell();echo "T";throw new Exception("stop");}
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
    *comparisons('selection', MODEL + 'function choose(int $n):int {echo "C";return $n;} ', [
        Probe('nested', '''
            $x=4;$a vector<int>=[8];
            $previous=((match (choose((int)$z)) {
                2 => ((int)$z>0 ? $a[index()] : $x),
                0 => $x,
                default => throw new Exception("unused")
            })+=offset())++;
            echo $previous,":",$x,":";
            return $a[0];
        ''', 'CIR11:4:12|CR7:8:8'),
        Probe('short_edges', '''
            $x=4;$y=7;$n ?int=null;
            if ((int)$z>0) $n=0;
            $prior=(($n ?? $x) ?: $y)++;
            echo $prior,":",($n ?? 9),":",$x,":";
            return $y;
        ''', '7:0:4:8|4:9:5:7'),
        Probe('optional', '''
            $x=4;$n ?int=null;
            if ((int)$z>0) $n=0;
            $prior=($n ?? $x)++;
            echo $prior,":",($n ?? 9),":";
            return $x;
        ''', '0:1:4|4:9:5'),
    ], main='echo probe<int>(2),"|",probe<int>(0);'),
    *comparisons('borrow', BORROW, [
        Probe('rebind', '''
            $s=new Cell();$other=9;
            visit((int)$z>0 ? $s->n : $other,nextCell($s));
            echo "S",$other;
            return $s->n;
        ''', 'RV5D5S9D11|RD1V5S5D11'),
        Probe('unwind_borrow', '''
            $s=new Cell();$other=9;
            try {visit(match ((int)$z) {2=>$s->n,default=>$other},stop($s));}
            catch (Exception $e) {echo "C",$other;}
            return $s->n;
        ''', 'XTD1C9D11|XD1TC9D11'),
    ], main='echo probe<int>(2),"|",probe<int>(0);'),
    *comparisons('update', '''
        function key():string {echo "K";return "x";}
        function delta():int {echo "R";return 3;}
    ''', [
        Probe('chain', '''
            $prior=(int)(($items[key()]+=delta())++);
            echo $prior,":";
            return (int)$items["x"];
        ''', 'KR5:6|6'),
        Probe('present', '''
            $prior=(int)(($items[key()]??=(T)delta())++);
            echo $prior,":";
            return (int)$items["x"];
        ''', 'K2:3|3'),
    ], parameters='hash<T,string> &$items',
       main='$a hash<int,string>=["x"=>2];echo probe<int>($a),"|",$a["x"];'),
    *comparisons('update', MODEL, [
        Probe('inline', SETUP + '''
            $prior=(($s->rows[index()]->n+=(int)$z*2)++);
            echo $prior,":";
            return $alias->rows[0]->n;
        ''', 'I5:6'),
    ]),
    *comparisons('lifetime', BORROW + '''
        function updated():Cell {$x=new Cell();$x->n=7;return $x;}
        function failed():Cell {$x=updated();throw new Exception("stop");}
    ''', [
        Probe('rollback', '''
            $a=new Cell();$b=new Cell();$b->n=2;
            try {((int)$z>0 ? $a : $b)=failed();}
            catch (Exception $e) {echo "C",$a->n,$b->n;}
            finally {echo "F";}
            return 10*$a->n+$b->n;
        ''', 'D7C12FD2D112'),
        Probe('self', '''
            $a=new Cell();$b=new Cell();$b->n=2;
            $saved=(((int)$z>0 ? $a : $b)=$a);
            $a=updated();
            echo $saved->n,"|";
            return $a->n;
        ''', '1|D1D2D77'),
    ]),
    *comparisons('republish', '''
        function clearSlot(?int &$n):int {$n=null;echo "C";return 7;}
        function interrupt(?int &$n):int {$n=null;throw new Exception("stop");}
    ''', [
        Probe('alias_replace', '''
            $x=4;$n ?int=1;
            (($n=1) ?? $x)=clearSlot($n);
            echo $x,"|";
            return $n ?? 9;
        ''', 'C4|7'),
        Probe('alias_compound', '''
            $x=4;$n ?int=1;
            ($n ?? $x)+=clearSlot($n);
            echo $x,"|";
            return $n ?? 9;
        ''', 'C4|8'),
        Probe('alias_failure', '''
            $x=4;$n ?int=1;
            try {($n ?? $x)+=interrupt($n);} catch (Exception $e) {echo "F";}
            echo $x,"|";
            return $n ?? 9;
        ''', 'F4|9'),
    ]),
    *comparisons('continuation', 'struct Meter {public ?int $n=null;} ', [
        Probe('reverse_step', '''
            $a=2;$x=0;$n ?int=1;
            $prior=((($n=0) ?: $x) ?? $a)++;
            echo $prior,":",($n ?? 9),":",$x,"|";
            return $a;
        ''', '0:0:1|2'),
        Probe('field_step', '''
            $x=4;$m Meter;
            $prior=(($m->n=null) ?? $x)++;
            echo $prior,":",($m->n ?? 9),"|";
            return $x;
        ''', '4:9|5'),
        Probe('selected_step', '''
            $x=4;$n ?int=1;$m ?int=8;
            $prior=((((int)$z>0 ? $n : $m)=null) ?? $x)++;
            echo $prior,":",($n ?? 9),":",($m ?? 9),"|";
            return $x;
        ''', '4:9:8|5'),
        Probe('absent_step', '''
            $x=4;$n ?int=1;
            (($n=null) ?? $x)++;
            echo ($n ?? 9),"|";
            return $x;
        ''', '9|5'),
        Probe('replace_step', '''
            $x=4;$n ?int=1;
            (($n=null) ?? $x)=9;
            echo ($n ?? 7),"|";
            return $x;
        ''', '7|9'),
        Probe('false_step', '''
            $x=4;$n ?int=1;
            (($n=0) ?: $x)++;
            echo ($n ?? 9),"|";
            return $x;
        ''', '0|5'),
        Probe('present_step', '''
            $x=4;$n ?int=null;
            (($n=(int)$z) ?? $x)++;
            echo ($n ?? 9),"|";
            return $x;
        ''', '3|4'),
    ]),
    *comparisons('keyed', 'function key():string {echo "K";return "x";} ', [
        Probe('previous', 'return (int)($items[key()]++);', 'K2|3'),
    ], parameters='hash<T,string> &$items',
       main='$a hash<int,string>=["x"=>2];echo probe<int>($a),"|",$a["x"];'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
