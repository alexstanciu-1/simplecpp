"""Execute the mirror's block indexes and operation-scoped constructors with small collaborators."""
import re
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
mirror = repo/'compiler-scpp'
sys.path.insert(0, str(repo/'compiler/tests'))
from collection_goal_native import revisions


def section(path, name, first, last):
    source = (mirror/path).read_text().split('class ' + name + ' ', 1)[1]
    return source[source.index(first):source.index(last, source.index(first))]


def method(path, name, member):
    source = (mirror/path).read_text().split('class ' + name, 1)[1]
    return re.search(r'^\t(?:public|private|protected) function ' + member +
                     r'\(.*?^\t}', source, re.M | re.S)[0]


model = '''
enum flavor:string {case php="php"; case cpp="cpp"; case js="js"; case python="py";}
enum token_kind:uint8 {case scope=1; case backslash=2; case dot=3;}
class source_file {public flavor $flavor; public function __construct(set:$flavor) {}}
class token_list {public source_file $source; public vector<int> $tokens=[];
    public function __construct(set:$source) {}}
interface declaration_sink {}
class Sink implements declaration_sink {}
class type_availability {}
'''
for name, path, fields, methods in [
        ('Tokenizer','02_tokenize/tokens.phs',['source'],['__construct']),
        ('Syntax_Cursor','03_parse/cursor.phs',['tokens','index'],['__construct','position','at_end']),
        ('Namespace_Syntax','03_parse/namespaces.phs',['cursor','separator','root_marker'],['__construct']),
        ('Parser','03_parse/parser.phs',['cursor','names','sink','availability'],['__construct'])]:
    source = (mirror/path).read_text().split('class ' + name, 1)[1]
    model += 'class ' + name + ' {\n'
    for field in fields:
        model += re.search(r'^\t(?:public|private) [^\n]*? \$' + field + r'\b[^\n]*;', source, re.M)[0] + '\n'
    model += '\n'.join(method(path,name,m) for m in methods) + '\n}\n'
model += '''
class ast_node {public function __construct(uint32 $start,uint32 $end) {}}
class ast_statement extends ast_node {}
class ast_name_expression extends ast_node {}
class ast_local_declaration extends ast_statement {}
class scope {}
class ast_statement_block extends ast_node {
''' + section('03_parse/structures/blocks.phs','ast_statement_block','public private(set) scope','protected static function attach_statements') + '''
}
class Block extends ast_statement_block {
    public static function build(vector<ast_statement> $statements,hash<weak<ast_local_declaration>,uint32> $locals,
        vector<weak<ast_name_expression>> $refs):Block {return new Block(0,3,$statements,$locals,$refs,new scope());}
}
'''
main = '''
$source ?source_file=new source_file(flavor::php);
$sw=weak($source);
$scanner ?Tokenizer=new Tokenizer($source);
$source=null;
if (lock($sw) === null) {return 1;}
$scanner=null;
if (lock($sw) !== null) {return 2;}
$tokens ?token_list=new token_list(new source_file(flavor::js));
$tw=weak($tokens);
$cursor ?Syntax_Cursor=new Syntax_Cursor($tokens);
$cw=weak($cursor);
$names ?Namespace_Syntax=new Namespace_Syntax($cursor);
$tokens=null;
$cursor=null;
if (lock($cw) === null || !lock($cw)->at_end() || lock($tw) === null) {return 3;}
$names=null;
if (lock($cw) !== null || lock($tw) !== null) {return 4;}
$sink ?Sink=new Sink();
$seen=weak($sink);
$p ?Parser=new Parser(new token_list(new source_file(flavor::php)),$sink,new type_availability());
$sink=null;
if (lock($seen) === null || !$p->cursor->at_end()) {return 5;}
$p=null;
if (lock($seen) !== null) {return 6;}
$a ?ast_local_declaration=new ast_local_declaration(0,1);
$b=new ast_local_declaration(2,3);
$x ?ast_name_expression=new ast_name_expression(0,1);
$y=new ast_name_expression(2,3);
$block ?Block=Block::build([$a,new ast_statement(1,2),$b],[(uint32)0=>weak($a),(uint32)2=>weak($b)],[weak($y),weak($x),weak($y)]);
if (count($block->locals) !== 2 || hash_contains($block->locals,(uint32)1) || lock($block->locals[(uint32)0]) !== $a || lock($block->locals[(uint32)2]) !== $b) {return 7;}
$index=$block->locals;
if (count($block->references) !== 3 || lock($block->references[0]) !== $y || lock($block->references[1]) !== $x || lock($block->references[2]) !== $y) {return 9;}
$x=null;
if (lock($block->references[1]) !== null) {return 10;}
$a=null;
if (lock($index[(uint32)0]) === null) {return 11;}
$block=null;
if (lock($index[(uint32)0]) !== null) {return 12;}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work),'php',{'model':model,'main':main},[(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
