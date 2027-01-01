"""Compare vector argument ownership across ordinary, shared and specialized callers."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_owner_returns import ITEM, TEXT


# Only the probe changes convention. Every caller uses the same shared helper.
FIRST = 'function first<U>(vector<U> $a):int where U:Integer {return (int)$a[0];} '
LOCAL = '$a vector<T>=[$z];'
CHECKED = '$r result<vector<T>>=[$z];'
EXTRACTED = CHECKED + '$a vector<T>=$r;'
READ = 'return first<T>($a);'


PRODUCE = """
function produce<U>(U $n):vector<U> where U:Integer {
    echo "N";$a vector<U>=[$n];return $a;
}
"""
NORMALIZE = """
function normalize<U>(vector<U> $a):vector<U> where U:Integer {
    $a[0]=(U)8;return $a;
}
"""
EFFECTS = """
function mark(int $n):int {echo $n;return $n;}
function choose(int $n):bool {echo "S";return $n>0;}
function fail():int {echo "X";throw new Exception("stop");}
"""
UPDATE = """
function update<U>(vector<U> $a):int where U:Integer {
    $a[0]++;return (int)$a[0];
}
"""
VISIT = """
function visit<X>(const X &$x):int where X:Element {echo "V";return 1;}
"""
INSPECT = 'echo update<T>($a),"|";return (int)$a[0];'


CASES = (
    *comparisons('input', FIRST, [
        Probe('extracted', EXTRACTED + READ, '2'),
        Probe('named', LOCAL + READ, '2'),
        Probe('literal', 'return first<T>([$z]);', '2'),
        Probe('fixed', '$a vector<int>=[(int)$z];return first<int>($a);', '2'),
        Probe('checked', CHECKED + 'return first<T>($r);', '',
              source_error='Extract the result payload with take or an explicit cast'),
    ]),
    *comparisons('borrow', FIRST.replace('vector<U> $a', 'const vector<U> &$a'), [
        Probe('borrow', EXTRACTED + READ, '2'),
    ]),
    *comparisons('borrow', FIRST.replace('vector<U> $a', 'vector<U> &$a'), [
        Probe('reference', EXTRACTED + READ, '2'),
    ]),
    *comparisons('mutation', UPDATE, [
        Probe('isolate', LOCAL + INSPECT, '3|2'),
        Probe('isolate_extracted', EXTRACTED + INSPECT, '3|2'),
    ]),
    *comparisons('mutation', UPDATE.replace('vector<U> $a', 'vector<U> &$a'), [
        Probe('mutate', LOCAL + INSPECT, '3|3'),
    ]),
    *comparisons('mutation', """
        function combine<U>(vector<U> $a,vector<U> $b):int where U:Integer {
            $a[0]++;return 10*(int)$a[0]+(int)$b[0];
        }
    """, [
        Probe('twice', LOCAL + 'echo combine<T>($a,$a),"|";return (int)$a[0];', '32|2'),
    ]),
    *comparisons('producer', FIRST + PRODUCE, [
        Probe('produce_named', '$a=produce<T>($z);' + READ, 'N2'),
        Probe('produce_inline', 'return first<T>(produce<T>($z));', 'N2'),
    ]),
    *comparisons('producer', FIRST + NORMALIZE, [
        Probe('normalize_named', LOCAL + """
            $b=normalize<T>($a);echo first<T>($b),"|";return (int)$a[0];
        """, '8|2'),
        Probe('normalize_inline', LOCAL + """
            echo first<T>(normalize<T>($a)),"|";return (int)$a[0];
        """, '8|2'),
    ]),
    *comparisons('lifetime', ITEM + EFFECTS + VISIT + """
        function consume<U>(vector<U> $a,int $n):int where U:Element {
            echo "B";if($n<1)throw new Exception("stop");return count($a);
        }
    """, [
        # A prior borrow must not change how a later vector literal acquires its element.
        Probe('visit_before', 'visit<T>($z);return consume<T>([$z],mark(1));', 'V1BD71'),
        Probe('visit_after', '$r=consume<T>([$z],mark(1));visit<T>($z);return $r;', '1BVD71'),
        Probe('owner_success', '$a vector<T>=[$z];return consume<T>($a,mark(1));', '1BD71'),
        Probe('owner_later_throw', '$a vector<T>=[$z];return consume<T>($a,fail());', 'XD7stop'),
        Probe('owner_named_throw', '$a vector<T>=[$z];return consume<T>($a,mark(0));', '0BD7stop'),
        Probe('owner_callee_throw', 'return consume<T>([$z],mark(0));', '0BD7stop'),
    ], constraints='T:Element', type_arguments=('Item',), main="""
        try{echo probe<Item>(new Item());}catch(Exception $e){echo $e->get_message();}
    """),
    *comparisons('lifetime', """
        function replace<U>(vector<U> $a,U $replacement):int where U:Element {
            $a[0]=$replacement;echo "W";throw new Exception("stop");
        }
    """, [
        Probe('text_rollback', """
            $a vector<T>=[$z];
            try{replace<T>($a,$next);}catch(Exception $e){echo $e->get_message(),"|";}
            return $a[0]===$z;
        """, 'Wstop|true'),
    ], parameters='T $z,T $next', constraints='T:Element,Equatable', result='bool',
       type_arguments=('string',), main=f'echo probe<string>("{TEXT}","replacement beyond inline storage");'),
    *comparisons('relay', FIRST + """
        function leaf<U>(vector<U> $a):int where U:Integer {
            $a[0]++;return first<U>($a);
        }
    """, [
        Probe('relay', LOCAL + 'echo leaf<T>($a),"|";return (int)$a[0];', '3|2'),
    ]),
    *comparisons('selection', FIRST + PRODUCE + EFFECTS, [
        Probe('selected', """
            $a vector<T>=[(T)2];$b vector<T>=[(T)8];
            return first<T>(choose((int)$z)?$a:$b);
        """, 'S2|S8'),
        Probe('selected_call', """
            return first<T>(choose((int)$z)?produce<T>((T)2):produce<T>((T)8));
        """, 'SN2|SN8'),
    ], main='echo probe<int>(2),"|",probe<int>(0);'),
    *comparisons('order', PRODUCE + EFFECTS + """
        function total<U>(int $i,vector<U> $a,int $j):int where U:Integer {
            echo "B";return $i+(int)$a[0]+$j;
        }
    """, [
        Probe('order', 'return total<T>(mark(1),produce<T>($z),mark(3));', '1N3B6'),
        Probe('reordered', 'return total<T>(j:mark(3),a:produce<T>($z),i:mark(1));', '3N1B6'),
        Probe('throw', 'return total<T>(mark(1),produce<T>($z),fail());', '1NXstop'),
    ], main='try{echo probe<int>(2);}catch(Exception $e){echo $e->get_message();}'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
