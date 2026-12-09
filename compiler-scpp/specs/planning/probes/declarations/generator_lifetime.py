"""Run the authored PHS cursor descriptor with two overlapping producer generations."""
from pathlib import Path
from tempfile import TemporaryDirectory

from record_handle_lifetime import member, mirror, revisions

cursor = (mirror / 'types/generator.phs').read_text()
names = (mirror / 'compiler/names.phs').read_text()
emitter = (mirror / '05_backend/cpp/emit.phs').read_text()
model = '''
class type_definition {
    public string $name;
    public function __construct(set:$name) {}
}
class ast_function_declaration {
    public string $short_name;
    public ?string $namespace;
    public ?generator_type_definition $cursor;
    public string $frame = "old";
    public function symbol_key():string {return "func:" . $this->short_name;}
    public function __construct(set:$short_name, set:$namespace) {}
}
class Source_Names {
''' + member(names, 'resolve') + '\n}\n'
model += 'class Cpp_Emitter {\n' + member(emitter, 'name_component') + '\n' + member(emitter, 'qualified_path') + '\n}\n'
model += 'class generator_type_definition extends type_definition {\n' + cursor.split('/** PROPERTIES */')[1].split('/** METHODS */')[0]
for method in ['producer', 'cpp_type', 'iteration_value_type', 'iteration_key_type']:
    model += member(cursor, method).replace('public override function', 'public function') + '\n'
model += '}'
# Supply a frame string in place of the unported PHS body planner. Use the actual layout and cache.
layout = (mirror / '05_backend/cpp/structures.phs').read_text().split('final class cpp_generator_layout', 1)[1]
model += '\nfinal class cpp_generator_layout' + layout.split('\n}', 1)[0] + '\n}\n'
generator = (mirror / '05_backend/cpp/generator.phs').read_text()
model += """
class LayoutProbe {
    private hash<cpp_generator_layout,string> $generator_layouts = [];
    private ?int $headers = null;
    private function plan_generator(generator_type_definition $type, ast_function_declaration $fn):cpp_generator_layout {
        return new cpp_generator_layout($type, $fn->frame, [], []);
    }
""" + member(generator, 'generator_plan').replace('private function', 'public function') + '\n}\n'
main = '''
function publish(ast_function_declaration $fn, type_definition $value, ?type_definition $key):generator_type_definition {
    $cursor = new generator_type_definition($fn, $value, $key);
    $fn->cursor = $cursor;
    return $cursor;
}
$registry hash<ast_function_declaration,string> = ["rows" => new ast_function_declaration("rows", "Feed")];
$value = new type_definition("value");
$key = new type_definition("key");
$old = publish($registry["rows"], $value, $key);
$plans = new LayoutProbe();
if ($plans->generator_plan($old)->text !== "old") {return 6;}
$oldFileOwner ?ast_function_declaration = $registry["rows"];
$watch = weak($oldFileOwner);
$registry["rows"] = new ast_function_declaration("rows", "Feed");
$registryOwner = $registry["rows"];
$registryOwner->frame = "new";
$current = publish($registry["rows"], new type_definition("value"), null);
if ($old->producer() !== $oldFileOwner || $current->producer() !== $registry["rows"]) {return 1;}
if ($plans->generator_plan($current)->text !== "new" || $plans->generator_plan($old)->text !== "old") {return 7;}
$oldFileOwner = null;
if (lock($watch) !== null || $old->cpp_type() !== "Feed_ns_rows_cursor" || $current->cpp_type() !== $old->cpp_type()) {return 2;}
if ($old->iteration_value_type() !== $value || $old->iteration_key_type() !== $key ||
    $current->iteration_value_type() === $value || $current->iteration_key_type() !== null) {return 3;}
try { $old->producer(); return 4; }
catch (Exception $error) {if ($error->get_message() !== "Generator producer has expired") {return 5;}}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
