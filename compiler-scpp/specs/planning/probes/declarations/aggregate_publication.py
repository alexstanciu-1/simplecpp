"""Run the three authored aggregate factories with lightweight declarations for unrelated types."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo/'compiler-scpp/03_parse/structures'
abstract = (structures/'abstract.phs').read_text()
records = (structures/'structs.phs').read_text()
enums = (structures/'enums.phs').read_text()
traits = (structures/'traits.phs').read_text()

def section(source, start, end):
    return source[source.index(start):source.index(end, source.index(start))]

model = section(abstract, 'enum ast_attachment_state:', '/** Source queries walk ownership;') + '}\n'
model += section(abstract, 'abstract class ast_field_owner', '/** Value expressions') + section(abstract, 'trait ast_methods', '\n}') + '\n}\n'
model += '''
class ast_expression extends ast_node {}
class ast_type_reference extends ast_node {}
interface ast_record_member {}
class member_node extends ast_node implements ast_record_member {
    public string $short_name;
    public function __construct(set:$short_name) {parent::__construct(0, 1);}
}
class ast_global_declaration extends member_node {}
class ast_function_declaration extends member_node {}
class ast_constant_declaration extends member_node {}
class data_constructor_signature { public function __construct(string $name) {} }
enum record_kind:int { case structure=0; }
class enum_type_definition {
    public function __construct(string $name,?string $ns) {}
    public static function bind_declaration(ast_enum_declaration $d):void {}
}
class record_type_definition {
    public string $name;
    public function __construct(weak<ast_record_declaration> $d,set:$name,?string $ns,record_kind $kind) {}
}
'''
model += 'class ast_instance_field extends member_node {\n' + section(records, '/** Lexically owned successor', '/** PROPERTIES */')
model += section(records, 'public static function collect_children', '\n}') + '\n}\n'
model += 'class ast_enum_case extends member_node {\n' + section(enums, '/** Lexically owned successor', 'private function __construct') + '}\n'
model += 'class ast_record_declaration extends ast_field_owner { use ast_methods; public string $short_name; public ?string $namespace;\n'
model += section(records,'/** @var array<string,list<ast_function_declaration>> Bodyless','/** METHODS */') + '}\n'
model += 'class ast_trait_declaration extends ast_field_owner {public string $short_name; public ?string $namespace;\n'
model += section(traits, '/** @var ast_type_reference[] Direct uses', '/** Sparse source-owned inventory.')
model += 'interface enum_marker {} class ast_enum_declaration extends ast_node implements enum_marker { use ast_methods; public string $short_name; public ?string $namespace;\n'
model += section(enums, 'public private(set) ?ast_type_reference $backing', '/** METHODS */') + '} class ast_dependent_enum extends ast_enum_declaration {}'
main = '''
$method = new ast_function_declaration("f");
$other = new ast_function_declaration("f");
$field = new ast_instance_field("x");
$extra = new ast_instance_field("x");
ast_instance_field::link_duplicate($field,$extra);
$base = new ast_type_reference(0,1);
$occupied = new ast_type_reference(0,1);
$owner = new ast_type_reference(0,1);
$occupied->attach($owner);
try { ast_record_declaration::create("R",null,["x"=>$field],0,1,[$method],$base,interface_references:[$occupied]); return 1; }
catch(Exception $e) { if ($base->parent_node() !== null || $extra->parent_node() !== null || $field->parent_node() !== null || $method->parent_node() !== null || $occupied->parent_node() !== $owner) {return 2;} }
$c = new ast_constant_declaration("f");
$p = new ast_global_declaration("f");
$r = ast_record_declaration::create("R",null,["x"=>$field],0,1,[$method,$other,$c,$p],$base,data:true);
if ($r->method("f") !== $method || $r->constants["f"] !== $c || $r->static_properties["f"] !== $p || $r->data_constructor === null) {return 3;}
if ($extra->parent_node() !== $r || $other->parent_node() !== $r) {return 4;}
$ctor = new ast_function_declaration("__construct");
$authored = ast_record_declaration::create("S",null,[],0,1,[$ctor],data:true);
if ($authored->data_constructor !== null || $authored->method("__construct") !== $ctor) {return 5;}
$u = new ast_type_reference(0,1);
$t = new ast_instance_field("t");
try { ast_trait_declaration::create("T",null,0,1,0,["t"=>$t],[$method],["U"=>$u]); return 6; }
catch(Exception $e) { if ($u->parent_node() !== null || $t->parent_node() !== null || $method->parent_node() !== $r) {return 7;} }
$traitNode = ast_trait_declaration::create("T",null,0,1,0,["t"=>$t],[],["U"=>$u]);
if ($u->parent_node() !== $traitNode || $t->parent_node() !== $traitNode) {return 9;}
$a = new ast_enum_case("A"); $b = new ast_enum_case("A"); ast_enum_case::link_duplicate($a,$b);
$first = new ast_function_declaration("f"); $second = new ast_function_declaration("f");
$b->attach($owner);
try {ast_enum_declaration::create(true,"E",null,null,["A"=>$a],0,1,[$first,$second]);return 10;}
catch(Exception $e) { if ($first->parent_node() !== null || $a->parent_node() !== null || $b->parent_node() !== $owner) {return 11;} }
$x = new ast_enum_case("X"); $y = new ast_enum_case("X"); ast_enum_case::link_duplicate($x,$y);
$e = ast_enum_declaration::create(true,"E",null,null,["X"=>$x],0,1,[$first,$second]);
if (!($e instanceof ast_dependent_enum) || $e->method("f") !== $first || $y->parent_node() !== $e) {return 12;}
$plain = ast_enum_declaration::create(false,"E",null,null,[],0,1);
if ($plain instanceof ast_dependent_enum || $plain->method("absent") !== null) {return 13;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
