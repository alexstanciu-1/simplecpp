"""By-value record parameters must isolate each owned field at both call boundaries."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


FILENAME = 'compilation-unit-with-a-managed-filename.phs'
FIELDS = 'public string $filename;public vector<X> $nodes;'
INIT = f'$v vector<int>=[2];$a CompilationUnit<int>={{filename:"{FILENAME}",nodes:$v}};'
OBSERVE = 'count($a->nodes),"|",(int)$a->nodes[0],"|",$a->filename'
STORED = '1|2|' + FILENAME


def relay(name, fields, init, body, result, observe, stored, *, element='int', constraint='Integer',
          helper='', call='$r=leaf<T>($a);', shared_error=None):
    # Observe the intermediate caller as well. A copy made only by main would mask a forwarded alias.
    source = f'''
        data struct CompilationUnit<X> {{{fields}}}
        function leaf<U>(CompilationUnit<U> $unit):int where U:{constraint} {{{body}}}
        {helper}
    '''
    yield from comparisons('relay', source, [
        Probe(name, call + f'echo $r,"|",{observe},"|";return 7;',
              f'{result}|{stored}|7|{stored}', shared_error=shared_error),
    ], parameters='CompilationUnit<T> $a', constraints='T:' + constraint, type_arguments=(element,),
       main=init + f'echo probe<{element}>($a),"|",{observe};')


def nested_calls():
    # Keep the managed sibling live while the leaf reallocates its private vector and unwinds.
    grow = 'echo $unit->filename,"|";$unit->nodes[]=(U)3;'
    for name, call, trace in (
        ('local', '$b CompilationUnit<T>=$a;$r=leaf<T>($b);', FILENAME + '|2'),
        ('selected', '$r=leaf<T>(count($a->nodes)>0?$a:$a);', FILENAME + '|2'),
        ('temporary', '$v vector<T>=[(T)2];$r=leaf<T>({filename:"B",nodes:$v});', 'B|2'),
        ('discard', 'leaf<T>($a);$r=count($a->nodes);', FILENAME + '|1'),
    ):
        yield from relay(name, FIELDS, INIT, grow + 'return count($unit->nodes);', trace,
                         OBSERVE, STORED, call=call)
    yield from relay('empty', FIELDS, INIT.replace('[2]', '[]'), grow + 'return count($unit->nodes);',
                     FILENAME + '|1', 'count($a->nodes)', '0')
    yield from comparisons('relay', 'data struct CompilationUnit<X> {' + FIELDS + '} ' + """
        function leaf<U>(CompilationUnit<U> $unit):int where U:Integer {
            $unit->nodes[]=(U)3;return count($unit->nodes);
        }
    """, [
        Probe('pending', 'try{return leaf<T>($a);}finally{echo "F";}', 'F2|' + STORED),
    ], parameters='CompilationUnit<T> $a', main=INIT + 'echo probe<int>($a),"|",' + OBSERVE + ';')
    yield from relay('second', FIELDS, INIT, grow + 'return count($unit->nodes);',
                     FILENAME + '|21', OBSERVE, STORED, call='$r=middle<T>($a);', helper="""
        function middle<V>(CompilationUnit<V> $x):int where V:Integer {
            $r=leaf<V>($x);return $r*10+count($x->nodes);
        }
    """)
    yield from relay('throw', FIELDS, INIT, grow + 'throw new Exception("stop");',
                     FILENAME + '|stop|0', OBSERVE, STORED, call="""
        $r=0;
        try {$r=leaf<T>($a);}
        catch(Exception $e) {echo $e->get_message(),"|";}
    """)


def buffers():
    start = '$v->grow_to(1);$v->construct_next(2);'
    grow = '$unit->nodes->grow_to(2);$unit->nodes->construct_next((U)4);'
    count = '$a->nodes->initialized_count()'
    for name, args in (
        ('buffer', ''), ('inline', ',2'), ('wide', ',0,64'), ('wide_inline', ',2,64'), ('spill', ',1,64'),
    ):
        yield from relay(name, f'public buffer<X{args}> $nodes;',
                         f'$v buffer<int{args}>;' + start + '$a CompilationUnit<int>={nodes:$v};',
                         grow + 'return $unit->nodes->initialized_count();', '2', count, '1')

    yield from relay('inline_text', 'public buffer<X,2,64> $nodes;',
                     f'$v buffer<string,2,64>;$v->construct_next("{FILENAME}");'
                     '$a CompilationUnit<string>={nodes:$v};',
                     '$unit->nodes->construct_next($unit->nodes->read_initialized(0));'
                     'return $unit->nodes->initialized_count();', '2', count, '1',
                     element='string', constraint='Element')

    # Two equal field types share a descriptor but reserve independent snapshots.
    # With one trailing tag byte each, 127 int64s fit exactly twice in 2048 bytes.
    for name, extent, error in (
        ('inline_limit', 127, None),
        ('inline_over', 128, 'plan.record_provider'),
    ):
        yield from relay(name, f'public buffer<X,{extent}> $other;public buffer<X,{extent}> $nodes;',
                         f'$v buffer<int,{extent}>;' + start + '$a CompilationUnit<int>={other:$v,nodes:$v};',
                         grow + 'return $unit->nodes->initialized_count()+$unit->other->initialized_count();',
                         '3', count, '1', shared_error=error)


def programs():
    # Direct entry distinguishes a bad record parameter from a failed onward call.
    yield from comparisons('direct', 'data struct CompilationUnit<X> {' + FIELDS + '} ', [
        Probe('direct', '$a->nodes[]=(T)3;return count($a->nodes);', '2|' + STORED),
    ], parameters='CompilationUnit<T> $a', main=INIT + 'echo probe<int>($a),"|",' + OBSERVE + ';')

    yield from relay('single', 'public vector<X> $nodes;', '$v vector<int>=[2];$a CompilationUnit<int>={nodes:$v};',
                     'return count($unit->nodes);', '1', 'count($a->nodes)', '1')
    for name, body, result in (
        ('read', 'return count($unit->nodes);', '1'),
        ('append', 'echo $unit->filename,"|";$unit->nodes[]=(U)3;return count($unit->nodes);', FILENAME + '|2'),
        ('update', '$unit->nodes[0]=(U)3;return (int)$unit->nodes[0];', '3'),
    ):
        yield from relay(name, FIELDS, INIT, body, result, OBSERVE, STORED)

    yield from relay('fixed', 'public int $tag;public vector<X> $nodes;',
                     '$v vector<int>=[2];$a CompilationUnit<int>={tag:5,nodes:$v};',
                     '$unit->nodes[]=(U)3;return $unit->tag+count($unit->nodes);', '7',
                     '$a->tag,"|",count($a->nodes)', '5|1')
    yield from relay('multiple', 'public vector<X> $nodes;public vector<X> $more;',
                     '$v vector<int>=[2];$w vector<int>=[8,9];$a CompilationUnit<int>={nodes:$v,more:$w};',
                     '$unit->nodes[]=$unit->more[0];return count($unit->nodes)*10+(int)$unit->nodes[1];',
                     '28', 'count($a->nodes),"|",(int)$a->more[0]', '1|8')

    yield from relay('hash', 'public hash<X,string> $nodes;',
                     '$v hash<int,string>=["key"=>2];$a CompilationUnit<int>={nodes:$v};',
                     '$unit->nodes["key"]=(U)3;return (int)$unit->nodes["key"];', '3',
                     '(int)$a->nodes["key"]', '2')

    buffer = '$v buffer<int>;$v->grow_to(1);$v->construct_next(2);'
    yield from buffers()
    yield from relay('buffer_vector', 'public buffer<X> $nodes;public vector<X> $items;',
                     buffer + '$w vector<int>=[8,9];$a CompilationUnit<int>={nodes:$v,items:$w};',
                     'return $unit->nodes->initialized_count()+count($unit->items);', '3',
                     '$a->nodes->initialized_count(),"|",count($a->items)', '1|2')
    yield from relay('text', FIELDS,
                     f'$v vector<string>=["{FILENAME}"];$a CompilationUnit<string>={{filename:"a",nodes:$v}};',
                     '$unit->nodes[]=$unit->nodes[0];return count($unit->nodes);', '2',
                     'count($a->nodes),"|",$a->filename', '1|a', element='string', constraint='Element')


CASES = (*programs(), *nested_calls())


if __name__ == '__main__':
    main(CASES, probe_only=True)
