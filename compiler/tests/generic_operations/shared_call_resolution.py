"""Cross written order, defaults, ordinary callback inputs and collection ownership."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


MARK = 'function mark(int $n):int {echo "M",$n;return $n;} '
CASES = (
    *comparisons('resolution', """
        function saved<U>(U $a,U $b):U where U:Element {$a=$b;$a=$b;return $a;}
    """, [
        Probe('staged', '$x=saved<T>($a,$b);return saved<T>($x,$b);', 'second value that exceeds inline string storage'),
    ], parameters='T $a,T $b', constraints='T:Element', type_arguments=('string',), result='T',
       arguments='"first value that exceeds inline string storage","second value that exceeds inline string storage"'),
    *comparisons('resolution', MARK, [
        Probe('written', 'echo "B";return 100*(int)$z+10*$x+$y;', 'M4M2B234'),
    ], parameters='T $z,int $x=3,int $y=5', arguments='y:mark(4),z:mark(2)'),
    *comparisons('resolution', MARK, [
        Probe('snapshot', '$v[0]=$z;return count($v)+(int)$v[0];', 'M45|2'),
    ], parameters='vector<T> $v,T $z', main='''
        $a vector<int>=[2];echo probe<int>(z:mark(4),v:$a),"|",$a[0];
    '''),
    *comparisons('resolution', MARK, [
        Probe('invoke', 'return $f((int)$z)+$offset;', 'M2M25'),
    ], parameters='T $z,function<int(int)> $f,int $offset=3', arguments='f:mark(...),z:mark(2)'),
    *comparisons('published', MARK, [
        Probe('runtime_named', 'return str_repeat(times:mark((int)$z),string:"xy");', 'M2xyxy'),
        Probe('runtime_arity', 'return str_repeat("xy");', '',
              source_error='Argument count mismatch for function: str_repeat'),
    ], result='string'),
    *comparisons('resolution', '', [
        Probe('bad_label', 'return (int)$z;', '', source_error='Unknown named argument: bad'),
    ], arguments='bad:2'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
