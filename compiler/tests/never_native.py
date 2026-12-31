"""Nonreturning direct calls preserve conditional exits, catches and incremental diagnostics."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

HELPERS = '''
class Problem extends Exception {public string $why; public int $offset = 9; public function __construct(set:$why) {}}
class Diagnostics {
    public static function fail(string $why):never {throw new Problem($why);}
    public function report():never {self::fail("signature");}
}
function reject():never {$d = new Diagnostics(); $d->report();}
'''
CALLER = '''
function compatible(?bool $match):bool {
    if ($match === null) {reject();}
    return $match;
}
function required():int {reject();}
function countAt(hash<int,int> $v):int {return $v[1] ?? reject();}
function more(bool $ok):float {return ($ok ? 2.5 : 0.0) ?: reject();}
function text(bool $ok):string {return $ok ? "Y" : reject();}
'''
MAIN = '''
if (!compatible(true) || compatible(false)) {return 1;}
try {compatible(null); return 2;}
catch (Problem $e) {echo $e->why, $e->offset;}
try {required(); return 3;}
catch (Problem $e) {echo $e->why, $e->offset;}
finally {echo "!";}
$v hash<int,int> = [1=>7];
echo countAt($v),more(true),text(true);
$words vector<int> = [2,3];
$label ?string = "ok";
$selected = match(count($words)) {2=>$v,default=>reject()};
$option = match(count($words)) {2=>$label,default=>reject()};
echo count(match(count($words)) {2=>$words,default=>reject()}),$selected[1],($option ?? "no");
foreach (match(count($words)) {2=>$words,default=>reject()} as $item) {echo $item;}
$empty hash<int,int> = [];
try {echo countAt($empty);} catch (Problem $e) {echo "H";}
try {echo more(false);} catch (Problem $e) {echo "F";}
try {echo text(false);} catch (Problem $e) {echo "T";}
return 8;
'''
with TemporaryDirectory() as temp:
    root = Path(temp)
    revisions(root, 'php', {'helpers': HELPERS, 'caller': CALLER, 'main': MAIN}, [
        (None, None, b'signature9signature9!72.5Y27ok23HFT'),
        ('caller', CALLER.replace('int {reject();', 'int {reject(); return 3;'), 'after unconditional control transfer'),
        ('caller', CALLER, b'signature9signature9!72.5Y27ok23HFT'),
        ('helpers', HELPERS.replace('reject():never', 'reject():void'), 'Non-void function requires a value return'),
        ('helpers', HELPERS.replace('$d->report();', 'if (false) {$d->report();}'), 'never function cannot fall through'),
        ('helpers', HELPERS.replace('$d->report();', 'return;'), 'never function cannot return'),
        ('helpers', HELPERS.replace('$d->report();', 'return 1;'), 'never function cannot return'),
        ('helpers', HELPERS.replace('$d->report();', 'try {$d->report();} catch (Problem $e) {}'), 'never function cannot fall through'),
        ('helpers', HELPERS + 'function bad(never $x):int {return 1;}', 'Unknown or unsupported parameter type'),
        ('helpers', HELPERS + 'function bad():void {$x = reject();}', 'Cannot infer a local type from never'),
        ('helpers', HELPERS + 'class never {}', 'Reserved type name'),
        ('helpers', HELPERS + 'class Bad {public virtual function f():never {reject();}}', 'direct synchronous'),
        ('helpers', HELPERS + 'async function bad():never {reject();}', 'direct synchronous'),
        ('helpers', HELPERS, b'signature9signature9!72.5Y27ok23HFT'),
    ])
    emitted = root / 'php-out'
    units = [file.read_text() for file in emitted.rglob('*.cpp')]
    assert any('[[noreturn]] void fn_reject();' in unit for unit in units)
    assert any('[[noreturn]] void fn_reject() {' in unit for unit in units)
