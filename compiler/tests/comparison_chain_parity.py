"""Python comparisons snapshot interior values and skip unreached calls."""
from pathlib import Path
import sys
import tempfile

llvm = '--llvm' in sys.argv
if llvm:
    from llvm_writable_revisions import memcheck_prefix, revisions
else:
    from collection_goal_native import guard, revisions

provider = """
class Item {public int $n; public mixed $boxed; public function __destruct() {echo "D",$this->n;}}
function item(int $n):Item {$v=new Item();$v->n=$n;$v->boxed=$n;return $v;}
function replace(int &$n):int {$n=99;echo "R";return 4;}
function text(string $s):string {echo "T";return $s;}
function fail_text():string {echo "F";throw Exception::make("stop");}
"""
checks = """
def run() -> int:
    n: int = 2
    if not 1 < n < replace(n) or n != 99:
        return 1
    if item(2).n < item(1).n < item(3).n:
        return 2
    if not item(1).n < item(2).n < item(3).n:
        return 3
    if not 1.0 < 2 < 3 or not 1 < 2 < 3.0:
        return 4
    if text("zzzzzzzzzzzzzzzzzzzzzzzzzz") < text("a") < fail_text():
        return 5
    if item(4).boxed != item(5).boxed:
        return 8
    return 6
def failing() -> bool:
    return text("a") < text("zzzzzzzzzzzzzzzzzzzzzzzzzz") < fail_text()
"""
for family in ('mixed', 'dynamic'):
    provider += """
function marked_TYPE(int $v):TYPE {echo "K";return $v;}
function nested_TYPE(int $v):TYPE {$row TYPE=["value"=>$v];return [$row];}
function fail_TYPE():TYPE {echo "E";throw Exception::make("boxed");}
""".replace('TYPE', family)
    checks += """
def boxes_TYPE() -> int:
    a: TYPE = (marked_TYPE(2), (marked_TYPE(3),))
    b: TYPE = (2, (3,))
    seq: TYPE = [2, (3,)]
    empty: TYPE = ()
    if a != b or a == seq or empty == a:
        return 6
    if nested_TYPE(4) != nested_TYPE(4) or nested_TYPE(3) == nested_TYPE(4):
        return 1
    if not True == marked_TYPE(1) != 2 or not marked_TYPE(0) == False:
        return 2
    if not 1 == marked_TYPE(1) == 1.0 or 0 == marked_TYPE(1) == fail_TYPE():
        return 3
    return 8
def throws_TYPE() -> bool:
    values: TYPE = (text("heap backed first tuple element"), fail_TYPE())
    return values == nested_TYPE(1)
""".replace('TYPE', family)
entry = 'echo run();try {failing();} catch(Exception $e) {echo $e->get_message();} '
for family in ('mixed', 'dynamic'):
    entry += f'echo boxes_{family}();try {{throws_{family}();}} catch(Exception $e) {{echo $e->get_message();}}'
entry += 'return 8;'
with tempfile.TemporaryDirectory() as work:
    initial = b'RD2D1D1D2D3TTD4D58TTFstop' + b'KKKKKK8TEboxed' * 2
    edits = [(None, None, initial), ('ops', provider.replace('echo "R"', 'echo "X"'), initial.replace(b'R', b'X')),
             ('ops', provider, initial), (None, None, initial)]
    revisions(Path(work), 'php', dict(ops=provider, main=entry), edits, support_sources={'checks.py': checks},
              **(dict(rebuilt={1: ['ops'], 2: ['ops'], 3: []}, restart_before=(2,),
                      executable_prefix=memcheck_prefix(work)) if llvm else {}))

    # Separate container identities force recursive equality to reach the runtime depth check.
    deep = """
function deep():mixed {
    $v mixed=0; $i int=0;
    while ($i<260) {$v=[$v];$i++;}
    return $v;
}
"""
    support = {'deep.phs': deep, 'equal.py': 'def equal_deep(a: mixed, b: mixed) -> bool:\n    return a == b'}
    failing = 'echo "P"; $same=equal_deep(deep(),deep()); return 8;'
    if llvm:
        directory = Path(work) / 'depth'
        directory.mkdir()
        revisions(directory, 'php', {'main': failing}, [(None, None, (1, b'P', b'Python recursive container comparison\n'))],
                  support_sources=support)
    else:
        guard(Path(work), 'php', 'depth', failing, 'Python recursive container comparison', expected_stdout=b'P', support_sources=support)
