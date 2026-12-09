"""Execute the authored collector paths with minimal scope and syntax fixtures."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo/'compiler-scpp/03_parse/collect/collect.phs').read_text()
collector = source[source.index('final class Body_Collection'):source.index('/** Record one completed')]
collector += source[source.index('/** Collect a produced'):source.index('/** Publish a header')] + '}'
def method(file, owner, name):
    text = (repo/f'compiler-scpp/03_parse/structures/{file}.phs').read_text()
    declaration = text.split('class ' + owner + ' extends ', 1)[1]
    return re.search(r'^\tpublic (?:override )?function ' + name + r'\(.*?^\t}', declaration,
                     re.M | re.S)[0].replace('public override function', 'public function')


model = '''
interface ast_local_binding {}
class scope {public function __construct(?scope $parent = null) {}}
class ast_name_expression {}
class Scope_Collection {
    private vector<ast_local_binding> $pending = [];
    public function __construct(scope $scope) {}
    public function declare(ast_local_binding $binding):void {$this->pending[] = $binding;}
}
class ast_parameter_declaration implements ast_local_binding {
    public string $short_name;
    public function __construct(set:$short_name) {}
''' + method('parameters', 'ast_parameter_declaration', 'declaration_key') + '''
}
class ast_local_declaration implements ast_local_binding {
    public string $short_name;
    public uint32 $id;
    public function __construct(set:$short_name) {}
''' + '\n'.join(method('common', 'ast_local_declaration', name)
               for name in ('declaration_key', 'identify', 'storage_id')) + '''
}
class ast_produced_binding implements ast_local_binding {
    public uint32 $id;
    public function __construct(string $name, uint32 $start, set:$id) {}
''' + method('blocks', 'ast_produced_binding', 'storage_id') + '''
}
class ast_writable_element extends ast_produced_binding {}
''' + collector
main = '''
$space = new scope();
$params vector<ast_parameter_declaration> = [new ast_parameter_declaration("a"), new ast_parameter_declaration("b")];
$root ?Body_Collection = new Body_Collection($space, $params);
$observer = weak($root);
$first = new ast_local_declaration("first");
$root->declare_local($first);
$outer ?Body_Collection = Body_Collection::child($root);
$inner ?Body_Collection = Body_Collection::child($outer);
$binding = $inner->produced_binding("nested", 0, true, true);
$sibling ?Body_Collection = Body_Collection::child($root);
$third = new ast_local_declaration("third");
$sibling->declare_local($third);
$last = $root->produced_binding("last", 0, false);
if ($first->storage_id() !== (uint32)2 || $binding->storage_id() !== (uint32)3 || $third->storage_id() !== (uint32)4 || $last->storage_id() !== (uint32)5) {return 1;}
if (!($binding instanceof ast_writable_element)) {return 6;}
if (!$inner->has_local("a") || !$inner->has_local("first") || !$inner->has_local("nested") || $sibling->has_local("nested") || $root->has_local("last")) {return 2;}
$outer->produced_binding("outer", 0, true);
$other = new Body_Collection($space);
if ($other->produced_binding("fresh", 0, true)->storage_id() !== (uint32)0) {return 3;}
$root = null;
$sibling = null;
$outer = null;
if (lock($observer) === null || !$inner->has_local("outer") || $inner->produced_binding("more", 0, true)->storage_id() !== (uint32)7) {return 4;}
$inner = null;
if (lock($observer) !== null) {return 5;}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
