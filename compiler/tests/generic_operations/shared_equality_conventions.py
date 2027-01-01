"""Compare strict equality across binder positions, concrete widths and borrow modes."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


def equality(name, parameters, binders, types, constraint, equal, different, *, setup='', body='return $x===$y;'):
    call = 'probe<' + ','.join(types) + '>'
    yield from comparisons('identity', '', [Probe(name, body, 'true|false')],
                           parameters=parameters, binders=binders, type_arguments=types,
                           constraints=constraint, result='bool',
                           main=setup + f'echo {call}({equal}),"|",{call}({different});')


def prefixes():
    # Keep both the observed values and their positions relative to each other fixed.
    for name, parameters, arguments, binders in (
        ('single', '{}', '{}', ('C',)),
        ('fixed', 'int $unused,{}', '0,{}', ('C',)),
        ('binder', 'A $unused,{}', '0,{}', ('A', 'C')),
        ('suffix', '{},A $unused', '{},0', ('A', 'C')),
    ):
        for mode, pair in (('', 'C $x,C $y'), ('_borrow', 'const C &$x,const C &$y')):
            yield from equality(name + mode, parameters.format(pair), binders, ('int',) * len(binders),
                                'C:Equatable', arguments.format('$n,$n'), arguments.format('$n,$m'),
                                setup='$n=3;$m=4;')


def forwarding():
    # Equatable permits inspection. Forwarding an existing value by value also needs Copyable.
    for mode, parameters, constraints, error in (
        ('borrow', 'const U &$a,const U &$b', 'T:Equatable', None),
        ('denied', 'U $a,U $b', 'T:Equatable', 'Copying an existing value requires Copyable: T'),
        ('copy', 'U $a,U $b', 'T:Equatable,Copyable', None),
    ):
        same = f'function same<U>({parameters}):bool where U:Equatable {{return $a===$b;}}'
        method = 'data struct Check<V> {public V $pad;public ' + same + '}'
        entry = parameters.replace('U', 'T')
        for kind, prelude, body in (
            ('free', same, 'return same<T>($x,$y);'),
            ('method', method, '$c Check<int>={pad:0};return $c->same<T>($x,$y);'),
            ('callback', '', f'$f=fn({entry}):bool=>$a===$b;return $f($x,$y);'),
            ('local', '', '$a T=$x;return $a===$y;'),
        ):
            if kind == 'local' and mode == 'borrow':
                continue
            yield from comparisons('forward', prelude, [
                Probe(kind + '_' + mode, body, 'true|false', generic_error=error),
            ], parameters='const T &$x,const T &$y', constraints=constraints, result='bool',
               main='$n=3;$m=4;echo probe<int>($n,$n),"|",probe<int>($n,$m);')


CASES = (
    *prefixes(),
    *forwarding(),
    *comparisons('forward', '', [
        Probe('callback_text', '$f=fn(T $a,T $b):bool=>$a===$b;return $f($x,$y);', 'true|false|still live beyond inline capacity'),
    ], parameters='const T &$x,const T &$y', type_arguments=('string',),
       constraints='T:Equatable,Copyable', result='bool', main="""
        $a="still live beyond inline capacity";$b="different string beyond inline capacity";
        echo probe<string>($a,$a),"|",probe<string>($a,$b),"|",$a;
    """),
    *comparisons('forward', '', [
        Probe('callback_reordered', """
            $f=fn(const B &$u,const B &$v,const A &$a,const A &$b):bool=>$u===$v && $a===$b;
            return $f($m,$n,$x,$y);
        """, 'true|false|false'),
    ], parameters='const A &$x,const A &$y,const B &$m,const B &$n', binders=('A', 'B'),
       type_arguments=('int', 'string'), constraints='A:Equatable,B:Equatable', result='bool', main="""
        $x=3;$y=4;$m="long string beyond inline capacity";$n="other";
        echo probe<int,string>($x,$x,$m,$m),"|",probe<int,string>($x,$y,$m,$m),"|",probe<int,string>($x,$x,$m,$n);
    """),
    *equality('trailing', 'A $a,B $b,C $x,C $y', ('A', 'B', 'C'), ('int', 'int', 'int'),
              'C:Equatable', '1,2,3,3', '1,2,3,4'),
    *equality('trailing_string', 'A $a,B $b,C $x,C $y', ('A', 'B', 'C'), ('int', 'int', 'string'),
              'C:Equatable', '1,2,"a","a"', '1,2,"a","b"'),
    *equality('reordered', 'C $x,A $a,C $y,B $b', ('B', 'C', 'A'), ('string', 'byte', 'int'),
              'C:Equatable', '255,7,255,"pad"', '255,7,0,"pad"'),
    *equality('borrow', 'const T &$x,const T &$y', ('T',), ('string',), 'T:Equatable',
              '$a,$a', '$a,$b', setup='$a="managed string beyond inline capacity";$b="other";'),
    *equality('borrow_trailing', 'A $a,B $b,const C &$x,const C &$y', ('A', 'B', 'C'),
              ('int', 'string', 'byte'), 'C:Element,Equatable', '1,"pad",$a,$b', '1,"pad",$a,$a',
              setup='$a byte=255;$b byte=0;', body='return $x!==$y;'),
    *comparisons('constraints', '', [
        Probe('missing', 'return $x===$y;', 'true', generic_error='Unsupported binary operands'),
    ], parameters='T $x,T $y', constraints='', result='bool', arguments='3,3'),
    *comparisons('constraints', '', [
        Probe('distinct', 'return $x===$y;', 'true', generic_error='Unsupported binary operands'),
    ], parameters='A $x,B $y', binders=('A', 'B'), type_arguments=('int', 'int'),
       constraints='A:Equatable,B:Equatable', result='bool', arguments='3,3'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
