"""Compile the authored child attachment paths, including inherited factories and later body completion."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0,str(repo/'compiler/tests'))
from collection_goal_native import revisions

structures = repo/'compiler-scpp/03_parse/structures'
def part(source,start,end):
    return source[source.index(start):source.index(end,source.index(start))]
abstract=(structures/'abstract.phs').read_text()
types=(structures/'types.phs').read_text()
expr=(structures/'expressions.phs').read_text()
func=(structures/'functions.phs').read_text()
model=part(abstract,'enum ast_attachment_state:', '/** Source queries walk ownership;') + '}\nclass ast_expression extends ast_node {}\n'
model+='enum binary_operator:int {case plus=0;}\n'
model+='class ast_binary_expression extends ast_expression { public ast_expression $left; public ast_expression $right; public private(set) binary_operator $operator; public virtual function tag():int {return 1;}\n'
model+=part(expr,'protected function __construct(ast_expression $left','/** METHODS */')+'}\nclass ast_continued_comparison extends ast_binary_expression {} class ast_key_comparison extends ast_binary_expression {}\n'
model+=part(types,'class ast_type_reference extends','/** The closing angle')
model+='final class ast_joined_type_reference extends ast_type_reference {private uint32 $closing_end;\n'+part(types,'private function __construct(int $start','public override function byte_end')+'}\n'
model+=part(types,'final class ast_variadic_type_reference','/** A reference component')+'enum passing_mode:int {case reference=0;}\n'
model+=part(types,'final class ast_callable_reference_component','/** Written integer argument')
model+='class ast_compound_type_reference extends ast_type_reference {}\n'
model+='''
class ast_parameter_declaration extends ast_node {}
class ast_function_body extends ast_node {}
class ast_function_declaration extends ast_node {
    public bool $is_abstract=false; public ?ast_function_body $body;
    public bool $is_static; public bool $is_private; public bool $is_protected;
    public bool $is_implicit_entry; public bool $returns_reference;
    public string $short_name; public ?string $namespace;
    public uint32 $header_end; public ?ast_type_reference $return_type_reference;
    public vector<ast_parameter_declaration> $parameters;
''' + part(func,'protected function __construct(string $name, ?ast_type_reference $return_type_reference','/** METHODS */')
model+=part(func,'public static function complete_body(', '/** Null means no executable body')+'}\n'
model+='class source_file {public ?string $logical_path; public string $path; public function __construct(set:$path) {}}\n'
model+=part(func,'final class ast_file_body extends', 'public override function symbol_key')+'}\n'
main='''
$a = new ast_expression(0,1); $b = new ast_expression(1,2); $c = new ast_expression(2,3);
$first = ast_binary_expression::create($a,binary_operator::plus,$b);
$next = ast_continued_comparison::create($b,binary_operator::plus,$c);
if ($a->parent_node() !== $first || $b->parent_node() !== $first || $c->parent_node() !== $next || !($next instanceof ast_continued_comparison)) {return 1;}
$d = new ast_expression(3,4);
try {ast_key_comparison::create($d,binary_operator::plus,$b); return 2;}
catch(Exception $e) {if ($d->parent_node() !== null || $b->parent_node() !== $first) {return 3;}}
$key = ast_key_comparison::create($d,binary_operator::plus,new ast_expression(4,5));
if (!($key instanceof ast_key_comparison) || $d->parent_node() !== $key) {return 4;}
$last = ast_type_reference::create(0,1,"last");
$ret = ast_variadic_type_reference::create_variadic($last,2);
$mid = ast_type_reference::create(0,1,"mid",null,$last);
try {ast_compound_type_reference::create(0,2,"bad",$mid);return 5;}
catch(Exception $e) {if ($mid->parent_node() !== null || $last->parent_node() !== $ret) {return 6;}}
$sibling = ast_type_reference::create(0,1,"sibling");
$head = ast_type_reference::create(0,1,"head",null,$sibling);
$joined = ast_joined_type_reference::create_joined(0,2,"joined",$head,null,7);
if ($head->parent_node() !== $joined || $sibling->parent_node() !== $joined) {return 7;}
$component = ast_callable_reference_component::create_component(0,2,"arg",$joined,null,passing_mode::reference);
$shape = ast_compound_type_reference::create(0,2,"shape",$component);
if (!($shape instanceof ast_compound_type_reference) || $component->parent_node() !== $shape || $joined->parent_node() !== $component) {return 9;}
$p = new ast_parameter_declaration(0,1);
try { ast_function_declaration::create("bad",$shape,0,2,parameters:[$p,$p]); return 10; }
catch(Exception $e) {if ($p->parent_node() !== null || $shape->parent_node() !== null) {return 11;}}
$f = ast_file_body::create_file(new source_file("file.php"),$shape,0,2,null,[$p]);
$body = new ast_function_body(2,4);
ast_function_declaration::complete_body($f,$body);
if ($p->parent_node() !== $f || $shape->parent_node() !== $f || $body->parent_node() !== $f || (int)$f->end !== 4) {return 12;}
$abstract = ast_function_declaration::create("g",null,0,2);
$abstract->is_abstract = true; $abstract->complete_abstract(3);
if ((int)$abstract->end !== 3 || $abstract->body !== null) {return 13;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}'})
