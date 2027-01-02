"""Check statement flow and closed expressions inside ordinary and generic probes."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


BOTH = 'echo probe<int>(2),"|",probe<int>(0);'
CELL = """
class Cell {
    public int $n=5;
    public function value(int $i):int {return $this->n+$i;}
}
"""
CASES = (
    *comparisons('joins', '', [
        Probe('continuing_move', """
            $a vector<int>=[7];
            if ($z>1) {$saved=move($a);echo $saved[0];}
            return $a[0];
        """, '', source_error='Value may already be moved'),
        Probe('returning_move', """
            $a vector<int>=[7];
            if ($z>1) {
                $saved=move($a);
                return $saved[0]+1;
            }
            return $a[0];
        """, '8|7'),
        Probe('nested_exit', """
            $n=0;
            try {
                while ($n<3) {
                    $n++;
                    if ($n===1) {continue;}
                    if ($z>1) {return $n;}
                    break;
                }
            } finally {echo "F",$n;}
            return $n+1;
        """, 'F22|F23'),
        Probe('dead_statement', 'if ($z>0) {return 1;} else {return 2;} return 3;', '',
              source_error='Statements after return are outside the entry slice'),
    ], main=BOTH),
    *comparisons('control', '', [
        Probe('switch', '''
            switch ((int)$z) {
                case 2: return 5;
                default: return 3;
            }
        ''', '5|3'),
        # Even a false first test must execute the body once.
        Probe('post_test', '$r=0; do {$r++;} while ($r<$z); return $r;', '2|1'),
        Probe('block', '{ $r=5; return $r; }', '5|5'),
        Probe('interpolation', '$n=5; echo "num=$n"; return $n;', 'num=55|num=55'),
    ], main=BOTH),
    *comparisons('constants', 'const int FIVE=5; ', [
        Probe('global', 'return FIVE;', '5'),
    ]),
    *comparisons('constants', 'class C {public const int FIVE=5;} ', [
        Probe('qualified', 'return C::FIVE;', '5'),
    ]),
    *comparisons('constants', 'const string LABEL="text beyond inline capacity"; ', [
        Probe('text_constant', 'echo LABEL; return (int)$z;', 'text beyond inline capacity2'),
    ]),
    *comparisons('nullsafe', CELL, [
        Probe('absent_field', '$x ?Cell=null; return $x?->n ?? 5;', '5'),
        Probe('present_field', '$x ?Cell=new Cell(); return $x?->n ?? 3;', '5'),
    ]),
    *comparisons('nullsafe', CELL, [
        # The argument is evaluated exactly once on the present path and skipped on null.
        Probe('method', '''
            $x ?Cell=null;
            if ($z>0) {$x=new Cell();}
            $calls=0;
            $value=$x?->value(++$calls) ?? 3;
            return 10*$calls+$value;
        ''', '16|3'),
    ], main=BOTH),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
