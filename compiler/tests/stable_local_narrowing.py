"""Checked owner projections keep identity and stop at slot replacement."""
import subprocess
from pathlib import Path
from tempfile import TemporaryDirectory

from app_namespace_native import artifacts, invoke, service
from extends_native import source_edit
from structs_native import build

MODEL = '''
interface Named { public function code():int; }
class Base { public virtual function number():int { return 3; } }
class Leaf extends Base implements Named {
    public int $mark = 9;
    public override function code():int { return 7; }
}
class Tracked extends Leaf { public function __destruct() { echo "D"; } }
function replace(?Base &$slot):void { $slot = new Base(); }
'''
READERS = '''
function leaf(?Base $slot):?Leaf {
    if ($slot instanceof Leaf) {
        $other ?Base = $slot;
        replace($other);
        return $slot;
    }
    return null;
}
function named(?Base $slot):?Named {
    if ($slot instanceof Named) { return $slot; }
    return null;
}
function members(?Base $slot):int {
    if ($slot instanceof Leaf) { return $slot->mark + $slot->code(); }
    return 0;
}
function interfaceMethod(?Base $slot):int {
    if ($slot instanceof Named) { return $slot->code(); }
    return 0;
}
function consume(Leaf $typed, ?Base &$replaceable):int {
    replace($replaceable);
    return $typed->code();
}
function arguments(?Base $slot):int {
    if ($slot instanceof Leaf) { return consume($slot, $slot); }
    return 0;
}
function expires():void {
    $slot ?Base = new Tracked();
    if ($slot instanceof Leaf) {
        $copy ?Leaf = $slot;
        unset($copy);
        echo "A";
        replace($slot);
        echo "B";
    }
}
'''
MAIN = '''
$item = new Leaf();
$actual = leaf($item);
$view = named($item);
if ($actual !== $item || $view !== $item || $view->code() !== 7) { return 1; }
if (leaf(null) !== null || named(new Base()) !== null) { return 2; }
if (members($item) !== 16 || interfaceMethod($item) !== 7) { return 3; }
if (arguments($item) !== 7) { return 4; }
expires();
return 8;
'''
with TemporaryDirectory() as temp:
    root = Path(temp)
    app = root / 'app'
    app.mkdir()
    out = root / 'out'
    source_edit(app / 'module.json', '{"entry":"main.phs"}')
    source_edit(app / 'model.phs', MODEL)
    source_edit(app / 'main.phs', MAIN)
    readers = app / 'readers.phs'
    source_edit(readers, READERS)
    proc = service(app, out)
    try:
        def success():
            reply = invoke(proc)
            assert 'error' not in reply, reply

        success()
        expected = artifacts(out)
        try:
            build(out, root / 'native', b'ADB')
        except subprocess.CalledProcessError as e:
            raise RuntimeError(e.stdout.decode() + e.stderr.decode()) from e
        stale = 'Unsupported explicit conversion from ?Base to ?Leaf'
        for changes in ('$slot = new Base();', 'replace($slot);', 'unset($slot);',
                        'if (true) { replace($slot); }'):
            source_edit(readers, READERS.replace('replace($other);', changes))
            reply = invoke(proc)
            assert stale in reply.get('error', ''), (changes, reply)
        for before, after in (('$alias =& $local;', '$alias = new Base();'),
                              ('', '$alias =& $local; replace($alias);')):
            source_edit(readers, READERS + '''
function aliasTest(?Base $input):?Leaf {
    $local ?Base = $input;
    BEFORE
    if ($local instanceof Leaf) { AFTER return $local; }
    return null;
}
'''.replace('BEFORE', before).replace('AFTER', after))
            reply = invoke(proc)
            assert stale in reply.get('error', ''), reply
        source_edit(readers, READERS)
        source_edit(app / 'model.phs', MODEL.replace('public int $mark = 9;', 'public int $renamed = 9;'))
        reply = invoke(proc)
        assert 'Unknown field' in reply.get('error', ''), reply
        source_edit(app / 'model.phs', MODEL)
        success()
        fresh = root / 'fresh'
        clean = service(app, fresh)
        try:
            reply = invoke(clean)
            assert 'error' not in reply, reply
        finally:
            clean.stdin.close()
            clean.wait()
        assert artifacts(out) == expected == artifacts(fresh)
    finally:
        proc.stdin.close()
        proc.wait()
