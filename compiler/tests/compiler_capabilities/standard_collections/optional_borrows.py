"""Whole nullable collection references. Run optional_borrows.py WORK [--sanitize] as for fields.py."""
from pathlib import Path
import sys
import tempfile

from census import census
from fields import clients
from modules import generated
from run import execute, TARGETS

SOURCE = r'''
function clear_map(?hash<int,string> &$slot):void { $slot = null; }
function restore(?hash<int,string> &$slot):void { $slot = ["key"=>37]; }
function relay(?hash<int,string> &$other):void { restore($other); }
function key(?hash<string,string> &$slot, int &$calls):string {
    ++$calls;
    $slot = null;
    return "key";
}
function change(const ?vector<string> &$view, ?vector<string> &$slot, ?vector<string> $snapshot):int {
    if (count($view)!==1) return 1;
    $slot = null;
    if (isset($view)) return 2;
    $slot = ["after"];
    if ($view[0] !== "after" || $snapshot[0] !== "before with enough bytes to require storage") return 3;
    return 0;
}
function replace_then_throw(?vector<string> &$slot):void {
    $slot = ["replacement before exception"];
    throw new Exception("changed");
}
class Store { public ?hash<int,string> $items = null; }
$owner = new Store();
relay($owner->items);
if ($owner->items["key"] !== 37) return 1;
clear_map($owner->items);
if (isset($owner->items)) return 2;
$map ?hash<string,string> = ["key"=>"enough data for a separately owned allocation"];
$calls int = 0;
if (isset($map[key($map,$calls)]) || $calls!==1 || isset($map)) return 3;
$items ?vector<string> = ["before with enough bytes to require storage"];
if (change($items,$items,$items) !== 0 || $items[0] !== "after") return 4;
try { replace_then_throw($items); return 5; }
catch(Exception $e) { if ($e->get_message()!=="changed") return 6; }
if ($items[0]!=="replacement before exception") return 7;
echo "ok";
'''
DENIED = [
    ('struct R {public int $x;} function clear(?R &$v):void {$v=null;}', 'Nullable records require a synchronous by-value parameter'),
    ('function clear(const ?vector<int> &$v):void {$v=null;}', 'Cannot write through read-only'),
    ('function clear(?vector<int> &$v):void {$v=null;} $v vector<int>=[1];clear($v);', 'exact storage type nullable<vector<.+>>, received vector<'),
    ('function clear(?vector<int> &$v):void {$v=null;} clear(null);', 'requires stable'),
    ('async function clear(?vector<int> &$v):void {$v=null;}', 'Nullable records require a by-value parameter'),
    ('function &f(?vector<int> &$v):?vector<int> {return $v;}', 'Nullable records require a by-value return'),
]

if __name__ == '__main__':
    root = Path(sys.argv[1]).resolve()
    work = Path(tempfile.mkdtemp(prefix='optional-borrows-', dir=root))
    print(work, flush=True)
    for target in TARGETS:
        _, rows = census(work, {'slot': SOURCE}, 'production', target, None)
        assert rows['slot'] == ['run', 0, '6f6b', ''], rows
    for client, sanitized in clients(root, work):
        out, _, paths = client.check('slot', SOURCE, 'ok')
        if sanitized:
            client.sanitize(out, paths, sanitized, 'ok')
        original = generated(out)
        client.check('slot', SOURCE.replace('37', '41'), 'ok')
        for denied, message in DENIED:
            client.build('slot', denied, error=message)
        recovered, _, _ = client.check('slot', SOURCE, 'ok')
        fresh, _, _ = client.check('clean', SOURCE, 'ok')
        assert original and generated(recovered) == original == generated(fresh)
        print(client.name, 'whole nullable slot, aliasing and recovery passed', flush=True)
