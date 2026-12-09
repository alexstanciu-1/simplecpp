"""Exercise the authored PHS descriptor/cache paths across overlapping declaration lifetimes."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = repo / 'compiler-scpp'
records = (mirror / 'types/struct.phs').read_text()
syntax = (mirror / '03_parse/structures/structs.phs').read_text()
names = (mirror / 'compiler/names.phs').read_text()


def member(source, name, start=''):
    source = source[source.index(start):]
    return re.search(r'^\t(?:public|private|protected) [^\n]*function ' + name
                     + r'\(.*?^\t}', source, re.M | re.S)[0]


def methods(source, names, start=''):
    return '\n'.join(member(source, n, start) for n in names)


model = names.split('final class Source_Names', 1)[1].split('/** C++ spelling', 1)[0]
model = 'final class Source_Names' + model
model += 'final class Cpp_Identifier {\n' + re.search('private const string KEYWORDS = .*?;', names)[0] + '\n'
model += methods(names, ['portable','source','record_namespace','application_namespace','application_component','name_component','qualified_path']) + '\n}\n'
model += re.search('enum record_kind:.*?^}', syntax, re.S | re.M)[0]
model += '''
abstract class type_definition {
    public private(set) string $name;
    protected function __construct(set:$name) {}
}
class ast_instance_field {}
final class ast_record_declaration {
    public private(set) record_type_definition $definition;
    public private(set) hash<ast_instance_field,string> $fields;
    public function __construct(string $name,?string $namespace,record_kind $kind,set:$fields) {
'''
line = next(line for line in syntax.splitlines() if '$this->definition = new record_type_definition(' in line)
model += line + '\n}\n}\n'
model += 'class record_type_definition extends type_definition {\n'
model += records[records.index('private weak<ast_record_declaration>'):records.index('private weak<record_result')]
model += 'private ?record_type_definition $base_type = null;\n'
model += methods(records, ['__construct','defining_declaration','shared_type','weak_type','unique','field','default_type','cpp_type','cpp_namespace','handle_name'], 'final class record_type_definition')
model += 'public function base():?record_type_definition {return $this->base_type;}\n}\n'
model += 'abstract class record_handle_definition extends type_definition {public private(set) record_type_definition $payload;\n'
model += member(records, '__construct','abstract class record_handle_definition') + '\n}\n'
for prefix in ['shared','weak','unique']:
    cls = prefix + '_record_type_definition'
    model += 'final class ' + cls + ' extends record_handle_definition {\n'
    if prefix == 'shared':
        model += 'public private(set) bool $required;\n' + member(records, 'shared_name','final class ' + cls)
    model += methods(records, ['__construct','cpp_type'], 'final class ' + cls) + '\n}\n'
model = model.replace('public override function', 'public function')
main = r'''
function exercise(record_kind $kind):int {
    $oldField = new ast_instance_field();
    $old ?ast_record_declaration = new ast_record_declaration("Point", "Shapes", $kind, ["old_member" => $oldField]);
    $handle = record_type_definition::shared_type($old->definition);
    $required = record_type_definition::shared_type($old->definition, true);
    $weakType = record_type_definition::weak_type($old->definition);
    $unique = $old->definition->unique();
    if ($unique->payload !== $old->definition || $unique !== $old->definition->unique()) {return 11;}
    $default = $old->definition->default_type();
    if ($kind === record_kind::structure && $default !== $old->definition) {return 14;}
    if ($kind !== record_kind::structure && $default !== $required) {return 15;}
    if (($handle === $required) !== ($kind === record_kind::structure)) {return 1;}
    if ($weakType !== record_type_definition::weak_type($old->definition) || $required !== record_type_definition::shared_type($old->definition,true)) {return 2;}
    $new = new ast_record_declaration("Point","Shapes",$kind,["replacement" => new ast_instance_field()]);
    if ($handle->payload === $new->definition || $handle->payload->field("old_member") !== $oldField || $handle->payload->field("replacement") !== null) {return 3;}
    if ($new->definition->field("replacement") === null || $new->definition->field("old_member") !== null) {return 4;}
    $old = null;
    if ($handle->cpp_type() !== "Shapes::owner_Point" || $required->cpp_type() !== $handle->cpp_type() || $weakType->cpp_type() !== "Shapes::weak_Point") {return 5;}
    if ($weakType->payload !== $handle->payload || $handle->payload->cpp_type() !== "Shapes::Point") {return 6;}
    try { $handle->payload->field("replacement"); return 7; }
    catch (Exception $error) {if ($error->get_message() !== "Record declaration has expired") {return 9;}}
    return 0;
}
function retired_payload():weak<record_type_definition> {
    $decl = new ast_record_declaration("Local", null, record_kind::structure, []);
    $handle = record_type_definition::shared_type($decl->definition);
    $weakType = record_type_definition::weak_type($decl->definition);
    if ($handle->cpp_type() !== "owner_Local" || $decl->definition->cpp_type() !== "scpp_records::Local") {throw new Exception("global spelling");}
    return weak($handle->payload);
}
$released = retired_payload();
if (lock($released) !== null) {return 16;}
if (exercise(record_kind::structure) !== 0 || exercise(record_kind::class_type) !== 0 || exercise(record_kind::interface_type) !== 0) {return 11;}
$d = new ast_record_declaration("owner_Z", "Outer\\std",record_kind::structure,[]);
$tmp ?weak_record_type_definition = record_type_definition::weak_type($d->definition);
$watch = weak($tmp);
$tmp = null;
if (lock($watch) !== null) {return 12;}
$fresh = record_type_definition::weak_type($d->definition);
if ($fresh->cpp_type() !== "Outer::scpp_escape_app_737464::weak_owner_Z5a" || $d->definition->cpp_type() !== "Outer::scpp_escape_app_737464::scpp_records::owner_Z") {return 13;}
return 8;
'''
if __name__ == '__main__':
    with TemporaryDirectory() as work:
        revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
                  support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
