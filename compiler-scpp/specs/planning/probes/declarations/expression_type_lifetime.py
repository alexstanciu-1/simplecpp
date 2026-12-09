"""Compile the authored E1 storage and settlement methods with small descriptor collaborators."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'


def members(file, owner, fields, methods):
    source = (structures / (file + '.phs')).read_text().split('class ' + owner + ' ', 1)[1].split('\n}', 1)[0]
    declarations = [re.search(r'^\t(?:private|protected|public) [^\n]*? \$' + field + r'\b[^\n]*;', source, re.M)[0]
                    for field in fields.split()]
    bodies = [re.search(r'^\t(?:protected|public) [^\n]*?function ' + name + r'\(.*?^\t}', source, re.M | re.S)[0]
              for name in methods.split()]
    return '\n'.join(declarations + bodies)


conversion = (repo / 'compiler-scpp/types/conversion.phs').read_text()
model = conversion[conversion.index('enum constant_fact_kind'):conversion.index('/** Source boundary')]
operator = (structures / 'expressions.phs').read_text()
model += operator[operator.index('enum binary_operator'):operator.index('\n}', operator.index('enum binary_operator'))+2]
model += '''
enum token_kind:uint8 {case dummy=1;}
class type_definition {public virtual function cpp_type():string {return "";}}
class shared_record_type_definition extends type_definition {}
class carrier_type_definition extends type_definition {public type_definition $payload_type; public function __construct(set:$payload_type) {}}
class prepared_peer_equality {}
class value_conversion {public const uint16 identity=1; public const uint16 EXTRACT=256;}
class ast_expression {
''' + members('abstract','ast_expression','member_borrow retain_member_borrow type_def constant',
              'type_def value_type constant constant_known settle_value reset_preparation') + '''
    public function seed(type_definition $type):void {$unknown constant_fact; $this->settle_value($type,$unknown);}
}
class ast_throw_expression extends ast_expression {}
class ast_binary_expression extends ast_expression {
    public function __construct(set:$left,set:$operator,set:$right) {}
''' + members('expressions','ast_binary_expression','left right operator execution_type peer_equality left_conversion right_conversion',
              'settle_binary execution_type reset_preparation') + '''
}
class ast_key_comparison extends ast_binary_expression {
''' + members('expressions','ast_key_comparison','','settle_key_test tests_key') + '''
}
class ast_object_access_expression extends ast_expression {
    public function __construct(set:$test) {}
''' + members('object_access','ast_object_access_expression','test target_type dynamic_check used_as_guard',
              'settle_access target_type dynamic_check reset_preparation').replace('override function target_type','function target_type') + '''
}
class ast_local_binding {}
class ast_storage_write {
''' + members('abstract','ast_storage_write','binding','reset_preparation') + '''
}
class ast_assignment_statement extends ast_storage_write {
    public function __construct(set:$operator) {}
''' + members('common','ast_assignment_statement','operator conversion execution_type left_conversion write_back',
              'settle_compound execution_type left_conversion conversion write_back reset_preparation') + '\n}'
main = '''
$old=new shared_record_type_definition();
$new=new shared_record_type_definition();
$result=new type_definition();
$write=new ast_assignment_statement(binary_operator::add);
$write->settle_compound($old,2,3,4);
if ($write->execution_type() !== $old || (int)$write->conversion() !== 3 || (int)$write->left_conversion() !== 2 || (int)$write->write_back() !== 4) {return 1;}
$write->reset_preparation();
try {$write->execution_type();return 2;} catch (Exception $e) {if ($e->get_message() !== "Compound execution type is not settled") {return 3;}}
$write->settle_compound($new,5,6,7);
if ($write->execution_type() !== $new || $write->execution_type() === $old) {return 4;}
$left=new ast_expression();
$left->seed(new carrier_type_definition($old));
$key=new ast_key_comparison($left,binary_operator::identical,$left);
$key->settle_binary($result,folded:0);
if ($key->execution_type() !== $old || !$key->constant_known() || $key->tests_key() || (int)$key->left_conversion !== 257 || (int)$key->right_conversion !== 257) {return 5;}
$key->reset_preparation();
if ($key->tests_key()) {return 6;}
$key->settle_key_test($result);
if (!$key->tests_key() || $key->type_def() !== $result || $key->constant_known()) {return 7;}
try {$key->execution_type();return 9;} catch (Exception $e) {if ($e->get_message() !== "Binary operation is not prepared") {return 10;}}
$key->reset_preparation();
$key->settle_binary($result,$new);
if ($key->tests_key() || $key->execution_type() !== $new) {return 11;}
$access=new ast_object_access_expression(true);
$access->settle_access($old,true,$result);
if ($access->target_type() !== $old || $access->type_def() !== $result || !$access->dynamic_check()) {return 12;}
$access->used_as_guard=true;
$access->reset_preparation();
if ($access->used_as_guard) {return 13;}
try {$access->target_type();return 14;} catch (Exception $e) {if ($e->get_message() !== "Object access target is not settled") {return 15;}}
$access->settle_access($new,false,$result);
if ($access->target_type() !== $new || $access->dynamic_check()) {return 16;}
$held ?shared_record_type_definition=new shared_record_type_definition();
$observer=weak($held);
$write->settle_compound($held,1,1,1);
$held=null;
if (lock($observer) !== $write->execution_type()) {return 17;}
$write->reset_preparation();
if (lock($observer) !== null) {return 18;}
$held=new shared_record_type_definition();
$observer=weak($held);
$key->reset_preparation();
$key->settle_binary($result,$held);
$held=null;
if (lock($observer) !== $key->execution_type()) {return 19;}
$key->reset_preparation();
if (lock($observer) !== null) {return 20;}
$held=new shared_record_type_definition();
$observer=weak($held);
$access->reset_preparation();
$access->settle_access($held,false,$result);
$held=null;
if (lock($observer) !== $access->target_type()) {return 21;}
$access->reset_preparation();
if (lock($observer) !== null) {return 22;}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
