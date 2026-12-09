"""Public reads and owner-only writes, including incremental access changes."""
from pathlib import Path
from tempfile import TemporaryDirectory

from collection_goal_native import revisions

MODEL = """final class Leaf { public int $n; }
enum Phase {case Ready=7; case Done=9;}
class Model {
    protected private(set) Phase $phase;
    public function __construct() {$this->phase = Phase::Ready;}
    public private(set) ?Leaf $leaf;
    public private(set) int $value = 1;
    public private(set) vector<int> $items = [2];
    public function refresh():void {
        $this->phase = Phase::Done;
        $this->leaf = new Leaf();
        $this->value = 3;
        bump($this->value);
        $this->items[0] = $this->value;
        $this->items[] = 5;
    }
}"""
CHILD = """final class Child extends Model {
    public function inspect():int { return $this->items[0] + enum_value($this->phase) - 9; }
}"""
MAIN = """$m = new Child(); $m->refresh(); $m->leaf->n = 8; echo $m->value,$m->inspect(),$m->items[1],$m->leaf->n; return 8;"""
ERROR = 'Cannot modify private(set) property '
edits = [(None, None, b'4458')]
edits.extend([('model', MODEL.replace('$this->phase = Phase::Ready;', ''), 'Required property is not initialized: phase'),
              ('model', MODEL, b'4458')])
for statement, field in [
    ('RECEIVER->phase = Phase::Ready;', 'phase'),
    ('RECEIVER->value = 7;', 'value'),
    ('RECEIVER->items[0] = 7;', 'items'),
    ('RECEIVER->items[] = 7;', 'items'),
    ('bump(RECEIVER->value);', 'value'),
]:
    bad = statement.replace('RECEIVER', '$this')
    edits.append(('child', CHILD.replace('return $this', bad + ' return $this'), ERROR + field))

edits.append(('child', CHILD, b'4458'))
edits.append(('main', MAIN.replace('echo ', 'echo enum_value($m->phase); echo '), 'Cannot access protected field phase'))
for statement, field in [
    ('$m->value = 7;', 'value'),
    ('$m->items[] = 7;', 'items'),
    ('$m->leaf = new Leaf();', 'leaf'),
    ('bump($m->value);', 'value'),
    ('$m->items[0] = 7;', 'items'),
]:
    edits.append(('main', MAIN.replace('echo ', statement + ' echo '), ERROR + field))

public = MODEL.replace('public private(set) vector', 'public vector')
edits.extend([('model', public, b'4758'), ('model', MODEL, ERROR + 'items'), ('model', public, b'4758')])
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': MODEL, 'child': CHILD, 'main': MAIN,
                                  'helper': 'function bump(int &$x):void { $x += 1; }'}, edits)
