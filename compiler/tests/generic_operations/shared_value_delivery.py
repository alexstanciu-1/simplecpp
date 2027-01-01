"""Equivalent value paths must retain the same owner copies and pending scalar results."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


UNIT = 'data struct Unit<X> {public string $filename;public vector<X> $nodes;} '
ENTRY = """
    $v vector<int>=[2];$a Unit<int>={filename:"A",nodes:$v};
    echo probe<int>($a),"|",$a->filename,count($a->nodes),(int)$a->nodes[0];
"""
CHANGE = """
    function change<U>(vector<U> $a):int where U:Integer {
        $a[0]++;return (int)$a[0];
    }
"""
CATCH = 'try{echo probe<int>(2);}catch(Exception $e){echo $e->get_message();}'


def fields():
    # Both the intermediate and outer owners must survive the mutation.
    for name, setup, source in (
        ('field_inline', '', '$a->nodes'),
        ('field_local', '$b vector<T>=$a->nodes;', '$b'),
        ('field_inferred', '$b=$a->nodes;', '$b'),
    ):
        body = setup + f'$n=change<T>({source});echo $n,"|",$a->filename;return (int)$a->nodes[0];'
        yield from comparisons('fields', UNIT + CHANGE, [Probe(name, body, '3|A2|A12')],
                               parameters='Unit<T> $a', main=ENTRY)

    # Mutate the destination directly so a second argument copy cannot mask aliasing.
    initial = '$b vector<T>=[(T)8];'
    mutate = '$b[0]++;echo (int)$b[0],"|",$a->filename;return (int)$a->nodes[0];'
    yield from comparisons('fields', UNIT, [
        Probe('assign_field', initial + '$b=$a->nodes;' + mutate, '3|A2|A12'),
        Probe('assign_self', initial + '$b=$b;' + mutate, '9|A2|A12'),
        Probe('assign_literal', initial + '$b=[(T)4];' + mutate, '5|A2|A12'),
    ], parameters='Unit<T> $a', main=ENTRY)
    yield from comparisons('fields', UNIT + """
        function fail<U>(vector<U> $input):vector<U> where U:Integer {
            $input[0]++;echo (int)$input[0];if($input[0]>2)throw new Exception("stop");return $input;
        }
    """, [
        Probe('assign_rollback', initial + """
            try{$b=fail<T>($a->nodes);}catch(Exception $e){echo $e->get_message(),"|";}
            return (int)$b[0];
        """, '3stop|8|A12'),
    ], parameters='Unit<T> $a', main=ENTRY)


def rows():
    leaf = """
        function leaf<U>(Unit<U> $u):int where U:Integer {
            echo $u->filename;$u->nodes[]=(U)3;return count($u->nodes);
        }
    """
    yield from comparisons('relay', UNIT + leaf + """
        function identity<X>(X $x):X where X:Element {return $x;}
        function copy<U>(Unit<U> $a):Unit<U> where U:Integer {echo "C";return $a;}
        function choose(int $n):bool {echo "F";return $n>0;}
    """, [
        Probe('selected_identity', """
            $n=leaf<T>(identity<Unit<T>>(choose(1)?copy<T>($a):$a));
            return $n*10+leaf<T>(identity<Unit<T>>(choose(0)?copy<T>($a):identity<Unit<T>>($a)));
        """, 'FCAFA22|A12'),
        Probe('forward_identity', 'return leaf<T>(identity<Unit<T>>(copy<T>($a)));', 'CA2|A12'),
    ], parameters='Unit<T> $a', main=ENTRY)
    for name, helper, value in (
        ('identity', 'function identity<X>(X $x):X where X:Element {return $x;}', 'identity<Unit<T>>($a)'),
        ('copy', 'function copy<U>(Unit<U> $x):Unit<U> where U:Integer {return $x;}', 'copy<T>($a)'),
    ):
        yield from comparisons('relay', UNIT + leaf + helper, [
            Probe(name + '_inline', f'return leaf<T>({value});', 'A2|A12'),
            Probe(name + '_named', f'$b Unit<T>={value};return leaf<T>($b);', 'A2|A12'),
        ], parameters='Unit<T> $a', main=ENTRY)


CASES = (
    *fields(),
    *rows(),
    *comparisons('fields', """
        function fail<U>(vector<U> $input):vector<U> where U:Integer {
            $input[0]++;echo (int)$input[0];throw new Exception("stop");
        }
    """, [
        Probe('always_throw', """
            $a vector<T>=[(T)8];
            try{$a=fail<T>($a);}catch(Exception $e){echo $e->get_message();}
            return (int)$a[0];
        """, '9stop8'),
    ]),
    *comparisons('fields', UNIT + """
        function copy<U>(Unit<U> $a):vector<U> where U:Integer {return $a->nodes;}
    """, [
        Probe('field_return', '$b=copy<T>($a);$b[0]++;echo (int)$b[0];return count($a->nodes);', '31|A12'),
    ], parameters='Unit<T> $a', main=ENTRY),
    *comparisons('relay', UNIT + """
        function identity<X>(X $x):X where X:Element {return $x;}
        function leaf<U>(Unit<U> $a):int where U:Integer {
            echo $a->filename;$a->nodes[]=(U)3;return count($a->nodes);
        }
        function make<V>(V $z):int where V:Integer {
            $v vector<V>=[$z];$a Unit<V>={filename:"A",nodes:$v};
            return leaf<V>(identity<Unit<V>>($a));
        }
    """, [
        Probe('local_product', 'return make<T>($z);', 'A2'),
    ]),
    *comparisons('pending', '', [
        Probe('scalar', 'try{return 2;}finally{echo "F";}', 'F2'),
        Probe('before', '$a vector<T>=[$z];try{return 2;}finally{echo "F";}', 'F2'),
        Probe('inside', 'try{return 2;}finally{$a vector<T>=[$z];echo "F";}', 'F2'),
    ]),
    *comparisons('pending', CHANGE, [
        Probe('nested', 'try{try{return change<T>([$z]);}finally{echo "F";}}finally{echo "G";}', 'FG3'),
        Probe('change_inline', 'try{return change<T>([$z]);}finally{echo "F";}', 'F3'),
        Probe('change_named', '$n=change<T>([$z]);try{return $n;}finally{echo "F";}', 'F3'),
    ], main=CATCH),
    *comparisons('pending', """
        function change<U>(vector<U> $a):int where U:Integer {
            $a[0]++;echo (int)$a[0];return (int)$a[0];
        }
    """, [
        Probe('change_cancel', '''
            try{return change<T>([$z]);}finally{echo "F";throw new Exception("cancel");}
        ''', '3Fcancel'),
    ], main=CATCH),
    *comparisons('pending', """
        function change<U>(vector<U> $a):int where U:Integer {
            $a[0]++;echo (int)$a[0];throw new Exception("stop");
        }
    """, [
        Probe('change_throw', 'try{return change<T>([$z]);}finally{echo "F";}', '3Fstop'),
    ], main=CATCH),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
