"""Compare lexical callable inputs and results independently of their captures."""

from shared_cases import Case, Probe, comparisons
from shared_comparisons import main


class TwoBindings(Case):
    @property
    def specialized_count(self):
        return 2 * super().specialized_count


def mixed():
    """Swap parameter order inside the callable and swap widths between calls."""
    def declaration(name, a, b, where=''):
        return f'''
            function {name}({a} $a,{b} $b):int{where} {{
                $f=function({b} $y,{a} $x):{a} {{echo (int)$y,"|";return $x;}};
                return (int)$f($b,$a);
            }}
        '''

    for mode in ('ordinary', 'shared', 'explicit'):
        if mode == 'ordinary':
            source = declaration('probe', 'byte', 'int16') + declaration('reverse', 'int16', 'byte')
            first, second = 'probe', 'reverse'
        else:
            source = '#[Specialize]\n' if mode == 'explicit' else ''
            source += declaration('probe<A,B>', 'A', 'B', ' where A:Integer,B:Integer')
            first, second = 'probe<byte,int16>', 'probe<int16,byte>'
        source += f'''
            $a byte=254;$b int16=-1234;
            echo {first}($a,$b),"|",{second}($b,$a);
            return 8;
        '''
        yield TwoBindings('bindings', 'mixed', mode, source, '-1234|254|254|-1234',
                          extra_module='runtime-numeric')


CASES = (
    *comparisons('parameter', '', [
        Probe('input', '$f=fn(T $x):int=>(int)$x;return $f($z);', '2'),
        Probe('input_snapshot', '''
            $f=fn(T $x):int=>10*(int)$z+(int)$x;
            $z++;
            return $f($z);
        ''', '23'),
        Probe('input_reference', '''
            $f=function(T &$x):int {$x++;return (int)$x;};
            echo $f($z),"|";
            return (int)$z;
        ''', '3|3'),
    ]),
    *comparisons('result', '', [
        Probe('output', '$f=fn(int $x):T=>(T)$x;return (int)$f(7);', '7'),
        Probe('output_snapshot', '$f=fn():T=>$z;$z++;return (int)$f();', '2'),
    ]),
    *comparisons('both', '', [
        Probe('identity', '$f=fn(T $x):T=>$x;return (int)$f($z);', '2'),
        Probe('snapshot', '''
            $f=function(T $x) use ($z):T {return $x+$z;};
            $z++;
            return (int)$f($z);
        ''', '5'),
        Probe('reference', '''
            $f=function(T $x) use (&$z):T {$z++;return $x;};
            $z++;
            echo (int)$f($z),"|";
            return (int)$z;
        ''', '3|4'),
    ]),
    *comparisons('bindings', '', [
        Probe('independent', '''
            $f=function(B $y) use ($a):A {echo (int)$y,"|";return $a;};
            $a++;
            return (int)$f($b);
        ''', '-1234|254', extra_module='runtime-numeric'),
    ], parameters='A $a,B $b', binders=('A', 'B'), constraints='A:Integer,B:Integer',
        type_arguments=('byte', 'int16'), main='$a byte=254;$b int16=-1234;echo probe<byte,int16>($a,$b);'),
    *comparisons('bindings', '', [
        Probe('narrow_reference', '''
            $f=function(T &$x,T &$y):int {$x++; return (int)$y;};
            return $f($z,$z);
        ''', '-1233|-1233', extra_module='runtime-numeric'),
    ], parameters='T &$z', type_arguments=('int16',),
        main='$a int16=-1234; echo probe<int16>($a),"|",$a;'),
    *comparisons('result', '', [
        Probe('original', '$f=fn(int $ignored):T=>$z;return (int)$f(1);', '2'),
    ]),
    *comparisons('element', '', [
        Probe('text', '$f=fn(T $x):T=>$x;return $f($z);', 'a managed value beyond inline storage'),
        Probe('capture', '$f=fn():T=>$z;return $f();', 'a managed value beyond inline storage'),
    ], constraints='T:Element', type_arguments=('string',), result='T',
       main='echo probe<string>("a managed value beyond inline storage");'),
    *mixed(),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
