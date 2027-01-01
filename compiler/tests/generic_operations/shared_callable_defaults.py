"""Keep omitted lexical inputs distinct from captures and their descriptors."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


CASES = (
    *comparisons('output', '', [
        Probe('omitted', '$f=fn(int $ignored=0):T=>$z;return (int)$f();', '2'),
        Probe('supplied', '$f=fn(int $ignored=0):T=>$z;return (int)$f(7);', '2'),
        Probe('snapshot', '''
            $f=fn(int $n=3):T=>$z+(T)$n;
            $z++;echo (int)$f(),"|";return (int)$f(7);
        ''', '5|9'),
    ]),
    *comparisons('input', '', [
        Probe('mixed', '''
            $f=fn(T $x,int $delta=3):int=>(int)$x+$delta;
            echo $f($z),"|";return $f($z,7);
        ''', '5|9'),
        Probe('both', '''
            $f=fn(T $x,int $n=3):T=>$x+(T)$n;
            echo (int)$f($z),"|";return (int)$f($z,7);
        ''', '5|9'),
        Probe('named', '''
            $f=fn(T $x,int $a=3,int $b=4):int=>100*(int)$x+10*$a+$b;
            return $f(b:7,x:$z);
        ''', '237'),
        Probe('managed_default', '''
            $f=function(T $x,string $s="managed default beyond inline storage"):int {echo $s,"|";return (int)$x;};
            echo $f($z),"|";return $f($z,"other");
        ''', 'managed default beyond inline storage|2|other|2'),
        Probe('ref_default', '$f=fn(T $x,int &$n=0):int=>(int)$x+$n;return $f($z);', '',
              source_error='Reference parameter defaults are deferred'),
        Probe('missing', '$f=fn(T $x,int $delta=3):int=>(int)$x+$delta;return $f();', '',
              source_error='Argument count mismatch for function: f'),
        Probe('symbolic_default', '$f=fn(T $x=7):T=>$x;return (int)$f();', '7'),
    ]),
    *comparisons('width', '', [
        Probe('byte_default', '$f=fn(T $x=254):T=>$x;echo (int)$f(),"|";return (int)$f($z);', '254|2'),
        Probe('byte_literal', '$f=fn(T $x=254):T=>$x;return (int)$f(253);', '253'),
        Probe('byte_named', '''
            $f=fn(T $x=254,int $delta=3):int=>(int)$x+$delta;
            return $f(delta:1);
        ''', '255'),
        Probe('byte_bad', '$f=fn(T $x=256):T=>$x;return (int)$f();', '',
              source_error='Conversion is outside uint8 range'),
        Probe('byte_override', '$f=fn(T $x=256):T=>$x;return (int)$f($z);', '',
              source_error='Conversion is outside uint8 range'),
    ], type_arguments=('byte',), main='$a byte=2;echo probe<byte>($a);'),
    *comparisons('width', '', [
        Probe('byte_reference', '''
            $f=function(T &$x,int $ignored=0):int {$x++;return (int)$x;};
            echo $f($z),"|";return $f($z,7);
        ''', '255|0|0'),
    ], parameters='T &$z', type_arguments=('byte',),
       main='$a byte=254;echo probe<byte>($a),"|",$a;'),
    *comparisons('width', '', [
        Probe('independent', '''
            $f=function(B $y,int $delta=3) use ($a):A {echo (int)$y+$delta,"|";return $a;};
            $a++;echo (int)$f($b),"|";return (int)$f($b,7);
        ''', '-1231|254|-1227|254', extra_module='runtime-numeric'),
    ], parameters='A $a,B $b', binders=('A', 'B'), constraints='A:Integer,B:Integer',
       type_arguments=('byte', 'int16'), main='$a byte=254;$b int16=-1234;echo probe<byte,int16>($a,$b);'),
    *comparisons('escape', '', [
        Probe('escape', '$f=fn(int $x=1):int=>$x+(int)$z;$f();return $f;', '',
              source_error='Owned callable cannot erase parameter defaults'),
    ], result='function<int(int)>', main='$f=probe<int>(2);'),
    *comparisons('managed', '', [
        Probe('text', '$f=fn(int $ignored=0):T=>$z;return $f();', 'managed text beyond inline storage'),
    ], constraints='T:Element', type_arguments=('string',), result='T',
       main='echo probe<string>("managed text beyond inline storage");'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
