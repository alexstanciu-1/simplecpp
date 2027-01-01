"""Resolve a vector literal against a unique payload and observe the resulting carrier."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


READ = '$a vector<int>=probe<int>(2);echo count($a),"|",$a[0];'
EMPTY = '$a vector<int>=probe<int>(2);echo count($a);'
TEXT = 'managed value beyond inline string capacity'


def returns():
    for kind, wrapper in (('plain', '{}'), ('nullable', '?{}'), ('checked', 'result<{}>')):
        for shape, payload, value in (('fixed', 'vector<int>', '(int)$z'), ('open', 'vector<T>', '$z')):
            result = wrapper.format(payload)
            name = kind + '_' + shape
            yield from comparisons(kind, '', [
                Probe(name, f'return [{value}];', '1|2'),
                Probe(name + '_named', f'$v {payload}=[{value}];return $v;', '1|2'),
            ], result=result, main=READ)
        yield from comparisons(kind, '', [
            Probe(kind + '_empty', 'return [];', '0'),
        ], result=wrapper.format('vector<T>'), main=EMPTY)
        yield from comparisons(kind, '', [
            Probe(kind + '_text', 'return [$z];', TEXT),
        ], result=wrapper.format('vector<T>'), constraints='T:Element', type_arguments=('string',),
           main=f'$a vector<string>=probe<string>("{TEXT}");echo $a[0];')


CASES = (
    *returns(),
    *comparisons('local', '', [
        Probe('local_plain', '$a vector<int>=[(int)$z];return $a[0];', '2'),
    ]),
    # The caller supplies the concrete result carrier. Each literal evaluates the same generic element.
    *comparisons('local', '', [
        Probe('local_nullable', 'return (int)$z;', '2'),
    ], main='$a ?vector<int>=[probe<int>(2)];echo $a[0];'),
    *comparisons('local', '', [
        Probe('local_checked', 'return (int)$z;', '2'),
    ], main='$a result<vector<int>>=[probe<int>(2)];$v vector<int>=$a;echo $v[0];'),
    *comparisons('reject', '', [
        Probe('assign_checked', 'return (int)$z;', '', source_error='A result local can only be initialized once'),
    ], main='$v vector<int>=[7];$a result<vector<int>>=$v;$a=[probe<int>(2)];'),
    *comparisons('reject', '', [
        Probe('parameter', 'return (int)$z;', '', source_error='Unavailable runtime specialization: result<vector<'),
    ], parameters='T $z,result<vector<T>> $a', arguments='2,[]'),
    *comparisons('reject', '', [
        Probe('text_parameter', 'return (int)$z;', '', source_error='Result parameters are unavailable'),
    ], parameters='T $z,result<vector<string>> $a', arguments='2,[]'),
    *comparisons('reject', '', [
        Probe('invalid_element', 'return [new Exception("bad")];', '',
              source_error='Unsupported explicit conversion from Exception to int64'),
        Probe('invalid_key', 'return ["key"=>(int)$z];', '', source_error='Invalid initializer for vector'),
    ], result='result<vector<int>>', main=READ),
    *comparisons('reject', '', [
        # An empty literal still needs a collection payload. Untyped lists have SDK-specific defaults.
        Probe('empty_noncollection', 'return [];', '',
              source_error='Destination has no published collection initialization capability'),
        Probe('noncollection', 'return [(int)$z];', '',
              source_error='Destination has no published collection initialization capability'),
    ], result='result<int>', main='$x=probe<int>(2);'),
    *comparisons('reject', '', [
        Probe('unextracted', 'return [(int)$z];', '', source_error='Indexed read requires a vector'),
    ], result='result<vector<int>>', main='echo probe<int>(2)[0];'),
    *comparisons('observe', '', [
        Probe('take', 'if($z<1)return new Exception("bad");return [$z];', '2|bad'),
    ], result='result<vector<T>>', main='''
        if(take($a)=probe<int>(2)){echo $a[0];}
        $b=probe<int>(0);echo "|",$b->error()->get_message();
    '''),
    *comparisons('observe', '', [
        Probe('presence', 'if($z<1)return null;return [];', 'true|0|true'),
    ], result='?vector<T>', main='''
        $a=probe<int>(2);$b=probe<int>(0);echo isset($a),"|",count($a),"|",($b===null);
    '''),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
