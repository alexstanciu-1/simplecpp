"""Reorder projected collections, binder widths, fixed inputs and a real receiver."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


VECTOR = 'vector<A> &$v'
TABLE = 'hash<B,string> &$h'
READ = '100*(int)$v[0]+10*(int)$h["k"]'
SETUP = '$v vector<int>=[3];$h hash<byte,string>=["k"=>4];'


def mixed(name, parameters, arguments, *, reverse=False, pad='7', nested=False):
    # Distinct digits expose swapped values, even when both headers are still live.
    types = ('byte', 'int') if reverse else ('int', 'byte')
    call = f'probe<{",".join(types)}>({arguments})'
    entry = SETUP + f'echo {call},"|",$v[0],"|",$h["k"];'
    prelude = ''
    body = f'return {READ}+{pad};'
    if nested:
        prelude = f'''
            function leaf<X,Y>(hash<X,string> &$h,int $pad,vector<Y> &$v):int
                where X:Integer,Y:Integer {{{body}}}
        '''
        body = 'return leaf<B,A>($h,$pad,$v);'
    yield from comparisons('relay' if nested else 'mixed', prelude,
                           [Probe(name, body, '347|3|4')], parameters=parameters,
                           binders=('B', 'A') if reverse else ('A', 'B'),
                           constraints='A:Integer,B:Integer', type_arguments=types, main=entry)


def buffers():
    for first in (True, False):
        parameters = 'buffer<B> &$a,A $n' if first else 'A $n,buffer<B> &$a'
        arguments = '$a,"s"' if first else '"s",$a'
        order = 'first' if first else 'last'
        call = f'probe<string,int>({arguments})'
        for name, body, result, setup, expected in (
            ('empty', 'return $n;', 'A', '', 's'),
            ('read', '$saved A=$n;return $a->read_initialized(0);', 'B',
             '$a->grow_to(1);$a->construct_next(2);', '2'),
        ):
            yield from comparisons('buffer', '', [Probe(f'{name}_{order}', body, expected)],
                                   parameters=parameters, binders=('A', 'B'), constraints='',
                                   type_arguments=('string', 'int'), result=result,
                                   main=f'$a buffer<int>;{setup}echo {call};')

    # A result-only binder still needs its own cast provider.
    for name, prefix, argument in (('result', '', ''), ('result_pad', 'int $n,', '7,')):
        yield from comparisons('buffer', '', [
            Probe(name, 'return (A)$a->initialized_count();', '1'),
        ], parameters=prefix + 'buffer<B> &$a', binders=('A', 'B'), constraints='A:Integer',
           type_arguments=('int', 'int'), result='A',
           main=f'$a buffer<int>;$a->grow_to(1);$a->construct_next(2);echo probe<int,int>({argument}$a);')


COUNTER = '''
data struct Counter<C> {
    public C $base;
    public int $tag;
    public function score<U>(vector<U> &$v,U $z):int where U:Integer {
        return 100*(int)$v[0]+10*(int)$z+$this->tag;
    }
}
'''


def receiver(name, prelude, body):
    yield from comparisons('receiver', prelude, [Probe(name, body, '347|3')],
                           parameters='vector<T> &$v,T $z',
                           main='$v vector<int>=[3];echo probe<int>($v,4),"|",$v[0];')


CASES = (
    *mixed('vector', f'{VECTOR},{TABLE}', '$v,$h'),
    *mixed('hash', f'{TABLE},{VECTOR}', '$h,$v'),
    *mixed('leading', f'int $pad,{VECTOR},{TABLE}', '7,$v,$h', pad='$pad'),
    *mixed('reordered', f'int $pad,{TABLE},{VECTOR}', '7,$h,$v', reverse=True, pad='$pad'),
    *mixed('unused', f'int $pad,{TABLE},{VECTOR}', '9,$h,$v'),
    *mixed('nested', f'int $pad,{VECTOR},{TABLE}', '7,$v,$h', pad='$pad', nested=True),
    *buffers(),
    *receiver('free', '', 'return 100*(int)$v[0]+10*(int)$z+7;'),
    *receiver('method', COUNTER, '$x Counter<T>={base:$z,tag:7};return $x->score<T>($v,$z);'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
