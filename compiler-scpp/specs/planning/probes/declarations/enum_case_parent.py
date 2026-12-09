"""Compile the authored attachment and case factory; keep a literal past its parent's lifetime."""
from pathlib import Path
import sys
from tempfile import TemporaryDirectory

repo = Path(__file__).resolve().parents[5]
sys.path.insert(0, str(repo / 'compiler/tests'))
from collection_goal_native import revisions

structures = repo / 'compiler-scpp/03_parse/structures'
abstract = (structures / 'abstract.phs').read_text()
model = abstract[abstract.index('enum ast_attachment_state:'):abstract.index('/** Source queries walk ownership;')] + '}\n'
model += 'abstract class ast_expression extends ast_node {}\nclass ast_integer_expression extends ast_expression {}\n'
case = (structures / 'enums.phs').read_text().split('final class ast_enum_case ', 1)[1]
# Include the owned slot, constructor and factory verbatim. Omit unrelated declaration interfaces.
model += ('final class ast_enum_case extends ast_node { public string $short_name; public ?string $namespace;\n'
          + case[case.index('public private(set) ast_expression'):case.index('###:migration_stub:class:ast_enum_case:method:duplicate_category')]
          + '}\n')
# Exercise the authored fixed-field and list factories, including inherited concrete types.
collections = (structures / 'collections.phs').read_text()
strings = (structures / 'strings.phs').read_text()
def section(text, start, end):
    return text.split(start, 1)[1].split(end, 1)[0]

model += 'class ast_index_expression extends ast_expression { public virtual function byte_start():uint32 {return $this->start;} public ast_expression $receiver; public ast_expression $index;\n'
model += 'protected function __construct' + section(collections.split('class ast_index_expression extends', 1)[1],
    'protected function __construct', '/** METHODS */') + '}\n'
model += 'final class ast_interpolation_index extends ast_index_expression { public static function create' + section(
    strings.split('class ast_interpolation_index extends', 1)[1], 'public static function create', '\n}') + '\n}\n'
model += 'class ast_collection_expression extends ast_expression { public vector<ast_expression> $elements;\n'
model += 'protected function __construct' + section(collections.split('class ast_collection_expression extends', 1)[1],
    'protected function __construct', '/** METHODS */') + '}\n'
model += 'final class ast_tuple_expression' + section(collections, 'final class ast_tuple_expression', '/** One ordered')
# Include keyed constructors and factories, independently of collection type preparation.
model += 'abstract class ast_collection_literal extends ast_expression {}\n'
model += 'final class ast_keyed_entry' + section(collections, 'final class ast_keyed_entry',
    'public function settle_collection(type_definition $type)') + '}\n'
# Use the actual three-level loop constructors and factory with a minimal block payload.
loops = (structures / 'loops.phs').read_text()
model += 'abstract class ast_statement extends ast_node {}\nfinal class ast_block extends ast_node {}\n'
model += 'interface ast_transfer_destination { public function start_position():uint32; }\n'
model += section(loops, 'namespace scpp\\compiler;', '/** Test before every iteration:')
model += 'final class ast_while_else_statement' + section(loops, 'final class ast_while_else_statement', '/** Execute the body')
# Keep the output factory verbatim, omitting only the unrelated formatter cache.
output = (structures / 'output.phs').read_text()
model += 'final class ast_echo_statement extends ast_statement {public private(set) vector<ast_expression> $values;\n'
model += 'private function __construct' + output.split('private function __construct', 1)[1]
# Exercise the concrete comparison vector and attach only the nullsafe operand.
expr = (structures / 'expressions.phs').read_text()
model += 'class ast_binary_expression extends ast_expression {}\n'
model += 'final class ast_comparison_chain' + section(expr, 'final class ast_comparison_chain',
    '###:migration_stub:class:ast_comparison_chain:method:settle_chain') + '}\n'
model += 'interface ast_chain_site {} interface ast_member_site extends ast_chain_site {}\n'
model += 'class member_operand extends ast_expression implements ast_member_site {}\n'
record = (structures / 'structs.phs').read_text().split('final class ast_nullsafe_member extends', 1)[1]
model += ('final class ast_nullsafe_member extends ast_expression { public ast_chain_site $operand; '
          'private weak<ast_member_site> $guarded_member;\nprivate function __construct'
          + section(record, 'private function __construct', '/** METHODS */') + '}\n')
