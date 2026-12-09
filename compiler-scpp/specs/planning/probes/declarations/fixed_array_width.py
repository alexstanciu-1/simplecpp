"""Execute the mirror's width calculation, independently of the unported registry and diagnostic."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo / 'compiler-scpp/types/fixed_array.phs').read_text()
constructor = source[source.index('private function __construct'):source.index('/** DESTRUCTOR */')]
model = '''
class type_definition { public string $name; public virtual function width_marker():void {} public function __construct(set:$name) {} }
class ast_extent_reference {
    public function source():string { return "fixture"; }
    public function byte_start():uint32 { return 12; }
}
class diagnostic extends Exception {
    public string $detail; public function __construct(string $source, uint32 $offset, string $message) {
        $this->detail = $source . ":" . (string)$offset . ":" . $message;
    }
}
final class fixed_array_type extends type_definition {
    public const uint32 PAYLOAD_LIMIT = 4294967295;
    public type_definition $element; public int $extent; public uint32 $bytes;
    public static function make(type_definition $element, ast_extent_reference $bound, int $extent):fixed_array_type {
        return new fixed_array_type($element,$bound,$extent);
    }
''' + constructor + '}'
main = '''
$leaf = new type_definition("byte");
$bound = new ast_extent_reference();
$empty = fixed_array_type::make($leaf, $bound, 0);
$row = fixed_array_type::make($empty, $bound, 3);
$limit = fixed_array_type::make($row, $bound, 1431655765);
if ((int)$empty->bytes !== 1 || (int)$row->bytes !== 3 || (int)$limit->bytes !== 4294967295) { return 1; }
try { fixed_array_type::make($row, $bound, 1431655766); return 2; }
catch (diagnostic $e) { if ($e->detail !== "fixture:12:Fixed array exceeds uint32 inline payload capacity") { return 3; } }
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'')],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
