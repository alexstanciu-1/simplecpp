"""Run the mirror's lexical lookup, provenance link and authored file retention in native code."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo/'compiler/tests'))
from collection_goal_native import revisions

structures = repo/'compiler-scpp/03_parse/structures'
abstract = (structures/'abstract.phs').read_text()
traits = (structures/'traits.phs').read_text()
source = (structures/'source.phs').read_text()
model = abstract[abstract.index('trait trait_member_origin'):abstract.index('/** One expression')]
model += 'abstract class ast_node {private weak<ast_node> $parent;\n'
model += abstract[abstract.index('public function parent_node'):abstract.index('/** CONSTRUCTOR',abstract.index('public function parent_node'))]
model += '''public function attach(ast_node $owner):void {$this->parent=weak($owner);}
'''
model += abstract[abstract.index('public function enclosing_file'):abstract.index('public function source(): source_file')]
model += '}\nclass ast_trait_declaration extends ast_node {}\nclass ast_type_reference extends ast_node {}\n'
model += traits[traits.index('final class trait_file_context'):]
model += 'class ast_file_node extends ast_node {\n' + source[source.index('private weak<ast_file_node>'):source.index('}',source.index('public override function lexical_anchor'))+1]
model += '''
    public hash<uint32,string> $declarations=[];
    public Tokens $tokens;
    public ?trait_file_context $trait_context;
    public function __construct() {$this->tokens=new Tokens(); $this->file_self=weak($this); $this->trait_context=new trait_file_context();}
}
class Member extends ast_node {use trait_member_origin {override lexical_anchor;}}
class Leaf extends ast_node {}
function authored():ast_file_node {
    $file=new ast_file_node();
    $trait=new ast_trait_declaration();
    $trait->attach($file);
    $ctx=$file->trait_context;
    $ctx->origins["T"]=$trait;
    return $file;
}
function imported(ast_file_node $file, ast_file_node $consumer):Member {
    $ctx=$file->trait_context;
    $member=new Member();
    $member->attach($consumer);
    $member->bind_trait_origin($ctx->origins["T"]);
    return $member;
}
'''
# Exercise the authored composition handoff. Parsing the contribution itself is still a PHS stub.
parser = (structures.parent/'parser.phs').read_text()
model += """
class Source {public string $path="consumer";}
class Tokens {public Source $source; public function __construct() {$this->source=new Source();}}
class Parser {
    private hash<hash<weak<ast_trait_declaration>,string>,string> $trait_bindings=[];
    public static function for_file(ast_file_node $file):Parser {return new Parser();}
    public function parse(bool $included):ast_file_node {return new ast_file_node();}
""" + parser[parser.index('public static function composed('):parser.index('/** Parse one embedded JS')] + '}'
main = '''
$original ?ast_file_node=authored();
$watch=weak($original);
$composed ?ast_file_node=new ast_file_node();
$composed->trait_context->retain_origins($original);
$member=imported($original,$composed);
$leaf=new Leaf();
$leaf->attach($member);
if ($member->lexical_root() !== $original || $leaf->lexical_root() !== $original || $original->lexical_root() !== $original) {return 1;}
$original=null;
$again ?ast_file_node=new ast_file_node();
$again->trait_context->retain_origins($composed);
$view=weak($composed);
$composed=null;
if (lock($view) !== null || $member->lexical_root() !== lock($watch)) {return 2;}
$replacement=authored();
$fresh=imported($replacement,$again);
if ($fresh->lexical_root() !== $replacement || $fresh->member_origin() === $member->member_origin()) {return 3;}
$local=new Member();
$local->attach($replacement);
if ($local->lexical_root() !== $replacement || $local->member_origin() !== null) {return 4;}
$again=null;
if (lock($watch) !== null) {return 5;}
try {$leaf->lexical_root(); return 6;} catch (Exception $error) {
    if ($error->get_message() !== "Trait lexical source expired") {return 7;}
}
$external ?ast_file_node=authored();
$held=imported($external,$replacement);
$external=null;
try {$held->lexical_root(); return 9;} catch (Exception $error) {
    if ($error->get_message() !== "Trait lexical source expired") {return 10;}
}
$oldSource ?ast_file_node=authored();
$oldTrait ?ast_trait_declaration=$oldSource->trait_context->origins["T"];
$bindings hash<hash<weak<ast_trait_declaration>,string>,string>=["Alias"=>["T"=>weak($oldTrait)]];
$first=Parser::composed($replacement,$bindings);
$newTrait=$replacement->trait_context->origins["T"];
$bindings["Alias"]["T"]=weak($newTrait);
$second=Parser::composed($replacement,$bindings);
if (lock($first->trait_context->bindings["Alias"]["T"]) !== $oldTrait || lock($second->trait_context->bindings["Alias"]["T"]) !== $newTrait) {return 11;}
$oldSource=null;
$oldTrait=null;
if (lock($first->trait_context->bindings["Alias"]["T"]) !== null) {return 12;}
return 8;'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model,'main':main}, [(None,None,b'')],
              support_sources={'module.json':'{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