main = '''
function reject(ast_node $child, ast_node $candidate, string $reason):bool {
    try { $child->attach($candidate); }
    catch (Exception $error) { return $error->get_message() === $reason; }
    return false;
}
function with_case(ast_integer_expression $literal):void {
    $case = ast_enum_case::create("Red", $literal, 1, 5);
    if ($case->initializer !== $literal || $literal->parent_node() !== $case) { throw new Exception("parent identity"); }
    try { ast_enum_case::create("Failed", $literal, 1, 5); throw new Exception("accepted shared child"); }
    catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
    if ($literal->parent_node() !== $case) { throw new Exception("failed replacement disturbed parent"); }
    if (!reject($case, $literal, "AST ownership cycle")) { throw new Exception("cycle admitted"); }
    $root = new ast_integer_expression(0, 6);
    $case->attach($root);
    $parent = $literal->parent_node();
    if ($parent === null || $parent->parent_node() !== $root) { throw new Exception("ancestor traversal"); }
    if (!reject($literal, $root, "AST parent is already settled")) { throw new Exception("second attachment"); }
}
$literal = new ast_integer_expression(3, 4);
with_case($literal);
if ($literal->parent_node() !== null) { return 11; }
if ((int)$literal->start !== 3) { return 12; }
$fresh = new ast_integer_expression(2, 4);
if (!reject($literal, $fresh, "AST parent is already settled")) { return 2; }
if (!reject($fresh, $fresh, "AST ownership cycle")) { return 3; }
$case = ast_enum_case::create("Blue", $fresh, 1, 5);
if ($fresh->parent_node() !== $case) { return 4; }
$first = new ast_integer_expression(0, 1);
$second = new ast_integer_expression(1, 2);
$original = ast_tuple_expression::create(0, 2, [$second]);
try { ast_interpolation_index::create($first, $second, 2); return 5; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
if ($first->parent_node() !== null || $second->parent_node() !== $original) { return 6; }
try { ast_tuple_expression::create(0, 2, [$first, $first]); return 7; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
$third = new ast_integer_expression(2, 3);
try { ast_echo_statement::create(0, 3, [$first, $third, $second]); return 17; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
if ($first->parent_node() !== null || $third->parent_node() !== null || $second->parent_node() !== $original) { return 18; }
$output = ast_echo_statement::create(0, 3, [$third]);
if ($output->values[0] !== $third || $third->parent_node() !== $output) { return 19; }
$retry ast_index_expression = ast_interpolation_index::create($first, new ast_integer_expression(1, 2), 2);
if (!($retry instanceof ast_interpolation_index) || $first->parent_node() !== $retry) { return 9; }
if ($retry->index->parent_node() !== $retry || $original->elements[0] !== $second) { return 10; }
$key = new ast_integer_expression(0, 1);
$value = new ast_integer_expression(1, 2);
$entry = ast_keyed_entry::create($key, $value);
$occupiedEntry = ast_keyed_entry::create(new ast_integer_expression(2, 3), new ast_integer_expression(3, 4));
$otherEntry = ast_keyed_entry::create(new ast_integer_expression(0, 1), new ast_integer_expression(1, 2));
$keyedOwner = ast_keyed_collection_expression::create(0, 4, [$occupiedEntry]);
try { ast_keyed_collection_expression::create(0, 4, [$entry, $otherEntry, $occupiedEntry]); return 20; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
if ($occupiedEntry->parent_node() !== $keyedOwner || $entry->parent_node() !== null || $otherEntry->parent_node() !== null) { return 21; }
if ($entry->key !== $key || $key->parent_node() !== $entry || $value->parent_node() !== $entry) { return 22; }
try { ast_keyed_collection_expression::create(0, 2, [$entry, $entry]); return 23; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
$keyedRetry = ast_keyed_collection_expression::create(0, 2, [$otherEntry, $entry]);
if ($keyedRetry->entries[0] !== $otherEntry || $keyedRetry->entries[1] !== $entry || $otherEntry->parent_node() !== $keyedRetry || $entry->parent_node() !== $keyedRetry) { return 24; }
$body = new ast_block(2, 4);
$condition = new ast_integer_expression(0, 1);
$occupied = new ast_block(4, 6);
$holder = new ast_block(0, 6);
$occupied->attach($holder);
try { ast_while_else_statement::create(0, $condition, $body, $occupied); return 14; }
catch (Exception $error) { if ($error->get_message() !== "AST parent is already settled") { throw $error; } }
if ($body->parent_node() !== null || $condition->parent_node() !== null || $occupied->parent_node() !== $holder) { return 15; }
$otherwise = new ast_block(4, 6);
$loop = ast_while_else_statement::create(0, $condition, $body, $otherwise);
if ($body->parent_node() !== $loop || $condition->parent_node() !== $loop || $otherwise->parent_node() !== $loop) { return 16; }
$link = new ast_binary_expression(0, 1);
try { ast_comparison_chain::create(0, 2, [$link, $link]); return 25; }
catch (Exception $error) { if ($link->parent_node() !== null) { return 26; } }
$chain = ast_comparison_chain::create(0, 2, [$link]);
if ($link->parent_node() !== $chain) { return 27; }
$member = new member_operand(0, 1);
$guard = new member_operand(0, 1);
$wrapper = ast_nullsafe_member::create($member, $guard);
if ($member->parent_node() !== $wrapper || $guard->parent_node() !== null) { return 28; }
return 8;
'''
with TemporaryDirectory() as work:
    revisions(Path(work), 'php', {'model': model, 'main': main}, [(None, None, b'')],
              support_sources={'module.json': '{"entry":"main.phs","dependencies":{"runtime":{"modules":["numeric"]}}}'})
