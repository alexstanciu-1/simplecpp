"""Protect a live field element through nested loop clauses, transfers and finalizers."""
import argparse
import os
from pathlib import Path

from storage_effect_baseline import check


MODEL = """
struct Slot {public int $n=1;}
class Session {public static ?self $current=null; public vector<Slot> $rows;}
function limit():int {return 4;}
function invalidate():int {
    $alias=Session::$current ?? new Session();
    $alias->rows=[];
    return 0;
}
$s=new Session();
Session::$current=$s;
$x Slot;
$s->rows[]=$x;
$a vector<Slot>=[$x];
$steps vector<int>=[1,2,3];
"""
FIELD_ERROR = 'Cannot prove collection field stability during writable foreach'
CALL_ERROR = 'Cannot prove the selected element survives the call to invalidate()'


def program(body, target='$s->rows'):
    return MODEL + f'foreach ({target} as &$item) {{{body}}} echo {target}[0]->n;'


def cases():
    for name, body, output in [
        ('while', '''
            while ($item->n<limit()) {
                $item->n++;
                if ($item->n<3) continue;
                break;
            }
        ''', b'3'),
        ('post_test', 'do {$item->n++;} while ($item->n<1);', b'2'),
        ('for', '''
            for ($i=0;$i<limit();$i++) {
                if ($i==1) continue;
                if ($i==3) break;
                $item->n+=$i;
            }
        ''', b'3'),
        ('nested', '''
            foreach ($steps as $step) {
                if ($step==2) continue;
                $item->n+=$step;
            }
        ''', b'5'),
        ('finally_break', 'try {$item->n++; break;} finally {$item->n+=2;}', b'4'),
        ('finally_continue', 'try {$item->n++; continue;} finally {$item->n+=3;}', b'5'),
        ('catch', '''
            try {throw new Exception("stop");}
            catch (Exception $e) {$item->n+=2;}
            finally {$item->n++;}
        ''', b'4'),
    ]:
        for root, target in [('local', '$a'), ('field', '$s->rows')]:
            yield name + '_' + root, program(body, target), output, None

    # Preserve the returned scalar before finally updates the still-live item.
    for root, parameter, target in [('local', 'vector<Slot> &$a', '$a'), ('field', 'Session $s', '$s->rows')]:
        source = MODEL + f"""
            function early({parameter}):int {{
                foreach ({target} as &$item) {{
                    try {{return $item->n;}} finally {{$item->n+=2;}}
                }}
                return 0;
            }}
            echo early({'$a' if root == 'local' else '$s'}),"|",{target}[0]->n;
        """
        yield 'return_' + root, source, b'1|3', None

    # Each call reaches the same collection through a different owner handle.
    for name, body in [
        ('while_test', 'while (invalidate()) {$item->n++;}'),
        ('post_condition', 'do {$item->n++;} while (invalidate());'),
        ('initializer', 'for ($i=invalidate();$i<1;$i++) {$item->n++;}'),
        ('discarded_test', 'for ($i=0;invalidate(),$i<1;$i++) {$item->n++;}'),
        ('update', 'for ($i=0;$i<1;$i=invalidate()+1) {continue;}'),
        ('nested_call', 'foreach ($steps as $step) {$item->n+=invalidate();}'),
        ('handler', 'try {throw new Exception("stop");} catch(Exception $e) {$item->n+=invalidate();}'),
        ('finalizer', 'try {continue;} finally {$item->n+=invalidate();}'),
    ]:
        yield name, program(body), b'', CALL_ERROR

    for name, body in [
        ('replace', 'while ($item->n<2) {$s->rows=[]; break;}'),
        ('nested_write', 'foreach ($steps as &$step) {$step++;}'),
        ('indirect', 'try {$item->n++;} finally {$f function<int()>=limit(...); $item->n+=$f();}'),
    ]:
        yield name, program(body), b'', FIELD_ERROR


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    parser.add_argument('--case', choices=[name for name, *_ in cases()])
    args = parser.parse_args()
    os.environ['XDEBUG_MODE'] = 'off'
    for name, source, output, error in cases():
        if not args.case or args.case == name:
            print(name, flush=True)
            check(args.sdk.resolve(), source, output, error)
