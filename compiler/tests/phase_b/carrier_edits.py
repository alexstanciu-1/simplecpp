"""BP02.4 keep the relay and callers unchanged while a carrier leaf changes and recovers."""
import json
import os
from pathlib import Path
import subprocess
import sys
from tempfile import TemporaryDirectory

from support import verified_units


CHECK = """
$changes = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$runtime_modules = ['numeric'];
$unchanged_through = array_key_last($changes);
require 'collection_edit_check.php';
"""


def history(checked):
    wrapper = 'result<T>' if checked else '?T'
    missing = 'new Exception("bad")' if checked else 'null'
    observe = 'is_success' if checked else 'isset'
    caller = f"""
function relay<U>(bool $ok):{wrapper.replace('T', 'U')} where U:Integer {{return leaf<U>($ok);}}
$n int8=relay<int8>(true);
$absent=relay<int8>(false);
if ({observe}($absent)) return 1;
echo $n;
"""
    for literal in (7, 8, 200, 7):
        model = f'function leaf<T>(bool $ok):{wrapper} where T:Integer {{return $ok?{literal}:{missing};}}'
        reason = 'Conversion is outside int8 range (constant 200 for T)' if literal == 200 else None
        yield model, caller, reason


def verify(sdk, checked):
    with TemporaryDirectory(prefix='carrier-edits-') as tmp:
        subprocess.run(['php', '-r', CHECK, tmp, sdk], cwd=Path(__file__).resolve().parents[1],
                       input=json.dumps(list(history(checked))), text=True, check=True, timeout=60,
                       env=dict(os.environ, XDEBUG_MODE='off', SCPP_GENERIC_VISIBILITY='shared'))
        first = verified_units(Path(tmp) / 'fresh-0')
        second = verified_units(Path(tmp) / 'fresh-1')
        last = verified_units(Path(tmp) / 'resident')
        if first['app/types.phs'] == second['app/types.phs'] or first != last:
            raise AssertionError('Expected a changed leaf and exact recovery of the original units')
        print('checked' if checked else 'nullable', 'carrier edits matched fresh compilation')


if __name__ == '__main__':
    for checked in (False, True):
        verify(Path(sys.argv[1]).resolve(), checked)
