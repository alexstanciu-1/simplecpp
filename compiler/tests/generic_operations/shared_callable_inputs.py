"""Preserve owned callable arguments, invocations and environments in shared bodies."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


INC = 'function inc(int $n):int {echo "I";return $n+1;} '
CALLABLE = 'function<int(int)> $f'
BORROWED = 'const C &$x,const C &$y'
INVOKE = 'return $f(2)>0 && $x===$y;'
OBSERVED = 'ItrueIfalse'


def positions():
    # Keep the callable and both comparisons identical when swapping input positions.
    for group, parameters, equal, unequal in (
        ('first', CALLABLE + ',C $x,C $y', 'inc(...),3,3', 'inc(...),3,4'),
        ('last', 'C $x,C $y,' + CALLABLE, '3,3,inc(...)', '3,4,inc(...)'),
    ):
        yield from comparisons(group, INC, [
            Probe(group + '_true', 'return true;', 'truetrue'),
            Probe(group + '_unused', 'return $x===$y;', 'truefalse'),
            Probe(group + '_invoked', INVOKE, OBSERVED),
            Probe(group + '_saved', '$n=$f(2);return $n>0 && $x===$y;', OBSERVED),
            Probe(group + '_discard', '$f(2);return $x===$y;', OBSERVED),
        ], parameters=parameters, binders=('C',), constraints='C:Equatable', result='bool',
           main=f'echo probe<int>({equal}),probe<int>({unequal});')


OWNER = '''
class Owner {
    public int $n=7;
    public function __destruct() {echo "D",$this->n;}
}
function make():function<int(int)> {
    echo "M";$o=new Owner();
    return function(int $n) use ($o):int {echo "F";return $n+$o->n;};
}
function mark(int $n):int {echo $n;return $n;}
function fail():int {echo "X";throw new Exception("stop");}
'''

TRY_CALL = """
    try{echo probe<int>(make(),2);}catch(Exception $e){echo $e->get_message();}
