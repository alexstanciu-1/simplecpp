"""Exercise the same expression occurrences through direct and descriptor bindings."""
import re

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
    # The low bit reaches the sign position before the second shift.
    *comparisons('operations', MARK, [
        Probe('shifts', '''
            echo (int)(($x << 7) >> 7),"|";
            return (int)(($y << 7) >> 7);
        ''', '-1|1', extra_module='runtime-numeric'),
        Probe('unary_updates', '''
            echo (int)(-$x),"|",(int)(~$y),"|",(int)$y++,"|",(int)$y,"|";
            return (int)(--$y);
        ''', '13|0|255|0|255', extra_module='runtime-numeric'),
        Probe('predicates', '''
            $ok=$x < 0 && $y > mark(254);
            if ($x > 0 && $y < mark(256)) {return 9;}
            return $ok ? (int)$x + (int)$y : 0;
        ''', 'M254242', extra_module='runtime-numeric'),
        Probe('shift_fault', 'return (int)($y << mark(8));', 'M8',
              extra_module='runtime-numeric', runtime_fault='shift_count_out_of_range'),
    ], parameters='A $x,B $y', binders=('A', 'B'), constraints='A:Integer,B:Integer',
       type_arguments=('int8', 'byte'), arguments='(int8)-13,(byte)255'),
    # Run the same delivery at the inclusive upper bound and one past it.
    *comparisons('conversions', MARK, [
        Probe(name, f'$v T={rhs};return mark((int)$v);', 'M255M255255|M256',
              runtime_fault='integer_cast_out_of_range')
        for name, rhs in [('implicit', 'mark($n)'), ('explicit', '(T)(T)mark($n)')]
    ], parameters='T $z,int $n', type_arguments=('byte',),
       main='echo probe<byte>(1,255),"|",probe<byte>(1,256);'),
    *comparisons('conversions', MARK, [
        Probe('lazy_truth', '''
            $ok=(bool)(int)$z;
            return $ok ? (int)(T)mark(42) : (int)(T)mark(256);
        ''', 'M4242'),
    ], type_arguments=('byte',), arguments='(byte)7'),
    *comparisons('integer', '', [
        Probe('width', 'return (int)($z + $z);', '14', extra_module='runtime-numeric'),
        Probe('checked', 'return (int)(T)((int)$z+123);', '', extra_module='runtime-numeric', runtime_fault='integer_cast_out_of_range'),
    ], type_arguments=('int8',), arguments='(int8)7'),
)


def check_addition(folder, case):
    """Fixed word addition retains the ordinary flags even inside a shared function."""
    if case.name not in ('ordered', 'width'):
        return
    bodies = [body for path in folder.rglob('*.ll')
              for body in re.findall(r'^define [^\n]*?@[^ (]*probe[^ (]*\([^\n]*?\{(.*?)^\}', path.read_text(), re.M | re.S)]
    body, = bodies
    additions = re.findall(r' = (add(?: nsw)?) i64 %[^,]+, %', body)
    expected = 'add' if case.name == 'width' and case.mode == 'shared' else 'add nsw'
    if additions != [expected]:
        raise AssertionError(f'{case.name} {case.mode} expected {expected}, found {additions}')


if __name__ == '__main__':
    main(CASES, probe_only=True, inspect_ir=check_addition)
