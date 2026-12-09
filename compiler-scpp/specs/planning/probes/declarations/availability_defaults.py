"""Exercise authored availability boundaries with a token source and a minimal parse body."""
import re
import sys
from pathlib import Path
from tempfile import TemporaryDirectory

root = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(root/'compiler/tests'))
from collection_goal_native import revisions


def method(source, name):
    return re.search(r'^\t(?:public|private) (?:static )?function ' + name
                     + r'\(.*?^\t}', source, re.M | re.S)[0]


mirror = root/'compiler-scpp'
parser = (mirror/'03_parse/parser.phs').read_text().split('final class Parser', 1)[1]
node = (mirror/'03_parse/structures/source.phs').read_text().split('final class ast_file_node', 1)[1]
frontend = (mirror/'compiler/frontend.phs').read_text()
availability = (mirror/'types/availability.phs').read_text()
model = '''
class source_file {}
class token_list {public vector<int> $tokens = [];}
interface declaration_sink {}
class Syntax_Cursor {
    public readonly token_list $tokens;
    public function __construct(set:$tokens, uint32 $start = 0) {}
}
class Namespace_Syntax {public function __construct(Syntax_Cursor $cursor) {}}
class scope {public function __construct(?scope $parent, ?string $namespace) {}}
class ast_node {public function __construct(int $start, int $end, bool $defer_end = false, bool $file_root = false) {}}
final readonly class type_availability {
    private hash<bool,string> $modules;
    public bool $general_api;
''' + method(availability, '__construct') + method(availability, 'allows') + '''
}
class ast_file_node extends ast_node {
    private weak<ast_file_node> $file_self;
    public readonly type_availability $type_availability;
    public readonly token_list $tokens;
    public readonly scope $scope;
''' + method(node, '__construct') + '''
}
class Parser {
    public readonly Syntax_Cursor $cursor;
    private readonly Namespace_Syntax $names;
    private ?declaration_sink $sink;
    private readonly type_availability $availability;
''' + method(parser, '__construct') + method(parser, 'for_file') + method(parser, 'standalone') + method(parser, 'create_root') + '''
    public function parse(): ast_file_node {
        return $this->create_root();
    }
    public static function fragment(token_list $tokens): ast_file_node {
        $parser = self::standalone($tokens);
        return $parser->parse();
    }
}
class Source_Frontend {
    public function scan(source_file $source): token_list {return new token_list();}
''' + method(frontend, 'parse') + method(frontend, 'collect') + '}'
main = '''
$f = new Source_Frontend();
$s = new source_file();
$a = $f->parse($s);
$b = $f->parse($s);
if ($a->type_availability === $b->type_availability || $a->type_availability->general_api) {return 1;}
$selected = new type_availability(["runtime-filesystem"], true);
$old = $f->collect($s, availability: $selected);
$p = Parser::for_file($old);
$new = $p->parse();
if ($old === $new || $new->tokens !== $old->tokens) {return 2;}
if ($old->type_availability !== $selected || $new->type_availability !== $selected) {return 3;}
if (!$selected->general_api || !$selected->allows("runtime-filesystem") || $a->type_availability->allows("runtime-filesystem")) {return 4;}
$c = Parser::fragment($old->tokens);
$d = Parser::fragment($old->tokens);
if ($c->type_availability === $d->type_availability || $c->type_availability === $selected) {return 5;}
return 8;'''
# Every omitted default is fresh. Explicit null in the availability slot is still invalid.
main = main.replace('return 8;', """
$parser = new Parser($old->tokens, null);
$direct = new ast_file_node($old->tokens, null);
if ($parser->parse()->type_availability === $direct->type_availability) {return 6;}
if ($f->collect($s, null, $selected)->type_availability !== $selected) {return 7;}
return 8;""")
edits = [(None, None, b''),
         ('main', main.replace('availability: $selected', 'availability: null'), None),
         ('main', main, b'')]
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model':model, 'main':main}, edits,
              support_sources={'module.json': '{"dependencies":{"runtime":{"modules":["numeric"]}}}'})
