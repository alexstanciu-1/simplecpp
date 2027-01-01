"""Compare result transport and symbolic captures on the Runtime 2 SDK."""
from shared_cases import Case, Probe, comparisons
from shared_comparisons import main


SLOT = 'struct Slot {public int $n=7;} '
MANAGED = """
struct Message {
    public string $text="a managed message beyond inline storage";
    public int $code=0;
    public function __destruct() {echo "D",$this->code;}
}
"""
BOTH = 'echo (probe<int>(2) ?? 9),"|",(probe<int>(1) ?? 9);'


def relay(name, prelude, result, body, entry, output):
    """Keep the caller open and retain one definition per family across bindings."""
    source = f"""
    {prelude}
    function leaf<U>(U $x):{result} where U:Integer {{{body}}}
    function probe<T>(T $z):{result} where T:Integer {{return leaf<T>($z);}}
    {entry}
    return 8;
    """
    return Case('relay', name, 'shared', source, output)


CASES = (
    relay('relay_nullable', '', '?int', 'if ($x>1) return null; return 4;',
          'echo (probe<int>(2) ?? 9),"|",(probe<byte>(1) ?? 9);', '9|4'),
    relay('relay_float', '', 'float', 'return 1.5;', 'echo probe<int>(2);', '1.5'),
    relay('relay_record', SLOT, 'Slot', '$s Slot; return $s;', 'echo (probe<int>(2)->n);', '7'),
    relay('relay_managed', MANAGED, 'Message', '$m Message; return $m;',
          '$m=probe<int>(2);echo $m->text;', 'a managed message beyond inline storageD0'),
    *comparisons('results', '', [
        Probe('null', 'return null;', '9'),
        Probe('named', '$x ?int=null; return $x;', '9'),
        Probe('some', 'return 4;', '4'),
    ], result='?int', main='echo (probe<int>(2) ?? 9);'),
    *comparisons('results', '', [
        Probe('conditional', 'if ($z>1) return null; return 4;', '9|4'),
        Probe('selected', '$x ?int=null; $y ?int=4; return $z>1 ? $x : $y;', '9|4'),
    ], result='?int', main=BOTH),
    *comparisons('results', 'function maybe(int $n):?int {if ($n>1) return null; return 4;} ', [
        Probe('forwarded', 'return maybe((int)$z);', '9|4'),
    ], result='?int', main=BOTH),
    relay('relay_checked', '', 'result<int>', 'if ($x>1) return new Exception("stored error"); return 4;',
          '$a=probe<int>(1); $b=probe<byte>(2); echo ($a+1),"|",($b->error()->get_message());',
          '5|stored error'),
    *comparisons('carriers', '', [
        Probe('checked_text', 'if ($z>1) return new Exception("bad"); return "text beyond inline capacity";',
              'text beyond inline capacity|bad'),
    ], result='result<string>', main="""
        $a=probe<int>(1); $b=probe<int>(2); echo ($a . "|"),($b->error()->get_message());
    """),
    *comparisons('carriers', '''
        function checked(int $x):result<int> {if ($x>1) return new Exception("stored error"); return 4;}
    ''', [
        Probe('checked', 'if ($z>1) return new Exception("stored error"); return 4;', '5|stored error'),
        Probe('checked_named', '$x=checked((int)$z); return $x;', '5|stored error'),
        Probe('checked_forward', 'return checked((int)$z);', '5|stored error'),
    ], result='result<int>', main="""
        $a=probe<int>(1); $b=probe<int>(2);
        echo ($a+1),"|",($b->error()->get_message());
    """),
    *comparisons('results', SLOT, [
        Probe('float', 'return 1.5;', '1.5'),
    ], result='float'),
    *comparisons('results', SLOT, [
        Probe('record', '$x Slot; return $x;', '7'),
    ], result='Slot', main='echo (probe<int>(2)->n);'),
    *comparisons('results', SLOT, [Probe('int', 'return (int)$z;', '2')]),
    *comparisons('results', SLOT, [Probe('bool', 'return true;', 'true')], result='bool'),
    *comparisons('results', SLOT, [Probe('text', 'return "abc";', 'abc')], result='string'),
    *comparisons('results', '', [
        Probe('element_float', '$copy=$z; return 3.5;', '3.5'),
    ], constraints='T:Element', type_arguments=('string',),
       arguments='"an element beyond inline storage"', result='float'),
    *comparisons('parameters', '', [
        Probe('fixed_parameter', '$copy=$z; return $x;', '3.5'),
    ], parameters='T $z,float $x', constraints='T:Element', type_arguments=('string',),
       arguments='"an element beyond inline storage",3.5', result='float'),
    *comparisons('results', MANAGED, [
        Probe('managed', '$m Message; $m->code=(int)$z; return $m;',
              '2a managed message beyond inline storageD2'),
    ], result='Message', main='$got=probe<int>(2);echo $got->code,$got->text;'),
    *comparisons('results', MANAGED, [
        Probe('discarded', '$m Message; $m->code=(int)$z; return $m;', 'D2done'),
    ], result='Message', main='probe<int>(2);echo "done";'),
    *comparisons('results', MANAGED, [
        Probe('exceptional', '''
            $m Message; $m->code=(int)$z;
            if ($z>1) throw new Exception("stop");
            return $m;
        ''', 'D2stop7D7'),
    ], result='Message', main='''
        $got Message; $got->code=7;
        try {$got=probe<int>(2);} catch(Exception $e) {echo $e->get_message(),$got->code;}
    '''),
    *comparisons('captures', '', [
        Probe('capture', '$f=fn():int => (int)$z; return $f();', '2'),
        Probe('snapshot', '$n=(int)$z; $f=fn():int => $n; return $f();', '2'),
    ]),
    *comparisons('results', '', [
        Probe('second', 'return $b;', 'seven'),
    ], parameters='A $a,B $b', binders=('A', 'B'), constraints='', result='B',
       type_arguments=('int', 'string'), arguments='7,"seven"'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
