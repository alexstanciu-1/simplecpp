"""Verify the native registry view preserves operation tags and stateful factory identity."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = (repo / 'compiler-scpp/types/runtime.phs').read_text()
parts = []
for name in ['interface runtime_export', 'interface inferred_runtime_factory',
             'enum runtime_factory', 'final readonly class runtime_operation_factory',
             'final readonly class collection_fill_factory']:
    parts.append(re.search(r'^' + name + r'\b.*?^}', mirror, re.M | re.S)[0])
source = '\n'.join(parts) + """
class type_definition {}
class runtime_function {}
function same_operation(runtime_export $entry, runtime_factory $expected): bool {
    if ($entry instanceof runtime_operation_factory) {
        return object_cast($entry, runtime_operation_factory::class)->operation === $expected;
    }
    return false;
}
$map = new runtime_operation_factory(runtime_factory::array_map);
$fill = new collection_fill_factory("vector_filled", "vector");
if (!same_operation($map, runtime_factory::array_map) || same_operation($map, runtime_factory::array_filter)
    || same_operation($fill, runtime_factory::array_map) || $fill->name !== "vector_filled") {return 1;}
return 8;
"""
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', dict(main=source), [(None, None, b'')])
