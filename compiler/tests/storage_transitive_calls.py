"""Check which ordinary call chains preserve a selected collection element (NG01)."""
import argparse
import os
import subprocess
from tempfile import TemporaryDirectory
from pathlib import Path

from storage_effect_baseline import check


MODEL = """
struct Slot {public int $n=1;}
class Session {public static ?self $current=null; public vector<Slot> $rows;}
$s=new Session();
Session::$current=$s;
$x Slot;
$s->rows[]=$x;
$a vector<Slot>=[$x];
"""
CHAIN = """
function leaf():int {return 2;}
function middle():int {return leaf();}
function outer():int {return middle();}
"""
DIAMOND = """
function base():int {return 2;}
function left():int {return base()+1;}
function right():int {return base()+2;}
function joinBoth():int {return left()+right();}
"""
CYCLE = """
function first(int $n):int {if ($n==0) return 2; return second($n-1);}
function second(int $n):int {if ($n==0) return 3; return first($n-1);}
"""
INDIRECT = """
function leaf():int {return 2;}
function middle():int {$call function<int()>=leaf(...); return $call();}
function outer():int {return middle();}
"""
RESET = '$alias=Session::$current ?? new Session(); $alias->rows=[];'
INVALIDATING = CHAIN.replace('return 2;', RESET + ' return 2;')
UNSAFE_BRANCH = DIAMOND.replace('return base()+2;', RESET + ' return base()+2;')
ORDER = """
function selectIndex():int {echo 1; return 0;}
function value():int {echo 2; return 5;}
function wrapper():int {return value();}
"""


def store(helpers, call, *, local=False, saved=False):
    target = '$a' if local else '$s->rows'
    setup = f'$saved={call};' if saved else ''
    rhs = '$saved' if saved else call
    return helpers + MODEL + setup + f'{target}[0]->n={rhs}; echo {target}[0]->n;'


def rejection(name):
    return f'Cannot prove the selected element survives the call to {name}()'


def cases():
    yield 'direct', store(CHAIN, 'leaf()'), b'2', None
    yield 'wrapper', store(CHAIN, 'middle()'), b'2', None
    yield 'two_wrappers', store(CHAIN, 'outer()'), b'2', None
    yield 'local', store(CHAIN, 'outer()', local=True), b'2', None
    yield 'saved', store(CHAIN, 'outer()', saved=True), b'2', None
    yield 'diamond', store(DIAMOND, 'joinBoth()'), b'7', None
    yield 'cycle', store(CYCLE, 'first(2)'), b'', rejection('first')
    yield 'cycle_saved', store(CYCLE, 'first(2)', saved=True), b'2', None
    yield 'unknown', store(INDIRECT, 'outer()'), b'', rejection('outer')
    yield 'unknown_saved', store(INDIRECT, 'outer()', saved=True), b'2', None
    yield 'invalidating', store(INVALIDATING, 'outer()'), b'', rejection('outer')
    yield 'unsafe_branch', store(UNSAFE_BRANCH, 'joinBoth()'), b'', rejection('joinBoth')
    yield 'invalidating_saved_local', store(INVALIDATING, 'outer()', local=True, saved=True), b'2', None
    # Inlining a safe wrapper must preserve selection before the right-hand side.
    for name, call in [('order_direct', 'value()'), ('order_nested', 'wrapper()')]:
        source = ORDER + MODEL + f'$s->rows[selectIndex()]->n={call}; echo $s->rows[0]->n;'
        yield name, source, b'125', None


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--sdk', required=True, type=Path)
    edits = parser.add_mutually_exclusive_group()
    edits.add_argument('--edits', action='store_true')
    edits.add_argument('--reference-edits', action='store_true')
    parser.add_argument('--case', choices=[name for name, *_ in cases()])
    args = parser.parse_args()
    os.environ['XDEBUG_MODE'] = 'off'
    if args.edits or args.reference_edits:
        fixture = 'destination_call_edits.php' if args.reference_edits else 'storage_transitive_edits.php'
        with TemporaryDirectory(prefix='storage-edits-') as tmp:
            subprocess.run(['php', Path(__file__).with_name(fixture), tmp,
                            args.sdk.resolve()], check=True)
        raise SystemExit
    for name, source, output, error in cases():
        if not args.case or args.case == name:
            print(name, flush=True)
            check(args.sdk.resolve(), source, output, error)
