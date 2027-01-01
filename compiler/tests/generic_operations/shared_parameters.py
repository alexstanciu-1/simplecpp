"""Compare closed parameters beside symbolic inputs and results on Runtime 2."""
from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_signatures import MANAGED, SLOT


def parameters():
    # Returning the parameter checks the complete closed result. Returning T
    # instead keeps the descriptor result live beside the ordinary parameter.
    for shape, setup, read, update, old, new in [
        ('float', '$x=3.5;', '$x', '$x+=1.0;', '3.5', '4.5'),
        ('Slot', '$x Slot;', '$x->n', '$x->n++;', '7', '8'),
    ]:
        for mode, declaration in [('value', f'{shape} $x'), ('const', f'const {shape} &$x'),
                                  ('mutable', f'{shape} &$x')]:
            before = old if mode == 'const' else new
            after = new if mode == 'mutable' else old
            write = '' if mode == 'const' else update
            for result in ('closed', 'dependent'):
                name = f'{shape.lower()}_{mode}_{result}'
                call = '$got=probe<byte>(2,$x);'
                if result == 'closed':
                    body = write + 'return $x;'
                    output = f'{before}|{after}'
                    show = read.replace('$x', '$got')
                else:
                    body = write + f'echo {read},":";return $z;'
                    output = f'{before}:2|{after}'
                    show = '$got'
                yield from comparisons('parameters', SLOT, [Probe(name, body, output)],
                    parameters='T $z,' + declaration, type_arguments=('byte',),
                    result=shape if result == 'closed' else 'T',
                    main=setup + call + f'echo {show},"|",{read};')


def managed_arguments():
    # The leaf, relay and caller own distinct copies. Codes identify each
    # destruction. Both surviving owners must also retain the original text.
    body = """
        $m->code=(int)$z;
        $m->text="changed inside the receiving function";
        echo $m->text,"|";
        return $m->code;
    """
    entry = '$m Message; $m->code=7; echo probe<int>(2,$m),"|",$m->code,":",$m->text;'
    first = 'changed inside the receiving function|'
    last = '|7:a managed message beyond inline storageD7'
    yield from comparisons('managed', MANAGED, [Probe('managed_value', body, first + '2D2' + last)],
                           parameters='T $z,Message $m', main=entry)
    # Two nonliteral arguments require a staging copy. Its moved-from code
    # remains observable after the parameter is destroyed and before output.
    yield from comparisons('managed', MANAGED, [Probe('managed_staged', body, first + 'D2D72' + last)],
                           parameters='T $z,Message $m', main='$n=2;' + entry.replace('(2,$m)', '($n,$m)'))
    for mode in ('ordinary', 'shared', 'explicit'):
        if mode == 'shared':
            signature = 'function leaf<U>(U $z,Message $m):int where U:Integer'
            call = 'leaf<T>($z,$m)'
        else:
            signature = 'function leaf(int $z,Message $m):int'
            call = 'leaf($z,$m)'
        prelude = MANAGED + signature + ' {' + body + '} '
        forward = f'$m->code=4; $v={call}; echo "R",$m->code,":",$m->text,"|"; return $v;'
        output = first + 'D2D4R4:a managed message beyond inline storage|2D4' + last
        group = 'relay' if mode == 'shared' else 'managed'
        cases = comparisons(group, prelude, [Probe('managed_relay', forward, output)],
                            parameters='T $z,Message $m', main=entry)
        yield next(case for case in cases if case.mode == mode)


CASES = (
    *parameters(),
    *managed_arguments(),
    # The outer binder stays open while a separately bound call consumes a
    # closed record and float. The explicit route specializes only probe.
    *comparisons('mixed', SLOT, [
        Probe('shared_caller', 'echo $r->n,":"; return $x;', '9:7:3.5'),
    ], parameters='T $z,Slot $r,float $x', result='float', main="""
        function caller<U>(U $u):float where U:Integer {
            $r Slot; echo (int)$u,":"; return probe<int>(2,$r,3.5);
        }
        echo caller<byte>(9);
    """),
    *comparisons('mixed', '', [
        Probe('managed_binder', 'echo $x,":"; return $z;', '3.5:a managed element beyond inline storage'),
    ], parameters='T $z,float $x', constraints='T:Element', type_arguments=('string',),
       arguments='"a managed element beyond inline storage",3.5', result='T'),
    *comparisons('readonly', SLOT, [
        Probe('const_write', '$x->n++; return $z;', '', source_error='Cannot write through read-only reference'),
    ], parameters='T $z,const Slot &$x', result='T', main='$x Slot; echo probe<int>(2,$x);'),
    *comparisons('mixed', SLOT, [
        Probe('reordered', 'echo (int)$a,":",$x,":",$r->n,":"; return $b;', '300:3.5:7:2'),
    ], parameters='B $b,float $x,A $a,const Slot &$r', binders=('A', 'B'),
       constraints='A:Integer,B:Integer', type_arguments=('int', 'byte'), result='B',
       main='$r Slot; echo probe<int,byte>(2,3.5,300,$r);'),
    *comparisons('mixed', SLOT + '''
        function adjust(float &$x,Slot &$r):void {$x+=1.0; $r->n++;}
    ''', [
        Probe('ordinary_call', 'adjust($x,$r);return $z;', '2|4.5|8'),
    ], parameters='float &$x,T $z,Slot &$r', result='T',
       main='$x=3.5;$r Slot; echo probe<int>($x,2,$r),"|",$x,"|",$r->n;'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
