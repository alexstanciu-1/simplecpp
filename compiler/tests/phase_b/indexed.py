"""BP01 direct vector borrows select once and preserve mutations on unwind."""
from pathlib import Path
import sys

from borrows import MODES, PROJECTED, STABLE
from support import reject_case, run_case


def indexed(mode):
    generic = mode != 'ordinary'
    marker = '#[Specialize]' if mode == 'explicit' else ''
    binder = '<T>' if generic else ''
    word = 'T' if generic else 'int'
    constraint = ' where T: Integer' if generic else ''
    binding = '<int>' if generic else ''
    return f"""
function key(): int {{ echo "K"; return 0; }}
{marker}
function bump{binder}({word} &$x, bool $fail): void{constraint} {{
    ++$x;
    if ($fail) throw new Exception("stop");
}}
$v vector<int> = [10, 20];
$alias = &$v;
bump{binding}($v[key()], false);
echo $alias[0], "|";
try {{ bump{binding}($v[key()], true); }}
catch (Exception $e) {{ echo $e->get_message(), $alias[0], "|", $v[1]; }}
"""


def main(sdk):
    run_case(sdk, """
function key(): int { echo "K"; return 0; }
function increment(int &$n): void { ++$n; }
$v vector<int> = [2];
$x = 1;
increment(false ? $x : $v[key()]);
increment(true ? $x : $v[key()]);
echo $x, $v[0];
""", 'K23')
    for mode in MODES:
        run_case(sdk, indexed(mode), 'K11|Kstop12|20')
    reject_case(sdk, """
function clear_items(vector<int> &$items): int { $items = []; return 0; }
function update(int &$x, int $unused): void { ++$x; }
$v vector<int> = [10];
$alias = &$v;
update($v[0], clear_items($alias));
""", PROJECTED)
    reject_case(sdk, """
function update(int &$x, vector<int> &$items): void { $items = []; ++$x; }
$v vector<int> = [10];
update($v[0], $v);
""", PROJECTED)
    reject_case(sdk, """
function update(int &$x): void { ++$x; }
$v vector<uint8> = [10];
update($v[0]);
""", STABLE)


if __name__ == '__main__':
    main(Path(sys.argv[1]).resolve())
