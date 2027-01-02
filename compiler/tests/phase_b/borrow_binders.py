"""BP01 scalar storage assumptions follow the substituted signature through forwarding."""
from pathlib import Path
import sys

from borrows import SESSION, SETUP, program
from support import reject_case, run_case


def verify(sdk):
    assignment = program('F2Assign', 'shared')
    for declared, applied in [('T,U', 'int,Session'), ('U,T', 'Session,int')]:
        source = assignment.replace('bump<T>', f'bump<{declared}>').replace('bump<int>', f'bump<{applied}>')
        ir = run_case(sdk, source, '11')
        if ir.count('define i64 @fn_g.bump(') != 1:
            raise AssertionError('Expected one shared assignment helper')
        print(declared, 'assigned 11', flush=True)
    family = """
function leaf<A,B>(B $x): B { return $x; }
function relay<T,U>(T $x): T { return leaf<U,T>($x); }
"""
    selected = '$s->rows[0]->n=relay<int,Session>(13); echo $alias->rows[0]->n;'
    run_case(sdk, SESSION + family + SETUP + selected, '13')
    print('forwarded 13', flush=True)
    unsafe = """
function leaf<A,B>(B $x): int { return 13; }
function relay<T,U>(T $x): int { return leaf<U,T>($x); }
"""
    call = '$s->rows[0]->n=relay<Session,int>($s);'
    reject_case(sdk, SESSION + unsafe + SETUP + call, 'Cannot prove the selected collection element survives the right-hand side')
    print('managed input rejected', flush=True)
    owner = SESSION.replace('class Session {', 'class Session { public static ?self $current=null;')
    clear = """
function clear_owner():void {
    $owner=Session::$current ?? new Session();
    $owner->rows=[];
}
"""
    nested = family.replace('return $x;', 'clear_owner(); return $x;')
    reject_case(sdk, owner + clear + nested + SETUP + 'Session::$current=$s;' + selected,
                'Cannot prove the selected element survives the call to relay()')
    print('transitive invalidation rejected', flush=True)


if __name__ == '__main__':
    verify(Path(sys.argv[1]).resolve())
