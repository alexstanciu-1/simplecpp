"""Compile the authored application-carrier constructors and reverse caches, and observe destruction."""
from pathlib import Path
from tempfile import TemporaryDirectory

from record_handle_lifetime import member, mirror, model, records, revisions


def field(source, declaration):
    return next(line for line in source.splitlines() if declaration in line)


def constructor(name, parent):
    return ('class ' + name + ' extends ' + parent + ' {\n'
            + member(carriers, '__construct', 'class ' + name + ' ') + '\n}\n')


carriers = (mirror / 'types/carrier.phs').read_text()
specializations = (mirror / 'types/definition.phs').read_text()
enums = (mirror / 'types/enum.phs').read_text()
model = model.replace('abstract class type_definition {',
                      'abstract class type_definition { public virtual function cpp_type():string {return $this->name;}')
model = model.replace('public function cpp_type()', 'public override function cpp_type()')
model = model.replace('private ?record_type_definition $base_type',
                      field(records, 'weak<record_result_type_definition> $result') + '\n'
                      + member(records, 'record_result') + '\nprivate ?record_type_definition $base_type')
model += ('class carrier_type_definition extends type_definition {\n'
          + field(carriers, 'type_definition $payload_type;') + '\n' + field(carriers, 'string $family;') + '\n'
          + member(carriers, '__construct') + '\n}\n')
model += constructor('application_optional_type', 'carrier_type_definition')
model += constructor('nullable_enum_type_definition', 'application_optional_type')
model += constructor('nullable_owner_collection_type', 'application_optional_type')
model += constructor('record_result_type_definition', 'carrier_type_definition')
model += ('class enum_type_definition extends type_definition {\n'
          + field(enums, 'string $cpp_scope;') + '\n' + field(enums, 'string $cpp_name;') + '\n'
          + field(enums, 'weak<nullable_enum_type_definition> $nullable;') + '\n'
          + member(enums, '__construct') + '\n' + member(enums, 'nullable_type') + '\n}\n')
model += ('trait collection_specializations {\n' + field(specializations, ' $collections = [];') + '\n'
          + member(specializations, 'cached_optional_collection') + '\n}\n')
for kind, fields in [('vector', ['element_type']), ('hash', ['key_type', 'value_type'])]:
    source = (mirror / ('types/' + kind + '.phs')).read_text()
    model += 'class ' + kind + '_type_definition extends type_definition { use collection_specializations;\n'
    model += '\n'.join(field(source, 'type_definition $' + f + ';') for f in fields) + '\n'
    model += member(source, '__construct').replace('protected function', 'public function') + '\n'
    model += member(source, 'optional_owner_collection') + '\n}\n'

main = '''
class text_type extends type_definition { public function __construct() {parent::__construct("string");} }
class fixture {
    public hash<type_definition,string> $payloads;
    public ast_record_declaration $point;
    public ast_record_declaration $item;
    public function __construct() {
        $this->point = new ast_record_declaration("Point", null, record_kind::structure, []);
        $this->item = new ast_record_declaration("Item", null, record_kind::class_type, []);
        $item = $this->item->definition->default_type();
        $this->payloads = ["enum" => new enum_type_definition("Color", null),
            "vector" => new vector_type_definition("vec", $item),
            "hash" => new hash_type_definition("map", $item, new text_type()),
            "struct" => $this->point->definition, "class" => $item];
    }
    public function resolve(string $key):type_definition {
        $p = $this->payloads[$key];
        if ($p instanceof enum_type_definition) {return enum_type_definition::nullable_type($p);}
        if ($p instanceof vector_type_definition) {
            $r = vector_type_definition::optional_owner_collection($p);
            if ($r !== null) {return $r;}
        }
        if ($p instanceof hash_type_definition) {
            $r = hash_type_definition::optional_owner_collection($p);
            if ($r !== null) {return $r;}
        }
        if ($key === "struct") {return $this->point->definition->record_result();}
        if ($key === "class") {return $this->item->definition->record_result();}
        throw new Exception("Unavailable carrier");
    }
}
function payloads_match(type_definition $old, type_definition $current, weak<type_definition> $watch, type_definition $expected):bool {
    $oldCarrier = object_cast($old, carrier_type_definition::class);
    $newCarrier = object_cast($current, carrier_type_definition::class);
    return $old !== $current && $old->name === $current->name && $oldCarrier->payload_type === lock($watch)
        && $oldCarrier->payload_type !== $newCarrier->payload_type && $newCarrier->payload_type === $expected;
}
function exercise(string $key):bool {
    $registry hash<fixture,string> = ["published" => new fixture()];
    $old ?type_definition = $registry["published"]->resolve($key);
    $unused = weak($old);
    $old = null;
    if (lock($unused) !== null) {return false;}
    $old = $registry["published"]->resolve($key);
    $oldWatch = weak($old);
    $payloadWatch = weak($registry["published"]->payloads[$key]);
    if ($old !== $registry["published"]->resolve($key)) {return false;}
    $registry["published"] = new fixture();
    $current = $registry["published"]->resolve($key);
    if ($old === null || !payloads_match($old, $current, $payloadWatch, $registry["published"]->payloads[$key])) {return false;}
    $old = null;
    return lock($oldWatch) === null && lock($payloadWatch) === null;
}
$keys vector<string> = ["enum","vector","hash","struct","class"];
foreach ($keys as $key) {
    if (!exercise($key)) {throw new Exception($key);}
}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
