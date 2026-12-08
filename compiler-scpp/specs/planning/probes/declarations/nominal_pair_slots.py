"""Compile the mirror's two cache slot layouts with distinct live generations of the same name."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

ROOT = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(ROOT / 'compiler/tests'))
from collection_goal_native import revisions

mirror = (ROOT / 'compiler-scpp/types/struct.phs').read_text()
model = 'class record_type_definition {}\n'
for kind in ('intersection', 'class_union'):
    model += f'class {kind}_type_definition {{}}\n'
    model += re.search(rf'^struct {kind}_cache_slot\b.*?^}}', mirror, re.M | re.S)[0] + '\n'
fields = re.findall(r'private (hash<vector<(?:intersection|class_union)_cache_slot>,string> \$\w+ = \[\];)', mirror)
assert len(fields) == 2
model += 'class Cache {\n' + '\n'.join('public ' + field for field in fields) + '\n}'

main = '''
function add(Cache $cache, record_type_definition $key, class_union_type_definition $result):void {
    $slot class_union_cache_slot;
    $slot->component = weak($key);
    $slot->result = weak($result);
    $cache->class_unions["Same"][] = $slot;
}
function find_pair(Cache $cache, record_type_definition $key):?class_union_type_definition {
    foreach ($cache->class_unions["Same"] as $slot) {
        if (lock($slot->component) === $key) { return lock($slot->result); }
    }
    return null;
}
$cache = new Cache();
$old ?record_type_definition = new record_type_definition();
$new = new record_type_definition();
$a ?class_union_type_definition = new class_union_type_definition();
$b = new class_union_type_definition();
$empty vector<class_union_cache_slot> = [];
$cache->class_unions["Same"] = $empty;
add($cache, $old, $a);
add($cache, $new, $b);
if (find_pair($cache,$old) !== $a || find_pair($cache,$new) !== $b) { return 90; }
$a = null;
if (find_pair($cache,$old) !== null) { return 91; }
$old = null;
$bucket = $cache->class_unions["Same"];
if (lock($bucket[0]->component) !== null || find_pair($cache,$new) !== $b) { return 92; }
$part ?intersection_type_definition = new intersection_type_definition();
$i intersection_cache_slot;
$i->component = weak($new);
$i->result = weak($part);
$cache->intersections["Same"] = [$i];
$part = null;
$list = $cache->intersections["Same"];
if (lock($list[0]->result) !== null || lock($list[0]->component) !== $new) { return 93; }
$short ?record_type_definition = new record_type_definition();
add($cache, $short, $b);
$short = null;
$bucket = $cache->class_unions["Same"];
if (lock($bucket[2]->component) !== null || lock($bucket[2]->result) !== $b) { return 94; }
return 8;'''

with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': main}, [
        (None, None, b''),
        ('model', model.replace('class_union_type_definition> $result', 'intersection_type_definition> $result'), None),
        ('model', model, b''),
    ])
