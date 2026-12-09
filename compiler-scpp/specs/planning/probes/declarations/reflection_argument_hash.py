"""Qualify borrowed reflection argument reads against the PHP binder's two lookup orders."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

source = (repo / 'compiler-scpp/03_parse/structures/source.phs').read_text()
record = source[source.index('final class reflection_attribute_use'):source.index('final class declaration_attribute_entry')]
model = '''
abstract class ast_expression {public virtual function byte_start():int {return 0;}}
class ast_integer_expression extends ast_expression {}
class ast_string_expression extends ast_expression {}
''' + record + '''
function registration(const hash<ast_expression,string> &$args):bool {
    if (count($args) !== 2 || !hash_contains($args, "name") || !hash_contains($args, "target")) {
        return false;
    }
    return $args["name"] instanceof ast_string_expression && $args["target"] instanceof ast_string_expression;
}

// Compare the binder's two key sets and visit the operands in declaration order.
function matches(const hash<ast_expression,string> &$args, const hash<ast_expression,string> &$expected):bool {
    if (count($args) !== count($expected)) { return false; }
    foreach ($expected as $key => $expr) {
        if (!hash_contains($args, $key) || $args[$key] !== $expr) { return false; }
    }
    return true;
}
'''
main = '''
$name = new ast_string_expression();
$target = new ast_string_expression();
$use = new reflection_attribute_use(0, ["target" => $target, "name" => $name]);
$expected hash<ast_expression,string> = ["name" => $name, "target" => $target];
if (!registration($use->arguments) || !matches($use->arguments, $expected)) {return 1;}
foreach ($use->arguments as $key => $expr) {echo $key, ";";}
$wrong = new reflection_attribute_use(0, ["name" => $target, "target" => $name]);
if (matches($wrong->arguments, $expected)) {return 2;}
$missing = new reflection_attribute_use(0, ["name" => $name]);
$unknown = new reflection_attribute_use(0, ["name" => $name, "extra" => $target]);
$extra = new reflection_attribute_use(0, ["target" => $target, "name" => $name, "extra" => $name]);
if (registration($missing->arguments) || registration($unknown->arguments) || registration($extra->arguments)) {return 3;}
if (matches($missing->arguments,$expected) || matches($unknown->arguments,$expected) || matches($extra->arguments,$expected)) {return 4;}
$badType = new reflection_attribute_use(0, ["target" => new ast_integer_expression(), "name" => $name]);
if (registration($badType->arguments)) {return 5;}
$empty = new reflection_attribute_use(0, []);
if (!matches($empty->arguments, $empty->arguments) || registration($empty->arguments)) {return 6;}
return 8;
'''
if __name__ == '__main__':
    with TemporaryDirectory() as work:
        revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'target;name;')],
                  support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
