"""Check the lifetime of a copied Element in a synchronous lexical closure."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


MODEL = """
class Owner {
    public int $id=1;
    public function __destruct() {echo "D",$this->id;}
}
function observe<U>(const U &$x):int where U:Element {$copy=$x; return 3;}
"""
# The closure keeps owner 1 alive across replacement, including an unused explicit
# capture. Release its last reference before the caller resumes or catches.
CASES = (
    *comparisons('element', MODEL, [
        Probe('unused', '''
            $f=function() use ($z):int {echo "F"; return 3;};
            $z=$next; return $f();
        ''', 'FD13|2D2'),
        Probe('observe', '''
            $f=fn():int=>observe<T>($z);
            $z=$next; echo "F"; return $f();
        ''', 'FD13|2D2'),
        Probe('throw', '''
            $f=function() use ($z):int {echo observe<T>($z); throw new Exception("stop");};
            $z=$next; return $f();
        ''', '3D1stop|2D2'),
    ], parameters='T &$z,const T &$next', constraints='T:Element', type_arguments=('Owner',), main='''
        $first=new Owner(); $second=new Owner(); $second->id=2;
        try {echo probe<Owner>($first,$second);} catch (Exception $e) {echo $e->get_message();}
        echo "|",$first->id;
    '''),
    # Preparing an open call or an opaque local first must preserve the providers
    # and frame space needed by the subsequent closure and its own locals.
    *comparisons('order', MODEL + '''
        function same<U>(const U &$x):U where U:Element {return $x;}
    ''', [
        Probe('read_before', '$r=observe<T>($z); $f=fn():int=>observe<T>($z); return $f();', '3D1'),
        Probe('read_after', '$f=fn():int=>observe<T>($z); $r=observe<T>($z); return $f();', '3D1'),
        Probe('discard_before', 'observe<T>($z); $f=fn():int=>observe<T>($z); return $f();', '3D1'),
        Probe('copy_before', '$v=same<T>($z); $f=fn():int=>observe<T>($z); return $f();', '3D1'),
        Probe('local_before', '$copy=$z; $f=fn():int=>observe<T>($z); return $f();', '3D1'),
        Probe('local_capture', '$copy=$z; $f=fn():int=>observe<T>($copy); return $f();', '3D1'),
        Probe('child_local', '''
            $f=function() use ($z):int {$copy=$z; return observe<T>($copy);};
            return $f();
        ''', '3D1'),
        Probe('child_copy', '''
            $f=function() use ($z):int {$copy=same<T>($z); return observe<T>($copy);};
            return $f();
        ''', '3D1'),
    ], parameters='T $z', constraints='T:Element', type_arguments=('Owner',),
        main='$a=new Owner(); echo probe<Owner>($a);'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
