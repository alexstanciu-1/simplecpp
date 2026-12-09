"""Probe constructor-time child attachment on the mirror's AST, including a later derived throw."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'
abstract = (structures / 'abstract.phs').read_text()
node = abstract[abstract.index('enum ast_attachment_state:'):abstract.index('/** Source queries walk ownership;')]
collections = (structures / 'collections.phs').read_text()
collection = collections[collections.index('class ast_collection_expression extends'):collections.index('protected static function attach_collection_expression')]
collection = collection.replace('protected function __construct', 'public function __construct')
# Use the existing prefix rollback verbatim. Only the per-child install differs:
# a newly constructed parent has no ancestors and cannot yet be locked.
attach = node[node.index('protected static function attach_expression_children'):node.index('/** Exactly one source')]
attach = attach.replace('attach_expression_children(ast_node $parent', 'attach_unpublished_children(weak<ast_node> $parent')
attach = attach.replace('$child->attach($parent);', '''
                if ($child->attachment !== ast_attachment_state::available) {throw new Exception("AST parent is already settled");}
                $child->parent = $parent;
                $child->attachment = ast_attachment_state::settled;''')
node += attach + '}\n'
support = 'abstract class ast_expression extends ast_node {} abstract class ast_collection_literal extends ast_expression {} class Leaf extends ast_expression {} '
support += 'final class ast_tuple_expression extends ast_collection_expression {} '
derived = '''
final class Throwing extends ast_collection_expression {
    public function __construct(ast_expression $child) {
        parent::__construct(0, 1, [$child]);
        if ($child->parent_node() !== null) {throw new Exception("Premature publication");}
        throw new Exception("Derived failed");
    }
}
'''
direct = collection.replace('$this->elements = $elements;', '$this->elements = $elements; ast_node::attach_unpublished_children(weak($this), $this->elements);') + '}'
# Control using only existing PHS types. Take the observer in the ast_node
# constructor, where weak($this) already has exactly the backlink's type.
base = node.replace('bool $file_root = false)', 'bool $file_root = false, vector<ast_expression> $initial_children = [])')
base = base.replace('if ($file_root)', 'if (!empty($initial_children)) { ast_node::attach_unpublished_children(weak($this), $initial_children); }\n\t\tif ($file_root)')
via_base = collection.replace('parent::__construct($start, $end);', 'parent::__construct($start, $end, initial_children: $elements);') + '}'

main = '''
$first = new Leaf(0, 1);
$second = new Leaf(1, 2);
$original = new ast_collection_expression(1, 2, [$second]);
try { $failed = new ast_collection_expression(0, 2, [$first, $second]); return 1; }
catch (Exception $e) {if ($e->get_message() !== "AST parent is already settled") {throw $e;}}
if ($first->parent_node() !== null || $second->parent_node() !== $original) {return 2;}
try { $duplicate = new ast_collection_expression(0, 2, [$first, $first]); return 3; }
catch (Exception $e) {if ($e->get_message() !== "AST parent is already settled") {throw $e;}}
$retry = new ast_tuple_expression(0, 2, [$first]);
if ($first->parent_node() !== $retry || $retry->elements[0] !== $first) {return 4;}
$third = new Leaf(0, 1);
try { $failedDerived = new Throwing($third); return 5; }
catch (Exception $e) {if ($e->get_message() !== "Derived failed") {throw $e;}}
if ($third->parent_node() !== null) {return 6;}
// Counterexample: after a later derived throw, the base attachment is still settled.
try { $again = new ast_collection_expression(0, 1, [$third]); return 7; }
catch (Exception $e) {if ($e->get_message() !== "AST parent is already settled") {throw $e;}}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':node + support + direct + derived, 'main':main}, [
        (None, None, 'Unsupported explicit conversion from weak<ast_collection_expression> to weak<ast_node>'),
        ('model', base + support + via_base + derived, b''),
    ], support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
