"""PHS comparisons of ordinary, shared and explicitly specialized probe bodies."""
from dataclasses import dataclass
import re


@dataclass(frozen=True)
class Case:
    """One program. Counts apply to the named function alone, excluding helpers and callees."""

    group: str
    name: str
    mode: str
    source: str
    output: str
    reason: str | None = None
    extra_module: str = ''
    instance: str = 'probe<T=int64>'
    runtime_fault: str | None = None

    function: str = 'probe'
    specializations: int = 1

    @property
    def shared_count(self):
        return int(self.mode == 'shared' and self.reason is None)

    @property
    def specialized_count(self):
        return self.specializations if self.mode == 'explicit' and self.reason is None else 0


@dataclass(frozen=True)
class Probe:
    """Source errors affect all modes. Generic errors affect both generic modes.

    A runtime fault applies to modes that reach execution and still require verified IR.
    """

    name: str
    body: str
    output: str
    shared_error: str | None = None
    generic_error: str | None = None
    source_error: str | None = None
    extra_module: str = ''
    runtime_fault: str | None = None


def comparisons(group, prelude, probes, parameters='T $z', main=None, *, binders=('T',),
                constraints='T:Integer', type_arguments=('int',), arguments='2', result='int'):
    """Build matching probes. A custom main supplies its own calls and observations."""
    bindings = dict(zip(binders, type_arguments, strict=True))
    call = 'probe<' + ','.join(type_arguments) + '>'
    names = {'int': 'int64', 'byte': 'uint8'}
    concrete_names = (f'{key}={names.get(value, value)}' for key, value in bindings.items())
    instance = 'probe<' + ', '.join(concrete_names) + '>'
    if main is None:
        main = f' echo {call}({arguments});'
    where = f' where {constraints}' if constraints else ''

    def concrete(source):
        # Replace binder names simultaneously, leaving declarations in the prelude alone.
        return re.sub(r'\b\w+\b', lambda match: bindings.get(match[0], match[0]), source)

    for probe in probes:
        for mode in ('ordinary', 'shared', 'explicit'):
            reason = probe.source_error
            if mode == 'ordinary':
                signature = f'function probe({concrete(parameters)}):{concrete(result)}'
                body = concrete(probe.body)
                entry = main.replace(call, 'probe')
            else:
                signature = f"function probe<{','.join(binders)}>({parameters}):{result}{where}"
                body = probe.body
                entry = main
                reason = reason or probe.generic_error
                if mode == 'explicit':
                    signature = '#[Specialize]\n' + signature
                else:
                    reason = reason or probe.shared_error
            source = f'{prelude}{signature} {{{body}}} {entry}return 8;'
            yield Case(group, probe.name, mode, source, probe.output, reason, probe.extra_module, instance,
                       runtime_fault=probe.runtime_fault if reason is None else None)


BASIC = 'struct Slot {public int $n=1;} function two():int {return 2;} '


def supplements():
    prelude = (BASIC + 'function id<T>(T $x):T {return $x;} '
               '$x Slot;$a vector<Slot>=[$x];$b=id<int>(2);')
    for rhs, reason in (
        ('$b', None),
        ('id<int>(2)', None),
        ('two()', None),
    ):
        source = f'{prelude}$a[0]->n={rhs};echo $a[0]->n;return 8;'
        yield Case('supplement', rhs, 'ordinary', source, '2', reason)


