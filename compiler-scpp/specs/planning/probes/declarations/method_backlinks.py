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
    methods = [re.search(r'^\t(?:public|private) [^\n]*function ' + method + r'\(.*?^\t}', code, re.M | re.S)[0]
               for method in methods]
    return '\n'.join(fields + methods).replace('public override function', 'public function')


model = 'class called_method_instance {\n' + members('04_analyze/prepare/called_methods.phs',
    'called_method_instance', ['implementation'], ['replace_implementation','callable_implementation']) + '\n}\n'
model += """
class symbol_entry {}
class scope {
    public weak<scope> $parent;
    public symbol_entry $symbol; public function __construct() {$this->symbol=new symbol_entry();}
    public function entry(string $key):symbol_entry {return $this->symbol;}
}
class file_node { public scope $scope; public function __construct() {$this->scope=new scope();} }
enum record_layout_state:int {case pending=0; case ready=1;}
interface dependency_watcher {}
class Dependency_Watches {
    public int $changes=0;
    public ?dependency_watcher $forgot=null;
    public ?ast_function_declaration $previous=null;
    public ?ast_function_declaration $current=null;
    public function changed(symbol_entry $symbol):void {$this->changes++;}
    public function forget(dependency_watcher $subject):void {$this->forgot=$subject;}
    public function replace_signature(ast_function_declaration $old, ast_function_declaration $replacement):void {
        $this->previous=$old;
        $this->current=$replacement;
    }
}
class ast_function_declaration implements dependency_watcher {
    public file_node $file; public function __construct() {$this->file=new file_node();}
    public function root():file_node {return $this->file;}
    public function symbol_key():string {return "fn";}
    private string $source_key="";
    public function dependency_source_key():string {return $this->source_key;}
""" + members('03_parse/structures/functions.phs',
    'ast_function_declaration', ['instance','adapted_base','signature_dependencies'],
    ['bind_instance','bind_source_key','set_adapted_base','reset_preparation','invalidate_dependencies',
     'retire_signature','watch_signature','notify_signature']) + '\n}\n'
model += """class ast_record_declaration {
    public record_type_definition $definition;
    public function __construct() {$this->definition=new record_type_definition(weak($this));}
}
class record_type_definition implements dependency_watcher {
    private weak<ast_record_declaration> $declaration;
    public function __construct(weak<ast_record_declaration> $decl) {$this->declaration=$decl;}
    public function defining_declaration():ast_record_declaration {$decl=lock($this->declaration); if ($decl === null) {throw new Exception("expired");} return $decl;}
    private string $source_key="";
    public record_layout_state $layout_state=record_layout_state::pending;
""" + members('types/struct.phs','record_type_definition',
    ['iterator','dependencies','symbol'], ['select_iterator','iteration_method','invalidate_dependencies',
    'bind_layout','detach_layout','dependency_source_key']) + '\n}'
main = '''
$pair ?called_method_instance=new called_method_instance();
$old=new ast_function_declaration();
$current=new ast_function_declaration();
$override=new ast_function_declaration();
$decl=new ast_record_declaration();
$record=$decl->definition;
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
$scope=new scope();
$old->file->scope->parent=weak($scope);
$current->file->scope->parent=weak($scope);
$watches ?Dependency_Watches=new Dependency_Watches();
$old->watch_signature($watches);
$old->bind_source_key("src");
ast_function_declaration::retire_signature($old,$current);
if ($watches->previous !== $old || $watches->current !== $current || $current->dependency_source_key() !== "src") {return 11;}
$old->invalidate_dependencies();
$current->invalidate_dependencies();
if ($watches->changes !== 1) {return 12;}
ast_function_declaration::retire_signature($current,null);
$current->invalidate_dependencies();
if ($watches->forgot !== $current || $watches->changes !== 2) {return 13;}
$old->watch_signature($watches);
$old->invalidate_dependencies();
if ($watches->changes !== 3) {return 14;}
$first=new Dependency_Watches();
$record->bind_layout("first",$scope->symbol,$first);
$record->bind_layout("next",$scope->symbol,$watches);
if ($first->forgot !== $record || $record->dependency_source_key() !== "next") {return 15;}
$record->layout_state=record_layout_state::ready;
$record->invalidate_dependencies();
$record->invalidate_dependencies();
if ($first->changes !== 0 || $watches->changes !== 4) {return 16;}
$record->detach_layout();
$record->layout_state=record_layout_state::ready;
$record->invalidate_dependencies();
if ($watches->changes !== 4) {return 17;}
$record->bind_layout("again",$scope->symbol,$watches);
$record->layout_state=record_layout_state::ready;
$record->invalidate_dependencies();
if ($watches->changes !== 5) {return 18;}
$observer=weak($watches);
$watches=null;
if (lock($observer) !== null) {return 19;}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')])
