"""Exercise owned Element payloads after their original call frame has returned."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_capture_elements import MODEL


CASES = (
    *comparisons('escape', MODEL, [
        Probe('direct', 'return fn():int=>observe<T>($z);', 'F33D1'),
        Probe('saved', '$f=fn():int=>observe<T>($z);return $f;', 'F33D1'),
        Probe('unwind', 'return function() use ($z):int {echo observe<T>($z);throw new Exception("stop");};',
              'F3stopD1'),
    ], constraints='T:Element', type_arguments=('Owner',), result='function<int()>',
       main='''$f=probe<Owner>(new Owner());echo "F";
          try {echo $f(),$f();} catch(Exception $e){echo $e->get_message();}'''),
    *comparisons('store', MODEL + 'class Holder {public function<int()> $read;} ', [
        Probe('field', '$h->read=fn():int=>observe<T>($z);return 1;', '1F3D1'),
        Probe('saved_field', '$f=fn():int=>observe<T>($z);$h->read=$f;return 1;', '1F3D1'),
    ], parameters='T $z,Holder $h', constraints='T:Element', type_arguments=('Owner',),
       main='$h=new Holder();echo probe<Owner>(new Owner(),$h),"F",($h->read)();'),
    *comparisons('borrow', MODEL, [
        Probe('replace', '''$f=function() use (&$z,$next):int {$z=$next;return observe<T>($z);};
            return $f();''', 'D13|2D2'),
    ], parameters='T &$z,const T &$next', constraints='T:Element', type_arguments=('Owner',),
       main='$a=new Owner();$b=new Owner();$b->id=2;echo probe<Owner>($a,$b),"|",$a->id;'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