"""


POINTER = 'callback<int,T> $g'
BYTE = 'function widen(byte $n):int {echo "W";return (int)$n+1;} '


def adapters():
    for order, parameters, arguments in (
        ('pointer_first', POINTER + ',' + CALLABLE + ',T $z', 'inc(...),inc(...),2'),
        ('owned_first', CALLABLE + ',T $z,' + POINTER, 'inc(...),2,inc(...)'),
    ):
        yield from comparisons('adapter', INC, [
            Probe(order + '_unused', 'return $f(2);', 'I3'),
            Probe(order + '_both', 'return $g($z)+$f(2);', 'II6'),
        ], parameters=parameters, arguments=arguments)

    yield from comparisons('adapter', INC + BYTE, [
        Probe('adapter_discard', '$g($z);return $f(2);', 'WI3'),
    ], parameters=POINTER + ',' + CALLABLE + ',T $z', type_arguments=('byte',),
       arguments='widen(...),inc(...),255')
    # The concrete callback must agree with both sides of the substituted signature.
    for name, target in (('wrong_input', 'inc'), ('wrong_result', 'flag')):
        yield from comparisons('adapter', INC + 'function flag(byte $n):bool {return $n>0;} ', [
            Probe(name, 'return $g($z)+$f(2);', '',
                  source_error=f'Callback target signature mismatch: {target} requires callback<int64,uint8>'),
        ], parameters=POINTER + ',' + CALLABLE + ',T $z', type_arguments=('byte',),
           arguments=f'{target}(...),inc(...),255')

    for name, argument, error in (
        ('inferred_input', 'fn($n)=>(int)$n+1', 'Runtime 2 typed callbacks require a named synchronous target'),
        ('wrong_mode', 'fn(&$n)=>(int)$n+1', 'Expected exact callback signature'),
        ('capture_pointer', 'fn($n)=>(int)$n+$offset', 'Typed callbacks require a capture-free callable'),
    ):
        yield from comparisons('adapter', INC, [
            Probe(name, 'return $g($z)+$f(2);', '', source_error=error),
        ], parameters=POINTER + ',' + CALLABLE + ',T $z', type_arguments=('byte',),
           main=f'$offset=1;echo probe<byte>({argument},inc(...),255);')

    # The leading collection is unused. The callback still consumes a byte and returns an int.
    yield from comparisons('adapter', INC + BYTE, [
        Probe('omitted_vector', 'return $g($z)+$f(2);', 'WI259|7'),
    ], parameters='vector<T> &$v,' + POINTER + ',' + CALLABLE + ',T $z', type_arguments=('byte',),
       main='$v vector<byte>=[7];echo probe<byte>($v,widen(...),inc(...),255),"|",(int)$v[0];')
    # Use the same int-returning callback under both enclosing result types.
    for width, suffix in (('int', '_int'), ('byte', '')):
        helper = BYTE.replace('byte', width)
        yield from comparisons('adapter', INC + helper, [
            Probe('adapter_bool' + suffix, 'return $g($z)===256 && $f(2)===3 && $x===$y;', 'WItrueWIfalse'),
        ], parameters=CALLABLE + ',' + BORROWED + ',' + POINTER + ',T $z', result='bool',
           binders=('C', 'T'), type_arguments=('string', width), constraints='C:Equatable,T:Integer', main=f"""
            $x="managed value beyond inline capacity";$y="other";
            echo probe<string,{width}>(inc(...),$x,$x,widen(...),255),
                 probe<string,{width}>(inc(...),$x,$y,widen(...),255);
        """)
        yield from comparisons('adapter', helper + OWNER + """
            function leaf<U>(function<int(int)> $op,U $n,callback<int,U> $cb):int where U:Integer {
                return $cb($n)+$op(2);
            }
        """, [
            Probe('adapter_forward' + suffix, 'return leaf<T>($f,$z,$g);', 'MWFD7265'),
        ], parameters=POINTER + ',' + CALLABLE + ',T $z', type_arguments=(width,),
           main=f'echo probe<{width}>(widen(...),make(),255);')
    yield from comparisons('adapter', OWNER + """
        function reject(byte $n):int {echo "X",(int)$n;throw new Exception("stop");}
    """, [
        Probe('adapter_throw', 'return $g($z)+$f(2);', 'MX255D7stop'),
    ], parameters=POINTER + ',' + CALLABLE + ',T $z', type_arguments=('byte',), main="""
        try{echo probe<byte>(reject(...),make(),255);}catch(Exception $e){echo $e->get_message();}
    """)


CASES = (
    *positions(),
    *adapters(),
    *comparisons('pointer', INC, [
        Probe('pointer_unused', 'return $x===$y;', 'truefalse'),
        Probe('pointer_invoked', INVOKE, OBSERVED),
    ], parameters='callback<int,int> $f,C $x,C $y', binders=('C',), constraints='C:Equatable', result='bool',
       main='echo probe<int>(inc(...),3,3),probe<int>(inc(...),3,4);'),
    *comparisons('borrow', INC, [
        Probe('borrow_unused', 'return $x===$y;', 'truefalse'),
        Probe('borrow_invoke', INVOKE, OBSERVED),
        Probe('lazy', 'return $x===$y && $f(2)>0;', 'Itruefalse'),
    ], parameters=CALLABLE + ',' + BORROWED, binders=('C',), constraints='C:Equatable', result='bool',
       main='$n=3;$m=4;echo probe<int>(inc(...),$n,$n),probe<int>(inc(...),$n,$m);'),
    *comparisons('integer', INC, [
        Probe('inc', 'return $f((int)$z);', 'I3'),
        Probe('ignored', 'return (int)$z;', '2'),
    ], parameters='T $z,' + CALLABLE, main='echo probe<int>(2,inc(...));'),
    *comparisons('mixed', INC, [
        Probe('binders', 'echo $label,"|";return $f((int)$z)>0 && $x===$y;',
              'managed label beyond inline capacity|Itrueother|Ifalse'),
    ], parameters='A $z,string $label,' + CALLABLE + ',' + BORROWED,
       binders=('C', 'A'), constraints='C:Equatable,A:Integer', type_arguments=('string', 'byte'),
       result='bool', main='''
        $x="managed value beyond inline capacity";$y="other";
        echo probe<string,byte>(2,"managed label beyond inline capacity",inc(...),$x,$x),
             probe<string,byte>(3,"other",inc(...),$x,$y);
    '''),
    *comparisons('collection', INC, [
        Probe('vector', 'return $f((int)$v[0])===3 && $x===$y;', 'ItrueIfalse|2'),
    ], parameters='const vector<A> &$v,' + CALLABLE + ',' + BORROWED,
       binders=('A', 'C'), constraints='A:Integer,C:Equatable', type_arguments=('int', 'string'),
       result='bool', main='''
        $v vector<int>=[2];$x="managed value beyond inline capacity";$y="other";
        echo probe<int,string>($v,inc(...),$x,$x),probe<int,string>($v,inc(...),$x,$y),"|",$v[0];
    '''),
    *comparisons('forward', INC + '''
        function leaf<U>(const U &$a,const U &$b,function<int(int)> $op):bool where U:Equatable {
            return $op(2)>0 && $a===$b;
        }
    ''', [
        Probe('forward', 'return leaf<C>($x,$y,$f);', OBSERVED),
    ], parameters=CALLABLE + ',' + BORROWED, binders=('C',), constraints='C:Equatable', result='bool',
       main='$n=3;$m=4;echo probe<int>(inc(...),$n,$n),probe<int>(inc(...),$n,$m);'),
    *comparisons('forward', INC + '''
        data struct Check<V> {
            public V $pad;
            public function same<U>(const U &$a,const U &$b,function<int(int)> $op):bool where U:Equatable {
                return $op(2)>0 && $a===$b;
            }
        }
    ''', [
        Probe('method', '$c Check<int>={pad:0};return $c->same<C>($x,$y,$f);', OBSERVED),
    ], parameters=CALLABLE + ',' + BORROWED, binders=('C',), constraints='C:Equatable', result='bool',
       main='$n=3;$m=4;echo probe<int>(inc(...),$n,$n),probe<int>(inc(...),$n,$m);'),
    *comparisons('effects', OWNER, [
        Probe('made_unused', 'echo "B";return (int)$z;', '1M2BD71'),
        Probe('made_used', 'echo "B";return $f((int)$z);', '1M2BFD78'),
    ], parameters='T $z,' + CALLABLE + ',int $pad', main='echo probe<int>(mark(1),make(),mark(2));'),
    *comparisons('effects', OWNER, [
        Probe('argument_throw', 'echo "B";return $f((int)$z);', 'MXD7stop'),
    ], parameters=CALLABLE + ',T $z,int $pad', main='''
        try{echo probe<int>(make(),fail(),mark(2));}catch(Exception $e){echo $e->get_message();}
    '''),
    *comparisons('effects', OWNER, [
        Probe('body_throw', 'echo $f((int)$z);throw new Exception("stop");', 'MF9D7stop'),
    ], parameters=CALLABLE + ',T $z', main=TRY_CALL),
    *comparisons('effects', OWNER.replace('return $n+$o->n;', 'echo $o->n;throw new Exception("stop");'), [
        Probe('invoke_throw', 'return $f((int)$z);', 'MF7D7stop'),
    ], parameters=CALLABLE + ',T $z', main=TRY_CALL),
    *comparisons('effects', OWNER + """
        function relay<U>(U $n,function<int(int)> $g):int where U:Integer {return $g((int)$n);}
    """, [
        Probe('relay_owned', 'return relay<T>($z,$f);', 'MFD79'),
    ], parameters=CALLABLE + ',T $z', main=TRY_CALL),
    *comparisons('controls', '', [
        Probe('borrow_escape', 'return $f((int)$z);', '', source_error='cannot erase a borrowed environment'),
    ], parameters='T $z,' + CALLABLE, main='''
        $n=3;echo probe<int>(2,function(int $x) use (&$n):int {return $x+$n;});
    '''),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
