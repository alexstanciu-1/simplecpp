"""Check indexed row updates, stored state and rejected writes through shared PHS bodies."""
import argparse
from dataclasses import replace
import os
from pathlib import Path
from tempfile import TemporaryDirectory

from shared_cases import Probe, comparisons
from shared_comparisons import check, definitions, verify_ir
from writable_inline_paths import llvm


ROW = """
data struct Row<T> {public int $left; public T $value; public int $right; public string $text;}
"""
PARAMETERS = 'vector<Row<T>> &$a,T $z'
MAIN = """
$x Row<int>={left:1,value:3,right:7,text:"old"};
$a vector<Row<int>>=[$x];
$result=probe<int>($a,2);
echo $result,"|",$a[0]->left,":",$a[0]->value,":",$a[0]->right,":",$a[0]->text,
     "|",$x->left,":",$x->value,":",$x->right,":",$x->text;
"""
ORIGINAL = '|1:3:7:old'

# The same neighboring writes must also straddle a wider managed binder.
def managed_rows():
    text = 'stored managed value beyond inline storage'
    main = MAIN.replace('value:3', f'value:"{text}"').replace('($a,2)', '($a)')
    probe = Probe('wide', '$a[0]->left=5; $a[0]->right+=4; return 9;', f'9|5:{text}:11:old|1:{text}:7:old')
    for case in comparisons('members', ROW, [probe], parameters='vector<Row<T>> &$a', main=main):
        source = case.source.replace('where T:Integer', 'where T:Element').replace('<int>', '<string>')
        yield replace(case, source=source)


def narrow_rows():
    # A signed narrow update must replace the entire normalized field, including the sign bits.
    main = MAIN.replace('value:3', 'value:32767').replace('($a,2)', '($a)')
    probe = Probe('narrow', 'return (int)(++$a[0]->value);', '-32768|1:-32768:7:old|1:32767:7:old',
                  extra_module='runtime-numeric')
    for case in comparisons('members', ROW, [probe], parameters='vector<Row<T>> &$a', main=main):
        yield replace(case, source=case.source.replace('<int>', '<int16>'))


def selected_text():
    # Keep the first published snapshot alive across a second, discarded assignment.
    main = MAIN.replace('value:3', 'value:"old"').replace(
        '($a,2)', '($a,"first value beyond inline storage","second value beyond inline storage")')
    probe = Probe('selected_text', '''
        $saved=(($a[0]->left>0 ? $a[0]->value : $a[99]->value)=$z);
        (($a[0]->left<0 ? $a[99]->value : $a[0]->value)=$q);
        return $saved;
    ''', 'first value beyond inline storage|1:second value beyond inline storage:7:old|1:old:7:old')
    for case in comparisons('members', ROW, [probe], parameters=PARAMETERS + ',T $q', main=main):
        source = case.source.replace('<int>', '<string>').replace('int $z,int $q):int', 'string $z,string $q):string')
        yield replace(case, source=source.replace(':int where T:Integer', ':T where T:Element'))


CASES = (
    *managed_rows(),
    *selected_text(),
    *narrow_rows(),
    *comparisons('members', ROW, [
        Probe('before_after', '$a[0]->left=5; $a[0]->right+=4; return 9;', '9|5:3:11:old' + ORIGINAL),
        Probe('fixed_results', '$old=$a[0]->left++; $new=++$a[0]->right; return 10*$old+$new;',
              '18|2:3:8:old' + ORIGINAL),
        Probe('dependent', '$a[0]->value+=$z; return (int)$a[0]->value++;', '5|1:6:7:old' + ORIGINAL),
        Probe('once', '$i=0; $old=$a[$i++]->right++; return 10*$i+$old;', '17|1:3:8:old' + ORIGINAL),
        Probe('conditional', '$a[0]->right=$z>1 ? 8 : 9; return 4;', '4|1:3:8:old' + ORIGINAL),
        Probe('selected', 'return (int)(($z>1 ? $a[0]->value : $a[99]->value)++);',
              '3|1:4:7:old' + ORIGINAL),
        Probe('selected_fixed', 'return ($z>1 ? $a[0]->left : $a[0]->right)+=4;',
              '5|5:3:7:old' + ORIGINAL),
        Probe('replacement', '$a[0]->text="replacement beyond inline storage"; return 8;',
              '8|1:3:7:replacement beyond inline storage' + ORIGINAL),
    ], parameters=PARAMETERS, main=MAIN),
    *comparisons('members', ROW.replace('public int $right', 'public readonly int $right'), [
        Probe('readonly', '$a[0]->right++; return 1;', '', source_error='Cannot modify readonly property'),
    ], parameters=PARAMETERS, main=MAIN),
    *comparisons('members', ROW + 'function clearRows<U>(vector<Row<U>> &$items):int {$items=[];return 0;} ', [
        Probe('invalidation', '$a[0]->right=clearRows<T>($a); return 1;', '',
              source_error='survives the right-hand side'),
    ], parameters=PARAMETERS, main=MAIN),
    *comparisons('members', ROW, [
        Probe('missing', '$h["absent"]->value=$z; return 9;', 'K'),
    ], parameters='hash<Row<T>,string> &$h,T $z',
       main='$h hash<Row<int>,string>=[]; echo "K",probe<int>($h,2);'),
)


def verify(sdk, selected, mode):
    os.environ.update(XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared')
    for case in CASES:
        if case.mode == 'explicit' or (selected and selected != case.name) or (mode and mode != case.mode):
            continue
        print(case.name, case.mode, flush=True)
        with TemporaryDirectory(prefix='shared-members-') as tmp:
            folder = Path(tmp)
            if case.name == 'missing':
                llvm(folder, sdk, case.source, (1, case.output.encode(), b'hash_missing_key\n'))
                verify_ir(folder)
                definitions(folder, case)
            else:
                check(folder, sdk, case)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=sorted({case.name for case in CASES}))
    parser.add_argument('--mode', choices=('ordinary', 'shared'))
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
