"""Compare argument evaluation, private input ownership and lifetime at shared calls."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


SLOT = '''
struct Slot {
    public int $id=4;
    public function __destruct() {echo "D",$this->id;}
}
'''
EFFECTS = '''
function mark(int $n):int {echo "M",$n;return $n;}
function fail():int {echo "X";throw new Exception("stop");}
'''
LABEL = EFFECTS + 'function label():string {echo "S";return "tag";} '
DIGITS = 'return 100*(int)$z+10*$a+$b;'


def snapshots():
    # Echo the call directly so callee cleanup and end-of-expression cleanup
    # produce visibly different traces, even if each emits just one drop.
    for name, parameters, arguments in (
        ('first', 'Slot $x,T $z', '$x,2'),
        ('last', 'T $z,Slot $x', '2,$x'),
    ):
        yield from comparisons('slot', SLOT, [
            Probe('unused_' + name, 'return (int)$z;', 'D42|4D4'),
            Probe('write_' + name, '$x->id+=(int)$z;return $x->id;', 'D66|4D4'),
        ], parameters=parameters, main=f'$x Slot;echo probe<int>({arguments}),"|",$x->id;')


def inferred():
    # Only the first declared formal can infer T. Labels determine binding,
    # while effects follow the written order in both signatures.
    for name, parameters, call, trace in (
        ('inferred_first', 'T $z,string $s', 'probe(s:label(),z:mark(2))', 'SM2'),
        ('typed_last', 'string $s,T $z', 'probe<int>(z:mark(2),s:label())', 'M2S'),
    ):
        yield from comparisons('inferred', LABEL, [
            Probe(name, 'echo $s;return 10*(int)$z+$tail;', trace + 'tag24'),
        ], parameters=parameters + ',int $tail=4', main=f'echo {call};')
    for name, arguments, diagnostic in (
        ('unknown', 'z:2,bad:"tag"', 'Unknown named argument: bad'),
        ('missing', 'z:2', 'Missing required argument: s'),
        ('missing_first', 's:"tag"', 'Missing required argument: z'),
        ('duplicate', 'z:2,z:3', 'Parameter supplied twice: z'),
    ):
        yield from comparisons('inferred', '', [
            Probe(name, 'return (int)$z;', '', source_error=diagnostic),
        ], parameters='T $z,string $s', main=f'echo probe({arguments});')


def failed_inputs():
    # Callee entry never happens. A catchable exception resumes the caller,
    # while a runtime fault ends the program after releasing its live Slot.
    helpers = SLOT + EFFECTS + '''
        function huge():float {echo "H";return 1e30;}
        function stored():result<int> {echo "X";return new Exception("stop");}
    '''
    for name, argument, output, fault in (
        ('throw', 'fail()', 'M1Xstop|4D4', None),
        ('conversion', 'huge()', 'M1HD4', 'integer_cast_out_of_range'),
        ('extract', '(int)stored()', 'M1XD4', 'carrier_no_value'),
    ):
        yield from comparisons('evaluation', helpers, [
            Probe(name, 'echo "B";return (int)$z;', output, runtime_fault=fault),
        ], parameters='Slot $x,int $a,T $z,int $b', main=f'''
            $x Slot;
            try {{echo probe<int>($x,mark(1),{argument},mark(3));}}
            catch(Exception $e) {{echo $e->get_message();}}
            echo "|",$x->id;
        ''')


CASES = (
    *comparisons('terminal', EFFECTS + 'function stop():never {echo "X"; throw new Exception("stop");}', [
        Probe('terminal_fixed', 'echo "B";return (int)$z;', 'Xstop'),
    ], parameters='string $s,T $z', main='''
        try {probe<int>(stop(),mark(2));} catch(Exception $e) {echo $e->get_message();}
    '''),
    *comparisons('terminal', LABEL + 'function stop():never {echo "X"; throw new Exception("stop");}', [
        Probe('terminal_symbolic', 'echo "B";return (int)$z;', 'SXstop'),
    ], parameters='string $s,T $z', main='''
        try {probe<int>(label(),stop());} catch(Exception $e) {echo $e->get_message();}
    '''),
    *snapshots(),
    *inferred(),
    *comparisons('slot', SLOT, [
        Probe('read', 'return $x->id+(int)$z;', 'D46|4D4'),
    ], parameters='Slot $x,T $z', main='$x Slot;echo probe<int>($x,2),"|",$x->id;'),
    *comparisons('slot', SLOT, [
        Probe('gap', 'return (int)$z;', 'D5D42|4|5D5D4'),
        Probe('last_used', '$y->id+=(int)$z;return $y->id;', 'D7D47|4|5D5D4'),
    ], parameters='Slot $x,T $z,Slot $y', main='''
        $x Slot;$y Slot;$y->id=5;
        echo probe<int>($x,2,$y),"|",$x->id,"|",$y->id;
    '''),
    *comparisons('alias', SLOT, [
        Probe('double', '$x->id+=(int)$z;echo $x->id;return $y->id;', '6D4D64|4D4'),
    ], parameters='Slot $x,T $z,Slot $y', main='$x Slot;echo probe<int>($x,2,$x),"|",$x->id;'),
    *comparisons('alias', SLOT, [
        Probe('row_alias', '$write->id+=(int)$z;echo $copy->id,"|";return $read->id;', '4|D46|6D6'),
    ], parameters='Slot $copy,const Slot &$read,T $z,Slot &$write',
       main='$x Slot;echo probe<int>($x,$x,2,$x),"|",$x->id;'),
    *comparisons('evaluation', EFFECTS, [
        Probe('effects', 'echo "B";return (int)$z;', 'M1M2M3B2'),
    ], parameters='int $a,T $z,int $b', arguments='mark(1),mark(2),mark(3)'),
    # Materialize the source once even if the callee selects no fields.
    *comparisons('evaluation', EFFECTS + '''
        data struct Pair<U> {public U $left;public U $right;}
        function make():Pair<int> {echo "P";$r Pair<int>={left:2,right:7};return $r;}
    ''', [
        Probe('split_unused', 'echo "B";return (int)$z;', 'PM3B3'),
        Probe('split_used', 'echo "B";return (int)$r->right+(int)$z;', 'PM3B10'),
    ], parameters='Pair<T> $r,T $z', main='echo probe<int>(make(),mark(3));'),
    *failed_inputs(),
    # Once inside the callee, unwinding retires its modified parameter before the catch.
    *comparisons('evaluation', SLOT, [
        Probe('entered', '$x->id+=(int)$z;echo "B";throw new Exception("stop");', 'BD6stop|4D4'),
    ], parameters='Slot $x,T $z', main='''
        $x Slot;
        try {echo probe<int>($x,2);}
        catch(Exception $e) {echo $e->get_message();}
        echo "|",$x->id;
    '''),
    *comparisons('defaults', EFFECTS, [
        Probe('named', 'echo "B";return 100*$a+10*(int)$z+$b;', 'M3M2M1B123'),
    ], parameters='int $a,T $z,int $b', arguments='b:mark(3),z:mark(2),a:mark(1)'),
    *comparisons('defaults', EFFECTS, [
        Probe('omitted', DIGITS, 'M2234'),
    ], parameters='T $z,int $a=3,int $b=4', arguments='mark(2)'),
    *comparisons('defaults', EFFECTS, [
        Probe('named_omitted', DIGITS, 'M4M2234'),
    ], parameters='T $z,int $a=3,int $b=8', arguments='b:mark(4),z:mark(2)'),
    *comparisons('defaults', '', [
        Probe('symbolic_default', 'return (int)$z;', '7',
              generic_error='Generic parameter defaults require a closed type'),
    ], parameters='T $z=7', main='echo probe<int>();'),
    *comparisons('defaults', EFFECTS + '''
        data struct Counter<C> {
            public C $base;
            public int $tag;
            public function score<U>(U $a,int $b=3,int $c=8):int where U:Integer {
                return 100*(int)$a+10*$b+$c+$this->tag;
            }
        }
    ''', [
        Probe('method_named', '$x Counter<T>={base:$z,tag:1};return $x->score<T>(c:mark(4),a:$z);', 'M4235'),
    ]),
    *comparisons('relay', EFFECTS + '''
        function leaf<U>(U $z,int $a=3,int $b=8):int where U:Integer {
            return 100*(int)$z+10*$a+$b;
        }
    ''', [
        Probe('relay_defaults', 'return leaf<T>(b:mark(4),z:$z);', 'M4234'),
    ]),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
