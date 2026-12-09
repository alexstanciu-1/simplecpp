"""Exercise the mirror's instance publication, bridge reset and iterator invalidation with held old methods."""
from pathlib import Path
import re
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo/'compiler/tests'))
from collection_goal_native import revisions

mirror = repo/'compiler-scpp'


def members(path, name, fields, methods):
    code = (mirror/path).read_text().split('class ' + name + ' ', 1)[1]
    fields = [re.search(r'^\t(?:public|private)[^\n]* \$' + field + r'\s*(?:= null)?;', code, re.M)[0]
              for field in fields]
    methods = [re.search(r'^\tpublic [^\n]*function ' + method + r'\(.*?^\t}', code, re.M | re.S)[0]
               for method in methods]
    return '\n'.join(fields + methods).replace('public override function', 'public function')


model = 'class called_method_instance {\n' + members('04_analyze/prepare/called_methods.phs',
    'called_method_instance', ['implementation'], ['replace_implementation','callable_implementation']) + '\n}\n'
model += 'class ast_function_declaration {\n' + members('03_parse/structures/functions.phs',
    'ast_function_declaration', ['instance','adapted_base'], ['bind_instance','set_adapted_base','reset_preparation','invalidate_dependencies']) + '\n}\n'
model += 'class record_type_definition {\n' + members('types/struct.phs','record_type_definition',
    ['iterator'], ['select_iterator','iteration_method','invalidate_dependencies']) + '\n}'
main = '''
$pair ?called_method_instance=new called_method_instance();
$old=new ast_function_declaration();
$current=new ast_function_declaration();
$override=new ast_function_declaration();
$record=new record_type_definition();
called_method_instance::replace_implementation($pair,$old);
$override->set_adapted_base($old);
$record->select_iterator($old);
if (lock($old->instance) !== $pair || lock($override->adapted_base) !== $old || $record->iteration_method() !== $old) {return 1;}
called_method_instance::replace_implementation($pair,$current);
$override->set_adapted_base($current);
$record->select_iterator($current);
if (lock($old->instance) !== null || lock($current->instance) !== $pair || $pair->callable_implementation() !== $current) {return 2;}
if (lock($override->adapted_base) !== $current || $record->iteration_method() !== $current) {return 3;}
called_method_instance::replace_implementation($pair,null);
$override->invalidate_dependencies();
$record->invalidate_dependencies();
if ($pair->callable_implementation() !== null || lock($current->instance) !== null || lock($override->adapted_base) !== null || $record->iteration_method() !== null) {return 4;}
$override->set_adapted_base($old);
$override->reset_preparation();
if (lock($override->adapted_base) !== null) {return 5;}
$temp ?ast_function_declaration=new ast_function_declaration();
$record->select_iterator($temp);
$override->set_adapted_base($temp);
$temp=null;
if ($record->iteration_method() !== null || lock($override->adapted_base) !== null) {return 6;}
called_method_instance::replace_implementation($pair,$current);
$pair=null;
if (lock($current->instance) !== null) {return 7;}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')])
