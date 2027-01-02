"""Exercise the same expression occurrences through direct and descriptor bindings."""
from shared_cases import Probe, comparisons
from shared_comparisons import main


MARK = 'function mark(int $n):int {echo "M",$n;return $n;} '
TEXT = 'managed sibling beyond inline capacity'
CASES = (
    *comparisons('values', MARK, [
        Probe('ordered', 'return (int)$z > 1 ? mark((int)$z) + mark(3) : mark(0);', 'M2M35'),
        Probe('fixed', '$x int32=(int32)mark(3);$x+=(int32)4;return (int)$x+(int)$z;', 'M39', extra_module='runtime-numeric'),
        Probe('discard', 'mark((int)$z);return (int)$z;', 'M22'),
    ]),
    *comparisons('uses', MARK + 'function bump(int &$x):void {$x++;} ', [
        Probe('selection', '''
            $x=3;$y=7;
            bump(mark((int)$z)>1 ? $x : $y);
            (mark((int)$z)<1 ? $x : $y)+=2;
            $a vector<int> = [$x,$y];
            return 10*$a[0]+$a[1];
        ''', 'M2M249'),
    ]),
    *comparisons('reads', 'data struct Row<T> {public int $fixed;public T $value;public string $text;} ', [
        Probe('second_binder', '''
            echo $row->text,"|";
            return $row->fixed + (int)$row->value + (int)$bias;
        ''', TEXT + '|254|255|' + TEXT),
        Probe('snapshot', '''
            $saved=$row;
            $row->value++;$row->text="new";
            echo $saved->text,"|";
            return (int)$saved->value - (int)$row->value;
        ''', TEXT + '|255|0|new'),
    ], parameters='A $bias,Row<B> &$row', binders=('A', 'B'), constraints='A:Integer,B:Integer',
       type_arguments=('int', 'byte'), main=f'''
        $row Row<byte>={{fixed:-4,value:255,text:"{TEXT}"}};
        echo probe<int,byte>(3,$row),"|",(int)$row->value,"|",$row->text;
    '''),
    *comparisons('integer', '', [
        Probe('width', 'return (int)($z + $z);', '14', extra_module='runtime-numeric'),
        Probe('checked', 'return (int)(T)((int)$z+123);', '', extra_module='runtime-numeric', runtime_fault='integer_cast_out_of_range'),
    ], type_arguments=('int8',), arguments='(int8)7'),
)


if __name__ == '__main__':
    main(CASES, probe_only=True)
