"""Compare direct, nullable and checked delivery of one selected vector."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_owner_returns import ITEM


CHOOSE = 'function choose(int $n):bool {echo "S";return $n>1;} '
TEST = 'choose((int)$z)'
READ = '''
    $a vector<int>=probe<int>(2);$b vector<int>=probe<int>(0);
    echo $a[0],"|",$b[0];
'''


def payloads(kind, wrapper):
    for group, element, first, second in (
        (kind, 'T', '$z', '(T)8'),
        ('fixed_' + kind, 'int', '(int)$z', '8'),
    ):
        if kind == 'plain' and element == 'int':
            continue
        result = wrapper.format(element)
        build = f'$a vector<{element}>=[{first}];$b vector<{element}>=[{second}];'
        selection = f'{TEST}?$a:$b'
        yield from comparisons(group, CHOOSE, [
            Probe(group + '_branch', build + f'if ({TEST}) return $a;return $b;', 'SS2|8'),
            Probe(group + '_selected', build + f'return {selection};', 'SS2|8'),
            Probe(group + '_named', build + f'$x vector<{element}>={selection};return $x;', 'SS2|8'),
        ], result=result, main=READ)

    result = wrapper.format('T')
    yield from comparisons('match', CHOOSE, [
        Probe(kind + '_match', """
            $a vector<T>=[$z];$b vector<T>=[(T)8];
            return match(true) {choose((int)$z)=>$a,default=>$b};
        """, 'SS2|8'),
    ], result=result, main=READ)
    yield from comparisons('parameter', CHOOSE, [
        Probe(kind + '_parameter', f'return {TEST}?$x:$y;', 'SS2|8|3|9'),
    ], parameters='T $z,const vector<T> &$x,const vector<T> &$y', result=result, main="""
        $x vector<int>=[2];$y vector<int>=[8];
        $a vector<int>=probe<int>(2,$x,$y);$b vector<int>=probe<int>(0,$x,$y);
        $x[0]=3;$y[0]=9;echo $a[0],"|",$b[0],"|",$x[0],"|",$y[0];
    """)
    if kind == 'plain':
        return

    # Both the condition and the selected arm produce effects. Evaluating either
    # twice or touching the other arm changes the trace before payload access.
    for form, group, helper, left, right in (
        ('inline', 'literal', 'function mark(int $n):int {echo $n,"|";return $n;} ',
         '[(T)mark(2)]', '[(T)mark(8)]'),
        ('call', 'relay', """
            function leaf<U>(U $x):vector<U> where U:Integer {
                echo (int)$x,"|";$a vector<U>=[$x];return $a;
            }
        """, 'leaf<T>($z)', 'leaf<T>((T)8)'),
    ):
        name = f'{kind}_{form}'
        # A checked destination cannot directly initialize a collection literal in any mode.
        error = ('Destination has no published collection initialization capability'
                 if name == 'checked_inline' else None)
        yield from comparisons(group, CHOOSE + helper, [
            Probe(name + '_branch', f'if ({TEST}) return {left};return {right};', 'S2|S8|2|8', source_error=error),
            Probe(name, f'return {TEST}?{left}:{right};', 'S2|S8|2|8', source_error=error),
        ], result=wrapper.format('T'), main=READ)

    build = '$a vector<T>=[$x];$b vector<T>=[$y];return choose($n)?$a:$b;'
    if kind == 'checked':
        # The runtime publishes result<vector<string>> with a managed payload.
        yield from comparisons('managed', CHOOSE, [
            Probe('checked_managed', build, 'SSfirst managed string beyond inline capacity|second managed string beyond inline capacity'),
        ], parameters='int $n,T $x,T $y', constraints='T:Element', type_arguments=('string',),
           result=result, main="""
            $x="first managed string beyond inline capacity";$y="second managed string beyond inline capacity";
            $a vector<string>=probe<string>(2,$x,$y);$b vector<string>=probe<string>(0,$x,$y);
            echo $a[0],"|",$b[0];
        """)
        return

    # The unselected item dies at the call boundary. The two selected items must
    # remain live through both reads and are destroyed in reverse order.
    yield from comparisons('managed', ITEM + CHOOSE + """
        function make(int $n):Item {$a=new Item();$a->id=$n;return $a;}
    """, [
        Probe('nullable_managed', build, 'SD8SD2|2|8D8D2'),
    ], parameters='int $n,T $x,T $y', constraints='T:Element', type_arguments=('Item',),
       result=result, main="""
        $a vector<Item>=probe<Item>(2,make(2),make(8));
        $b vector<Item>=probe<Item>(0,make(2),make(8));
        echo "|",$a[0]->id,"|",$b[0]->id;
    """)


CASES = (
    *payloads('plain', 'vector<{}>'),
    *payloads('nullable', '?vector<{}>'),
    *payloads('checked', 'result<vector<{}>>'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
