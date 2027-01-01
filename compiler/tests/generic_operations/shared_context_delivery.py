"""Resolve collection literal arms while preserving lazy production and destination conversion."""

from shared_cases import Probe, comparisons
from shared_comparisons import main


EFFECTS = '''
function choose(int $n):bool {echo "S";return $n>0;}
function mark(int $n):int {echo $n;return $n;}
'''
TEST = 'choose((int)$z)'
LEFT = '[(T)mark(2)]'
RIGHT = '[(T)mark(8)]'
BOTH = 'echo probe<int>(2),"|",probe<int>(0);'
READ = '$a vector<int>=probe<int>(2);$b vector<int>=probe<int>(0);echo $a[0],"|",$b[0];'


def destinations(form, selection):
    for name, result in (('plain', 'vector<T>'), ('nullable', '?vector<T>'), ('checked', 'result<vector<T>>')):
        read = 'return (int)$a[0];' if name == 'plain' else '$v vector<T>=$a;return (int)$v[0];'
        yield from comparisons('local', EFFECTS, [
            Probe(f'local_{name}_{form}', f'$a {result}=({selection});' + read, 'S22|S88'),
        ], main=BOTH)
        yield from comparisons('return', EFFECTS, [
            Probe(f'return_{name}_{form}', f'return {selection};', 'S2S82|8'),
        ], result=result, main=READ)
        if name == 'checked':
            continue
        yield from comparisons('assign', EFFECTS, [
            Probe(f'assign_{name}_{form}', f'$a {result}=[(T)7];$a={selection};' + read, 'S22|S88'),
        ], main=BOTH)
    yield from comparisons('argument', EFFECTS + '''
        function first<U>(vector<U> $a):int where U:Integer {return (int)$a[0];}
    ''', [
        Probe('argument_' + form, f'return first<T>({selection});', 'S22|S88'),
    ], main=BOTH)
    # A concrete nullable argument also needs the payload before its conversion.
    fixed = selection.replace('(T)mark', 'mark')
    yield from comparisons('argument', EFFECTS + 'function pick(?vector<int> $a):int {return $a[0];} ', [
        Probe('argument_nullable_' + form, f'return pick({fixed});', 'S22|S88'),
    ], main=BOTH)


CASES = (
    *destinations('ternary', f'{TEST}?{LEFT}:{RIGHT}'),
    *destinations('match', f'match(true) {{{TEST}=>{LEFT},default=>{RIGHT}}}'),
    *comparisons('nested', EFFECTS, [
        Probe('nested', """
            $a vector<int>=choose((int)$z)?match(true){$z>1=>[mark(2)],default=>[mark(4)]}:[mark(8)];
            return $a[0];
        """, 'S22|S88'),
        Probe('empty', """
            $v vector<int>=[7];
            $a vector<int>=match(true){choose((int)$z)=>[],default=>$v};
            return count($a);
        """, 'S0|S1'),
    ], main=BOTH),
    *comparisons('reject', '', [
        Probe('bad_ternary', '$a vector<int>=$z>0?[7]:[new Exception("bad")];return 0;', '',
              source_error='Unsupported explicit conversion from Exception to int64'),
        Probe('bad_match', '$a vector<int>=match(true){$z>0=>[7],default=>["k"=>8]};return 0;', '',
              source_error='Invalid initializer for vector'),
        Probe('reassign_result', '$a result<vector<int>>=[7];$a=$z>0?[2]:[8];return 0;', '',
              source_error='A result local can only be initialized once'),
    ]),
    *comparisons('reject', 'function pick(result<vector<int>> $a):int {return 1;} ', [
        Probe('checked_parameter', 'return pick($z>0?[2]:[8]);', '',
              source_error='Unavailable runtime specialization: result<vector<int>>'),
    ]),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
