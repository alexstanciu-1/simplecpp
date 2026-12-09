"""Run the actual regex constructor, signature trie and specialization cache after constructor temporaries die."""
from pathlib import Path
from tempfile import TemporaryDirectory
from callable_descriptor_names import model as callback_model, mirror
from collection_goal_native import revisions

def generated(name):
    return (mirror / f'generated/types/{name}.phs').read_text().split('namespace scpp\\compiler {')[1].rsplit('}', 1)[0]

model = callback_model.split('class type_string extends')[0]
model = model.replace('public virtual function tag()', 'public virtual function cpp_type():string {return "";} public virtual function cpp_headers():vector<string>{return [];} public virtual function tag()')
for name in ['string', 'bool', 'int64', 'result_or_false_string', 'vector_string']:
    descriptor = generated(name)
    if name == 'int64':
        descriptor = descriptor.split('/** Tokenization')[0] + '}'
    if name == 'vector_string':
        descriptor = descriptor.split('use collection_keyed_store')[0] + '}'
    if name == 'result_or_false_string':
        descriptor = descriptor.split('public override function accepts_empty')[0] + '}'
    model += descriptor
model += '''
class carrier_type_definition extends type_definition {
    public type_definition $payload_type;
    public function __construct(string $family,set:$payload_type) {parent::__construct($family);}
}
class vector_type_definition extends type_definition {
    public type_definition $element_type;
    public function __construct(string $name,set:$element_type) {parent::__construct($name);}
}
class hash_type_definition extends type_definition {
    public type_definition $value_type; public type_definition $key_type;
    public function __construct(string $name,set:$value_type,set:$key_type) {parent::__construct($name);}
}
'''
table = generated('application_hash').replace(' implements application_collection_type','')
model += table.split('public static function concrete_recipe')[0] + '}'
model += generated('descriptor_registry')
runtime = (mirror / 'types/runtime.phs').read_text()
model += 'class runtime_function {\n' + runtime.split('/** PROPERTIES */',1)[1].split('protected static function signature_const_reference_mask',1)[0] + '}'
model += 'final class regex_callback_function' + runtime.split('final class regex_callback_function',1)[1].split('/** Borrow a callable',1)[0] + '}'
model += 'class subject_context { public static function subject_list_context' + runtime.split('private static function subject_list_context',1)[1].split('/** Resolve',1)[0] + '}'
main = r'''
function released():weak<type_definition> {
    $one=new regex_callback_function("replace",type_bool::instance(),true,"header",true,0);
    $two=new regex_callback_function("replace",type_bool::instance(),true,"header");
    $table=lock($one->parameters[0]);
    if ($table === null || $table !== lock($two->parameters[0])) {throw new Exception("table identity");}
    if (!($table instanceof application_hash_type)) {throw new Exception("table type");}
    $h=object_cast($table,application_hash_type::class);
    if ($h->value_type !== $one->callback || $h->key_type !== type_string::instance()) {throw new Exception("table components");}
    if (count($one->parameters)!==5 || lock($one->parameters[1])!==type_string::instance()
        || lock($one->parameters[4])!==type_int64::instance()) {throw new Exception("table order");}
    return $one->parameters[0];
}
$weak = released();
if (lock($weak) !== null) {return 1;}
$subject=type_vector_string::instance();
$fn=new regex_callback_function("replace",type_bool::instance(),false,"header",false,null,0,$subject,null,type_int64::instance());
if (count($fn->parameters)!==4 || lock($fn->parameters[0])!==type_int64::instance() || lock($fn->parameters[1])!==$fn->callback
    || lock($fn->parameters[2])!==$subject || lock($fn->parameters[3])!==type_int64::instance()) {return 2;}
$subjects hash<type_definition,string> = [];
if (subject_context::subject_list_context($subjects)!==null) {return 3;}
$subjects["scpp\\compiler\\type_vector_string"]=type_result_or_false_string::instance();
if (subject_context::subject_list_context($subjects)!==$subject) {return 4;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
