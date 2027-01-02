"""BP01 owner lifetime, alias and indirect invalidation controls."""
from pathlib import Path
import sys

from borrows import ACTIONS, MODES, PROJECTED, program
from support import reject_case, run_case


CLEAR = """
function erase(Session $s): int {
    $s->rows=[];
    return 1;
}
"""
CALLEE = 'Cannot prove the selected element survives the call to bump()'


def verify(sdk, mode):
    source = program('F4A', mode)
    # The caller still owns the session when the parameter copy is released.
    observed = source.replace('class Session {', 'class Session { public function __destruct() {echo "D";}')
    run_case(sdk, observed, '11D')
    unsafe = program('F4D', mode)
    reject_case(sdk, unsafe.replace('->n, $s);', '->n, $alias);'), PROJECTED)
    reject_case(sdk, CLEAR + unsafe.replace(ACTIONS['F4D'], 'erase($s); ++$x;'), CALLEE)
    later = program('F4F', mode)
    for argument in ('$s', '$alias'):
        reject_case(sdk, CLEAR + later.replace('->n, $s->count);', f'->n, erase({argument}));'), PROJECTED)
    print(mode, 'owner lifetime and invalidation checks passed', flush=True)


if __name__ == '__main__':
    for mode in MODES:
        verify(Path(sys.argv[1]).resolve(), mode)