CASES = (
    *comparisons('locals', """
        data struct Row<T> {public int $tag; public T $n; public string $name;}
        struct Slot {public int $n=5; public string $s="abc";public function __destruct(){echo $this->s;}}
    """, [Probe('savedRow', '$x Slot;$y Slot=$x;$row=$a[0];$other=$a[1];$row=$other;return $y->n+$row->tag;',
               'abcabc91')], parameters='vector<Row<T>> &$a,T $z', main="""
        $r Row<int>={tag:1,n:1,name:"old"}; $q Row<int>={tag:4,n:8,name:"new"};
        $a vector<Row<int>>=[$r,$q]; echo probe<int>($a,2),$a[0]->tag;
    """),
    *comparisons(
        'basic',
        BASIC,
        [
            Probe('branch', ' if ($z>1) {return 5;}return 6; ', '5'),
            Probe('callback', ' $f=fn(int $x):int=>$x+1;return $f(2); ', '3'),
            Probe('cast', ' return (int)$z; ', '2'),
            Probe('compound', ' $n=1; $n+=2;return $n; ', '3'),
            Probe('exception',
                  ' try {throw new Exception("x");} catch(Exception $e) {return 5;} ',
                  '5'),
            Probe('helper', ' return two(); ', '2'),
            Probe('literal', ' return 5; ', '5'),
            Probe('local', '  $n=3; return $n; ', '3'),
            Probe('logic', ' return ($z>1 && $z<4)?5:6; ', '5'),
            Probe('match', ' return match((int)$z){2=>5,default=>6}; ', '5'),
            Probe('nullable', ' $x ?int=2;return $x ?? 0; ', '2'),
            Probe('record', ' $x Slot; return $x->n; ', '1'),
            Probe('text', '  $s="hi";echo $s;return 5; ', 'hi5'),
            Probe('update', ' $n=1; $n++;return $n; ', '2'),
            Probe('vector', ' $a vector<int>=[2];return $a[0]; ', '2'),
        ],
    ),
    *comparisons(
        'child',
        'function child<A,B>(A $a,B $b):int where A:Integer,B:Integer {return (int)$a + (int)$b;} ',
        [
            Probe('byteCall', 'return child<T,byte>($z,(byte)5);', '7'),
            Probe('int16Call', 'return child<T,int16>($z,(int16)5);', '7',
                  extra_module='runtime-numeric'),
            Probe('intCall', 'return child<T,int>($z,5);', '7'),
            Probe('logicTruth', 'if ($z && $z) {return 1;}return 0;', '1'),
            Probe('savedConditional', '$k=$z>1 ? 5 : 6;return $k;', '5'),
            Probe('separateReturns', 'if ($z>1) {return 5;}return 6;', '5'),
            Probe('simplecast', 'return (int)(byte)$z;', '2',
                  generic_error='Unsupported explicit conversion from T to uint8'),
            Probe('uint32Call', 'return child<T,uint32>($z,(uint32)5);', '7',
                  extra_module='runtime-numeric'),
        ],
        main='echo probe<int>(2);',
    ),
    *comparisons(
        'fields',
        'data struct Slot<T> {public int $tag; public T $n; public string $name;} ',
        [
            Probe('dependent_compound', '$a[0]->n+=$z;return 5;', '513old'),
            Probe('dependent_store', '$a[0]->n=$z;return 5;', '512old'),
            Probe('dependent_update', '$a[0]->n++;return 5;', '512old'),
            Probe('fixed_compound', '$a[0]->tag+=1;return 5;', '521old'),
            Probe('fixed_store', '$a[0]->tag=5;return 5;', '551old'),
            Probe('fixed_text', '$a[0]->name="new";return 5;', '511new'),
            Probe('fixed_update', '$a[0]->tag++;return 5;', '521old'),
            Probe('int', 'return $a[0]->tag;', '111old'),
        ],
        parameters='vector<Slot<T>> &$a,T $z',
        main='$x Slot<int>={tag:1,n:1,name:"old"}; $a vector<Slot<int>>=[$x]; '
             'echo probe<int>($a,2),$a[0]->tag,$a[0]->n,$a[0]->name;',
    ),
    *comparisons(
        'fields',
        'struct Slot {public int $n=1;public function bump():int {$this->n++;return $this->n;} } '
        'function bump(int &$n):void {$n++;} ',
        [
            Probe('loop', ' foreach ($a as &$item) { $item->n++; } return 5; ', '52'),
            Probe('method', ' return $a[0]->bump(); ', '22'),
            Probe('read', ' return $a[0]->n; ', '11'),
            Probe('ref', ' bump($a[0]->n);return 5; ', '52'),
            Probe('update', ' $a[0]->n++;return 5; ', '52'),
            Probe('write', ' $a[0]->n=5;return 5; ', '55'),
        ],
        parameters='T $z,vector<Slot> &$a',
        main='$x Slot;$a vector<Slot>=[$x]; echo probe<int>(2,$a),$a[0]->n;',
    ),
    *comparisons(
        'more',
        'function two():int {return 2;} '
        'function pick<U>(U $x):U where U:Integer {return $x;} '
        'function left<A,B>(A $a,B $b):A where A:Integer,B:Integer {return $a;}  ',
        [
            Probe('closed_call', ' return pick<int>(2); ', '2'),
            Probe('constant_ternary', ' return $z>1 ? 5 : 6; ', '5'),
            Probe('fixed_float', ' $x=2.5;return (int)$x; ', '2'),
            Probe('foreach',
                  ' $a vector<int>=[2];$n=0;foreach ($a as $item) {$n+=$item;}return $n; ',
                  '2'),
            Probe('forward', ' return (int)pick<T>($z); ', '2'),
            Probe('hash', ' $a hash<int,string>=[];$a["a"]=5;return $a["a"]; ', '5'),
            Probe('helper_local', ' $n=two();return $n; ', '2'),
            Probe('logic_if', ' if ($z>1 && $z<3) {return 5;}return 6; ', '5'),
            Probe('logic_saved', ' $ok=$z>1 && $z<3;if ($ok) {return 5;}return 6; ', '5'),
            Probe('loop', '  $i=0;while ($i<3) {$i++;}return $i; ', '3'),
            Probe('mixed_call', ' return (int)left<T,int>($z,5); ', '2'),
            Probe('text_concat', ' $text="hello";$text.="!";return 5; ', '5'),
            Probe('text_local', ' $text="hello";return 5; ', '5'),
            Probe('typed_ternary', ' return (int)($z>1 ? $z : $z); ', '2'),
        ],
    ),
    *comparisons('g5', BASIC, [
        Probe('localSlot', '$x Slot; $a vector<Slot>=[$x]; $a[0]->n=5; return $a[0]->n;',
              '5'),
    ]),
    *comparisons('fields', BASIC, [
        Probe('isolatedRead', 'return $a[0]->n;', '1'),
    ], parameters='vector<Slot> &$a,T $z',
       main='$x Slot;$a vector<Slot>=[$x];echo probe<int>($a,2);'),
    *comparisons('g5', BASIC, [
        Probe('fixedSlot', '$a[0]->n=5; return $a[0]->n;', '55'),
    ], parameters='vector<Slot> &$a,T $z',
       main='$x Slot;$a vector<Slot>=[$x];echo probe<int>($a,2),$a[0]->n;'),
    *supplements(),
)
