"""BP01 retained helper edits with a fixed caller, including loss and recovery of the borrow proof."""
import argparse
import json
import os
from pathlib import Path
import subprocess
from tempfile import TemporaryDirectory

from borrows import ACTIONS, MODES, PROJECTED, SESSION, SETUP
from support import verified_units


CHECK = """
$changes = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$unchanged_through = array_key_last($changes);
require 'collection_edit_check.php';
"""
INVALIDATE = """
function invalidate():void {
    $owner=Session::$current ?? new Session();
    $owner->rows=[];
}
"""


def history(case, mode):
    owner = case == 'F4'
    marker = '#[Specialize]\n' if mode == 'explicit' else ''
    name = 'bump(int &$x' if mode == 'ordinary' else 'bump<T>(T &$x'
    call = 'bump' if mode == 'ordinary' else 'bump<int>'
    constraint = '' if mode == 'ordinary' else ' where T:Integer'
    formal, actual = (', Session $s', ', $s') if owner else ('', '')
    session = SESSION if owner else SESSION.replace('class Session {', 'class Session { public static ?self $current=null;')
    setup = SETUP if owner else SETUP + 'Session::$current=$s;'
    caller = session + setup + f'{call}($s->rows[0]->n{actual}); echo $alias->rows[0]->n;'
    prelude = '' if owner else INVALIDATE
    header = prelude + marker + f'function {name}{formal}):void{constraint} '
    safe = header + '{++$x;}'
    unsafe = header + '{' + (ACTIONS['F4D'] if owner else 'invalidate(); ++$x;') + '}'
    conflict = PROJECTED if owner else 'Cannot prove the selected element survives the call to bump()'
    changes = [(safe, caller, None), (unsafe, caller, conflict), (safe, caller, None)]
    if not owner:
        deleted = ('Unknown function: bump' if mode == 'ordinary'
                   else 'Type arguments require an authored generic function: bump')
        changes.extend([(prelude, caller, deleted), (safe, caller, None)])
    return changes


def verify(sdk, case, mode):
    changes = history(case, mode)
    with TemporaryDirectory(prefix='borrow-edits-') as tmp:
        subprocess.run(['php', '-r', CHECK, tmp, sdk], cwd=Path(__file__).resolve().parents[1],
                       input=json.dumps(changes), text=True, check=True, timeout=60,
                       env=dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared'))
        first = verified_units(Path(tmp) / 'fresh-0')
        helper, = (ir for name, ir in first.items() if Path(name).name == 'types.phs')
        if mode == 'shared' and helper.count('define i64 @fn_g.bump(') != 1:
            raise AssertionError('Expected one shared bump definition in the helper unit')
        if verified_units(Path(tmp) / 'resident') != first:
            raise AssertionError('Restoring the original helper changed the published LLVM')
        print(case, mode, len(changes), 'edits matched fresh compilation')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('sdk', type=Path)
    parser.add_argument('--case', choices=('F2', 'F4'), default='F2')
    parser.add_argument('--mode', choices=MODES, default='shared')
    args = parser.parse_args()
    verify(args.sdk.resolve(), args.case, args.mode)
