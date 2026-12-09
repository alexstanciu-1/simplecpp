"""Execute the authored two-pass binder against overlapping, source-keyed AST inventories."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

mirror = repo/'compiler-scpp'
def body(path):
    return (mirror/path).read_text().split('namespace scpp\\compiler;', 1)[1]

model = '''
enum value_kind:int {case string=1; case integer=2; case boolean=3;}
enum flavor:int {case php=1; case cpp=2; case js=3;}
class source_file {public flavor $flavor=flavor::php;}
class diagnostic extends Exception {
    public string $reason; public function __construct(source_file $source,uint32 $offset,set:$reason) {}
}
class ast_node {
    public virtual function byte_start():uint32 {return 0;}
    public function source():source_file {return new source_file();}
    public virtual function parent_node():?ast_node {return null;}
}
class ast_expression extends ast_node {}
class ast_string_expression extends ast_expression {
    public string $text; public function __construct(set:$text) {}
    public function source_text():string {return $this->text;}
}
class ast_interpolation_text extends ast_string_expression {}
class ast_property_name_string extends ast_string_expression {}
class ast_keyword_expression extends ast_expression {public string $word; public function __construct(set:$word) {}}
enum token_kind:uint8 {case minus=1; case digits=2;}
class token {public uint32 $offset=0; public token_kind $kind; public function __construct(set:$kind) {}}
class token_list {
    public source_file $source; public vector<token> $tokens=[]; public string $text;
    public function __construct(set:$text,bool $negative) {
         $this->source = new source_file();
        if ($negative) {$this->tokens[]=new token(token_kind::minus);}
        $this->tokens[]=new token(token_kind::digits);
    }
    public function text_at(int $i):string {return $this->text;}
}
class integer_file {public token_list $tokens; public function __construct(set:$tokens) {}}
class ast_integer_expression extends ast_expression {
    public uint32 $start=0; public uint32 $end=1; private integer_file $file;
    public function __construct(string $text,bool $negative) {
        $this->file=new integer_file(new token_list($text,$negative)); if ($negative) {$this->end=(uint32)2;}
    }
    public function lexical_root():integer_file {return $this->file;}
}
class type_definition {public string $name; public function __construct(set:$name) {}
    public virtual function cpp_type():string {return "";}
    public virtual function cpp_headers():vector<string> {return [];}
}
class ast_instance_field extends ast_node {
    public bool $is_private=false; public bool $is_protected=false; public string $short_name;
    private type_definition $type;
    public function __construct(set:$short_name,set:$type) {}
    public function type_def():type_definition {return $this->type;}
}
class ast_record_declaration extends ast_node {
    public bool $is_data=true;
    public record_type_definition $definition;
    public hash<ast_instance_field,string> $fields=[];
    public function __construct() {$this->definition=new record_type_definition(weak($this));}
}
class record_type_definition {
    private weak<ast_record_declaration> $decl;
    public function __construct(set:$decl) {}
    public function defining_declaration():ast_record_declaration {
        $d=lock($this->decl); if ($d === null) {throw new Exception("expired");} return $d;
    }
    public function base():?record_type_definition {return null;}
}
class ast_file_node extends ast_node {
    public ast_record_declaration $owned;
    public hash<declaration_attribute_entry,int> $reflection_attributes=[];
    public function __construct(set:$owned,hash<reflection_attribute_use,string> $uses) {
        $this->reflection_attributes[17]=new declaration_attribute_entry($this->owned,$uses);
    }
}
''' + body('03_parse/structures/source.phs').split('/**\n * File root',1)[0] + body('04_analyze/prepare/strings.phs') + body('04_analyze/prepare/reflection.phs')
model += (mirror/'generated/types/int64.phs').read_text().split('namespace scpp\\compiler {')[1].rsplit('}',1)[0]
main = '''
function schema():ast_file_node {
    $decl=new ast_record_declaration();
    $decl->fields["label"]=new ast_instance_field("label",new type_definition("string"));
    $decl->fields["width"]=new ast_instance_field("width",new type_definition("int64"));
    $name=new ast_string_expression('"orm.tag"');
    $target=new ast_string_expression('"model"');
    return new ast_file_node($decl,["reflection.attribute"=>new reflection_attribute_use(0,["name"=>$name,"target"=>$target])]);
}
function consumer(string $quoted,string $width="0x8000000000000000"):ast_file_node {
    return new ast_file_node(new ast_record_declaration(),["orm.tag"=>new reflection_attribute_use(0,["width"=>new ast_integer_expression($width,true),"label"=>new ast_string_expression($quoted)])]);
}
$old=schema();
$first=consumer('"first"');
$old_files hash<ast_file_node,string> = ["model.phs"=>$first,"schema.phs"=>$old];
Reflection_Preparation::bind($old_files);
$original=$first->reflection_attributes[17]->bindings[0];
$current=schema();
$second=consumer('"second"');
$files hash<ast_file_node,string> = ["model.phs"=>$second,"schema.phs"=>$current];
Reflection_Preparation::bind($files);
$entry=$second->reflection_attributes[17];
if (lock($original->declaration) !== $old->owned || $original->values["label"]->text !== "first") {return 1;}
if (lock($entry->bindings[0]->declaration) !== $current->owned || $entry->bindings[0]->values["label"]->text !== "second") {return 2;}
$missing hash<ast_file_node,string> = ["model.phs"=>$second];
try {Reflection_Preparation::bind($missing); return 3;} catch (diagnostic $error) {
    if ($error->reason !== "Unknown reflection attribute orm.tag" || count($entry->bindings) !== 0) {return 4;}
}
Reflection_Preparation::bind($files);
if (count($entry->bindings) !== 1 || lock($entry->bindings[0]->declaration) !== $current->owned) {return 5;}
$files["schema.phs"]=$old;
Reflection_Preparation::bind($files);
if (lock($entry->bindings[0]->declaration) !== $old->owned || $first->reflection_attributes[17]->bindings[0] !== $original) {return 6;}
if ($entry->bindings[0]->values["width"]->integer !== (-9223372036854775807 - 1)) {return 7;}
$files["model.phs"]=consumer('"too big"',"0o1000000000000000000001");
try {Reflection_Preparation::bind($files); return 9;} catch (diagnostic $e) {
    if ($e->reason !== "Integer literal is outside int64 range") {return 10;}
}
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
