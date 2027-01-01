"""Check that each escaping snapshot keeps its own storage and descriptor."""

from shared_capture_elements import MODEL
from shared_cases import Probe, comparisons
from shared_comparisons import main


# Replacing both original handles leaves the copied closure as the sole owner.
# Releasing its captures in reverse order distinguishes two slots of one type.
CASES = (
    *comparisons('escape', MODEL, [
        Probe('repeated', 'return fn():int=>observe<T>($a)+observe<T>($b);', 'F66D2D1D3'),
        Probe('reverse', '$f=fn():int=>observe<T>($b)+observe<T>($a);return $f;', 'F66D1D2D3'),
    ], parameters='const T &$a,const T &$b', constraints='T:Element',
       type_arguments=('Owner',), result='function<int()>', main='''
        $a=new Owner();$b=new Owner();$b->id=2;$next=new Owner();$next->id=3;
        $f=probe<Owner>($a,$b);$g=$f;$a=$next;$b=$next;
        echo "F",$f(),$g();
    '''),
    *comparisons('escape', MODEL, [
        Probe('mixed', 'return fn():int=>(int)$a+observe<B>($b);', '257D1'),
        Probe('mixed_saved', '$f=fn():int=>(int)$a+observe<B>($b);$a++;return $f;', '257D1'),
    ], parameters='A $a,B $b', binders=('A', 'B'), constraints='A:Integer,B:Element',
       type_arguments=('byte', 'Owner'), result='function<int()>',
       main='$n byte=254;$f=probe<byte,Owner>($n,new Owner());echo $f();'),
    # The second slot must be aligned after a one-byte first slot.
    *comparisons('escape', MODEL, [
        Probe('distinct', 'return fn():int=>observe<A>($a)+observe<B>($b);', 'F66D1'),
    ], parameters='const A &$a,B $b', binders=('A', 'B'), constraints='A:Element,B:Element',
       type_arguments=('byte', 'Owner'), result='function<int()>', main='''
        $n byte=254;$f=probe<byte,Owner>($n,new Owner());$g=$f;
        echo "F",$f(),$g();
    '''),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
