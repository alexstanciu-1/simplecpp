"""Verify extraction from shared vector carriers independently of the caller's result layout."""

from shared_cases import Probe, comparisons
from shared_comparisons import main
from shared_owner_returns import TEXT


NULLABLE = '?vector<{}>'
CHECKED = 'result<vector<{}>>'
READ = f'$a vector<string>=probe<string>("{TEXT}");echo $a[0];'


def producer(wrapper, failure):
    return f'''
        function leaf<U>(U $x,bool $ok):{wrapper.format('U')} where U:Element {{
            echo "L";if(!$ok)return {failure};
            $v vector<U>=[$x];return $v;
        }}
    '''


def boundaries():
    # Keep one shared producer even when the caller is ordinary or explicitly specialized.
    for name, source, failure, destination in (
        ('nullable', NULLABLE, 'null', CHECKED),
        ('checked', CHECKED, 'new Exception("stop")', NULLABLE),
    ):
        leaf = producer(source, failure)
        yield from comparisons('relay', leaf, [
            Probe(name + '_direct', '$a vector<T>=leaf<T>($z,true);return count($a);', 'L1'),
            Probe(name + '_fault', '$a vector<T>=leaf<T>($z,false);return count($a);', 'L',
                  runtime_fault='carrier_no_value'),
        ], constraints='T:Element', type_arguments=('string',), arguments=f'"{TEXT}"')
        # The source and destination carry the same payload but encode failure differently.
        yield from comparisons('relay', leaf, [
            Probe(name + '_cross', '$a vector<T>=leaf<T>($z,true);return $a;', 'L' + TEXT),
        ], constraints='T:Element', type_arguments=('string',), result=destination.format('T'), main=READ)

    leaf = producer(NULLABLE, 'null')
    yield from comparisons('relay', leaf, [
        Probe('nullable_return', 'return leaf<T>($z,true);', 'L' + TEXT),
        Probe('nullable_return_saved', '$r=leaf<T>($z,true);return $r;', 'L' + TEXT),
        Probe('nullable_return_fault', 'return leaf<T>($z,false);', 'L', runtime_fault='carrier_no_value'),
        Probe('nullable_return_saved_fault', '$r=leaf<T>($z,false);return $r;', 'L',
              runtime_fault='carrier_no_value'),
    ], constraints='T:Element', type_arguments=('string',), result='vector<T>', main=READ)

    # The right operand must execute exactly once, only on the absent path.
    fallback = '''
        function other<U>(U $x):vector<U> where U:Element {
            echo "F";$v vector<U>=[$x];return $v;
        }
    '''
    for name, prep, left in (
        ('fallback', '', 'leaf<T>($z,$ok)'),
        ('fallback_saved', '$r=leaf<T>($z,$ok);', '$r'),
    ):
        yield from comparisons('relay', leaf + fallback, [
            Probe(name, prep + f'$a vector<T>={left}??other<T>($other);return $a;', 'LLF|' + TEXT + '|second'),
        ], parameters='T $z,T $other,bool $ok', constraints='T:Element', type_arguments=('string',),
           result='vector<T>', main=f'''
            $a=probe<string>("{TEXT}","second",true);
            $b=probe<string>("{TEXT}","second",false);
            echo "|",$a[0],"|",$b[0];
        ''')


CASES = tuple(boundaries())


if __name__ == '__main__':
    main(CASES, probe_only=True)
