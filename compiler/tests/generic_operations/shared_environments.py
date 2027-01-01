"""Qualify capture snapshots, scoped borrows and escaping environments on Runtime 2."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


OWNED = """
function invoke(function<int()> $f):int {return $f();}
function pass(function<int()> $f):int {return invoke($f);}
"""
SCOPED = """
function once(callback_view<void> $f):void {$f();}
function twice(callback_view<void> $f):void {once($f);once($f);}
"""
ROW = 'data struct Row<T> {public T $value; public string $tag;} '
ROW_ENTRY = '$r Row<int>={value:2,tag:"managed text beyond inline storage"};echo probe<int>($r),"|",$r->value;'
ESCAPE = 'Owned callable cannot erase a borrowed environment'


def owner_relays():
    # The leaf takes separate snapshots even when the element descriptors coincide.
    # Reversing the inputs in the intermediate helper must preserve both addresses.
    for name, value, output in (
        ('owner_first', '(int)$a[0]', '7|3|8'),
        ('owner_second', '(int)$b[0]', '2|3|8'),
        ('owner_both', '10*(int)$a[0]+(int)$b[0]', '72|3|8'),
    ):
        helpers = """
            function leaf<X>(vector<X> &$a,vector<X> &$b):int where X:Integer {
                $f=fn():int=>VALUE;
                $a[0]++; $b[0]++;
                return $f();
            }
            function relay<Y>(vector<Y> &$a,vector<Y> &$b):int where Y:Integer {
                return leaf<Y>($b,$a);
            }
        """.replace('VALUE', value)
        yield from comparisons('relay', helpers, [Probe(name, 'return relay<T>($a,$b);', output)],
                               parameters='vector<T> &$a,vector<T> &$b',
                               main='$a vector<int>=[2];$b vector<int>=[7];echo probe<int>($a,$b),"|",$a[0],"|",$b[0];')

    # The reverse edge can be visited before the leaf's snapshot is demanded.
    for name, next_call in (('owner_self', 'step'), ('owner_mutual', 'back')):
        helpers = """
            function leaf<X>(vector<X> &$a):int where X:Integer {
                $f=fn():int=>(int)$a[0];$a[0]++;return $f();
            }
            function step<Y>(vector<Y> &$a,int $n):int where Y:Integer {
                if ($n>0) return NEXT<Y>($a,$n-1);
                return leaf<Y>($a);
            }
        """.replace('NEXT', next_call)
        if next_call == 'back':
            helpers += 'function back<Z>(vector<Z> &$a,int $n):int where Z:Integer {return step<Z>($a,$n);}'
        yield from comparisons('relay', helpers, [Probe(name, 'return step<T>($a,2);', '2|3')],
                               parameters='vector<T> &$a', main='$a vector<int>=[2];echo probe<int>($a),"|",$a[0];')


CASES = (
    *owner_relays(),
    *comparisons('integer', '', [
        Probe('value', '$f=fn():int=>(int)$z;return $f();', '2'),
        Probe('snapshot', '''
            $f=function() use ($z):int {return (int)$z;};
            $z++; $a=$f(); $z++; $b=$f();
            return 100*$a+10*$b+(int)$z;
        ''', '224'),
        Probe('word_snapshot', '''
            $saved=(int)$z; $f=fn():int=>$saved;
            $saved=9; $z++; return 10*$f()+(int)$z;
        ''', '23'),
        Probe('reference', '''
            $f=function() use (&$z):int {$z++;return (int)$z;};
            $a=$f(); $b=$f(); return 100*$a+10*$b+(int)$z;
        ''', '344'),
        Probe('nested', '''
            $outer=function() use ($z):int {
                $inner=fn():int=>(int)$z;
                return $inner();
            };
            $z++; return $outer();
        ''', '2'),
    ]),
    # The second increment crosses the actual unsigned byte boundary.
    *comparisons('integer', '', [
        Probe('reference_byte', '''
            $f=function() use (&$z):int {$z++;return (int)$z;};
            echo $f(),"|",$f(),"|"; return (int)$z;
        ''', '255|0|0|0'),
    ], parameters='T &$z', type_arguments=('byte',),
       main='$n byte=254; echo probe<byte>($n),"|",$n;'),
    *comparisons('integer', '', [
        Probe('readonly_reference', '''
            $f=function() use (&$z):int {$z++;return (int)$z;};
            return $f();
        ''', '', source_error='Cannot write through read-only reference'),
    ], parameters='const T &$z', main='$n=2;echo probe<int>($n);'),
    *comparisons('passing', OWNED, [
        Probe('pass_value', 'return pass(fn():int=>(int)$z);', '2'),
        Probe('pass_snapshot', '$f=fn():int=>(int)$z;$z++;return pass($f);', '2'),
        Probe('pass_borrow', 'return pass(function() use (&$z):int {return (int)$z;});', '',
              source_error=ESCAPE),
    ]),
    *comparisons('passing', SCOPED, [
        Probe('view_borrow', '''
            $f=function() use (&$z):void {$z++;};
            twice($f);return (int)$z;
        ''', '4', source_error='Unavailable in runtime_2: storage:callback_view'),
    ]),
    *comparisons('escape', '', [
        Probe('return_value', 'return fn():int=>(int)$z;', '22'),
        Probe('return_snapshot', '$f=fn():int=>(int)$z;$z++;return $f;', '22'),
        Probe('return_borrow', 'return function() use (&$z):int {return (int)$z;};', '',
              source_error=ESCAPE),
    ], result='function<int()>', main='$f=probe<int>(2);echo $f(),$f();'),
    *comparisons('escape', '', [
        Probe('return_byte', 'return fn():int=>(int)$z;', '254254'),
    ], type_arguments=('byte',), result='function<int()>', main='$f=probe<byte>(254);echo $f(),$f();'),
    *comparisons('vector', '', [
        Probe('vector_value', '$f=fn():int=>(int)$a[0];$a[0]++;return $f();', '2|3'),
        Probe('vector_count', '$f=fn():int=>count($a);$a[]=$a[0];return $f();', '1|2'),
        Probe('vector_word', '$saved=(int)$a[0];$f=fn():int=>$saved;$a[0]++;return $f();', '2|3'),
        Probe('vector_reference', '''
            $f=function() use (&$a):int {$a[0]++;return (int)$a[0];};
            return $f();
        ''', '3|3'),
    ], parameters='vector<T> &$a', main='$a vector<int>=[2];echo probe<int>($a),"|",$a[0];'),
    *comparisons('record', 'data struct Pair<T> {public T $value; public int $n;} ', [
        Probe('row_fixed', '$f=fn():int=>$r->n;return $f();', '7'),
    ], parameters='Pair<T> &$r', main='$r Pair<int>={value:2,n:7};echo probe<int>($r);'),
    *comparisons('record', ROW, [
        Probe('row_narrow', """
            $f=function() use (&$r):int {$r->value++;return (int)$r->value;};
            return $f();
        """, '3|3'),
    ], parameters='Row<T> &$r', type_arguments=('byte',),
       main=ROW_ENTRY.replace('Row<int>', 'Row<byte>').replace('probe<int>', 'probe<byte>')),
    *comparisons('record', ROW, [
        Probe('row_field', '$saved=$r->value;$f=fn():int=>(int)$saved;return $f();', '2|2'),
        Probe('row_word', '$saved=(int)$r->value;$f=fn():int=>$saved;return $f();', '2|2'),
    ], parameters='const Row<T> &$r', main=ROW_ENTRY),
    *comparisons('record', ROW, [
        Probe('row_value', '$f=fn():int=>(int)$r->value;$r->value++;return $f();', '2|3'),
        Probe('row_text', """
            $f=function() use ($r):int {echo $r->tag;return (int)$r->value;};
            return $f();
        """, 'managed text beyond inline storage2|2'),
        Probe('row_throw', """
            $f=function() use (&$r):int {$r->value++;throw new Exception("stop");};
            try {return $f();} catch(Exception $e){return 9;}
        """, '9|3'),
        Probe('row_mixed', '$n=4;$f=fn():int=>$n+(int)$r->value;$n++;$r->value++;return $f();', '6|3'),
        Probe('row_reference', '''
            $f=function() use (&$r):int {$r->value++;return (int)$r->value;};
            return $f();
        ''', '3|3'),
    ], parameters='Row<T> &$r', main=ROW_ENTRY),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
