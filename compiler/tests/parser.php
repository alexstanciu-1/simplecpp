<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';

use scpp\compiler\{assignment_intent, ast_assignment_statement, ast_field_expression, diagnostic, flavor, ast_integer_expression,
		ast_local_declaration, ast_name_expression, source_file, Source_Frontend};

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

// A failed constructor must release only the links it installed, including duplicate list elements.
function rejected_attachment(Closure $attempt): void
{
	try {
		$attempt();
	} catch (LogicException $error) {
		check($error->getMessage() === 'AST parent is already settled', $error->getMessage());
		return;
	}
	throw new RuntimeException('Expected an attachment failure');
}

$first = new ast_integer_expression(0, 1);
$second = new ast_integer_expression(1, 2);
$original = new scpp\compiler\ast_tuple_expression(0, 2, [$second]);
rejected_attachment(fn() => new scpp\compiler\ast_interpolation_index($first, $second, 2));
check($first->parent === null && $second->parent === $original, 'Failed second field disturbed child ownership');
rejected_attachment(fn() => new scpp\compiler\ast_tuple_expression(0, 2, [$first, $first]));
$retry = new scpp\compiler\ast_interpolation_index($first, new ast_integer_expression(1, 2), 2);
check($first->parent === $retry && $retry->index->parent === $retry, 'Retry lost the concrete parent');
unset($retry);
check($first->parent === null, 'Retained child kept the successfully constructed parent alive');
rejected_attachment(fn() => new scpp\compiler\ast_tuple_expression(0, 2, [$first]));

// A while/else owns children introduced at three levels: repeating body, test, and else suite.
$block = static fn() => new scpp\compiler\ast_block(2, 4, [], [], [], new scpp\compiler\scope());
$body = $block();
$test = new ast_integer_expression(0, 1);
$occupied = $block();
$holder = new scpp\compiler\ast_block_statement($occupied);
rejected_attachment(fn() => new scpp\compiler\ast_while_else_statement(0, $test, $body, $occupied));
check($body->parent === null && $test->parent === null && $occupied->parent === $holder, 'Failed else suite disturbed ownership');
$otherwise = $block();
$loop = new scpp\compiler\ast_while_else_statement(0, $test, $body, $otherwise);
check($body->parent === $loop && $test->parent === $loop && $otherwise->parent === $loop, 'Loop parents differ after retry');

// A prepared data construction borrows its literal's values. Written construction owns its operands.
$written = new ast_integer_expression(0, 1);
$literal = new scpp\compiler\ast_tuple_expression(0, 2, [$written]);
$view = new scpp\compiler\ast_data_construction(0, 2, [$written]);
check($view->arguments[0] === $written && $written->parent === $literal, 'Data construction reparented a literal operand');
$argument = new ast_integer_expression(0, 1);
$target = new scpp\compiler\ast_type_reference(0, 1, 'Point');
$original = new scpp\compiler\ast_new_expression(0, 2, $target);
rejected_attachment(fn() => new scpp\compiler\ast_base_initialization(0, 2, [$argument], true, $target));
check($argument->parent === null && $target->parent === $original, 'Failed construction consumed its argument');
$base = new scpp\compiler\ast_base_initialization(0, 2, [$argument], false);
check($argument->parent === $base, 'Implicit base target blocked retry');

$frontend = new Source_Frontend();
foreach ([['int count = 3; count = next;', flavor::cpp],
		['$count int = 3; $count = $next;', flavor::php],
		['let count: int = 3; count = next;', flavor::js]] as [$text, $flavor])
{
	$source = new source_file('example', $text, $flavor);
	$file = $frontend->parse($source);
	check(count($file->main()->body()->statements) === 2, 'Two shared statements');
	$local = $file->main()->body()->statements[0];
	check($local instanceof ast_local_declaration, 'Shared local declaration');
	check(($local->short_name === 'count') && ($local->type_reference?->name === 'int'), 'Names and type syntax');
	check(($local->initializer instanceof ast_integer_expression) && ($local->initializer->source_text() === '3'),
		'Raw integer');
	check(($local->byte_start() === 0) && str_ends_with($local->source_text(), ';'), 'Statement includes semicolon');
	check($local->root()->tokens->text_at($local->name_position()) === ($flavor === flavor::php ? '$count' : 'count'),
		'Original name spelling');
	check(($local->source() === $source) && ($file->tokens->source === $source), 'Retained source identity');
	$write = $file->main()->body()->statements[1];
	check(($write instanceof ast_assignment_statement) && ($write->name === 'count'), 'Shared assignment');
	check(($write->value instanceof ast_name_expression) && ($write->value->name === 'next'),
		'Normalized name reference');
	check($write->intent === ($flavor === flavor::php ? assignment_intent::declare_or_assign : assignment_intent::existing_binding),
		'Binding intent');
	check($frontend->parse(new source_file('empty', '', $flavor))->declarations === [], 'Empty file');
}
foreach ([['auto x = missing;', flavor::cpp], ['let x = missing;', flavor::js]] as [$text, $flavor]) {
	$local = $frontend->parse(new source_file('inferred', $text, $flavor))->main()->body()->statements[0];
	check(($local instanceof ast_local_declaration) && ($local->type_reference === null),
		'Inferred syntax without inference');
}
$file = $frontend->parse(new source_file('writes', '$x = 1; $x = 2;', flavor::php));
check($file->main()->body()->statements[0] instanceof ast_local_declaration, 'PHP first write must declare');
$write = $file->main()->body()->statements[1];
check(($write instanceof ast_assignment_statement) && ($write->intent === assignment_intent::declare_or_assign),
	'PHP subsequent write must assign');
// These require later profile/type/name checks, and must survive parsing unchanged.
$huge = '999999999999999999999999999999999999999999';
$file = $frontend->parse(new source_file('unresolved', 'Unknown x = ' . $huge . '; Unknown x = missing;', flavor::cpp));
check($file->main()->body()->statements[0]->initializer->source_text() === $huge, 'No host integer conversion');
check($file->main()->body()->statements[1]->initializer instanceof ast_name_expression,
	'No symbol lookup or duplicate check');
// Supported constant references and arithmetic are semantic work, not parser rejections.
$frontend->parse(new source_file('constant-reference', '$x = bare;', flavor::php));
$frontend->parse(new source_file('arithmetic', 'int x = 1 + 2;', flavor::cpp));
foreach (['int $value', '$value int'] as $field_syntax) {
	$record_file = $frontend->parse(new source_file('property-type',
		'class Counter { public private(set) ' . $field_syntax . ' = 42; }', flavor::php));
	$field = $record_file->declaration_nodes[0]->fields['value'];
	check($field->type_reference->name === 'int' && $field->is_private_set
		&& $field->initializer?->source_text() === '42', 'PHP field spellings preserve type, access and initializer');
}
foreach ([['int x = ;', flavor::cpp], ['let x = 1', flavor::js],
		['let x = 1;', flavor::php], ['$x int = 1;', flavor::js], ['let x: int = 1;', flavor::cpp],
		['auto x = 1;', flavor::js], ['int $x = 1;', flavor::cpp],
		['const x = 1;', flavor::js], ['class Counter { public int $value int = 42; }', flavor::php],
		['let x = 1 = 2;', flavor::js]] as [$text,
		$flavor])
{
	try {
		$frontend->parse(new source_file('invalid', $text, $flavor));
		throw new RuntimeException('Expected syntax rejection: ' . $text);
	}
	catch (diagnostic $error) {
		check($error->offset <= strlen($text), 'Source-contained error');
	}
}
$standalone = $frontend->parse(new source_file('standalone-block', '{ int x = 1; }', flavor::cpp));
check($standalone->main()->body()->statements[0] instanceof scpp\compiler\ast_block_statement,
	'Standalone braces produce a block statement');
try {
	$frontend->parse(new source_file('eof', "let x = 1;\nlet y =", flavor::js));
	throw new RuntimeException('Expected EOF rejection');
}
catch (diagnostic $error) {
	check(($error->offset === 18) && str_contains($error->getMessage(), 'eof:2:8:'), 'EOF byte location');
}
check($file->main()->body()->statements[0]->initializer->source_text() === $huge,
	'Old parsed file survives failures and later scans');
check(count($frontend->parse(new source_file('flat', str_repeat('int x = 1;', 10000), flavor::cpp))->main()->body()->statements) === 10000,
	'Flat statement sequence');
// The host grammar can contain arbitrary bytes outside a compiled JS rule.
$prefix = "\xff #π [ \"opaque prefix\nreadonly_if: ";
$body = '{ if (invoice.IssueDate !== null) { /* } */ return "}"; } return ""; }';
$gap = "  /* gap */ \xfe<validation> ";
$suffix = " \xff /*unterminated host comment";
$text = $prefix . 'fn(invoice) ' . $body . $gap . 'fn(value: string, options = {limit: 1}) { return value; }' . $suffix;
$source = new source_file('model.js', $text, flavor::js);
$first = $frontend->js_function_fragment($source, strlen($prefix));
$second = $frontend->js_function_fragment($source, $first->byte_end() + strlen($gap));
check($first->root() !== $second->root() && $first->body->root() === $first->root()
	&& $second->body->root() === $second->root(), 'Standalone fragments own distinct roots for the same host source');
check($first->parameters[0]->short_name === 'invoice' && $first->parameters[0]->source_text() === 'invoice'
	&& $first->body->source_text() === $body && $first->body->byte_start() === strpos($text, $body)
	&& substr($text, $first->byte_end(), strlen($gap)) === $gap, 'Embedded function preserves parameter, body and exact resume');
check($first->body->statements[0]->arms[0]->condition->left instanceof ast_field_expression,
	'JS member access sees the rule parameter as a local receiver');
check($second->parameters[0]->source_text() === 'value: string' && $second->body->source_text() === '{ return value; }'
	&& $second->parameters[1]->source_text() === 'options = {limit: 1}' && $first->source() === $second->source()
	&& substr($text, $second->byte_end()) === $suffix, 'Typed second rule and braced default share the source');
foreach (['fn(x) { if (x) { return true; }' => 'Expected }', 'rule(x) {}' => 'Expected fn',
	'fn(x) use (y) {}' => '{ before closure body'] as $invalid => $message) {
	$source = new source_file('invalid.js', $invalid, flavor::js);
	try {
		$frontend->js_function_fragment($source, 0);
		throw new RuntimeException('Expected fragment syntax rejection');
	} catch (diagnostic $error) {
		check($error->source === $source && str_contains($error->getMessage(), $message), 'Fragment source diagnostic');
	}
}
foreach (['fn(x) { return x !== ; }' => ';', "fn() { /* \xff */ }" => "\xff"] as $rule => $bad) {
	$source = new source_file('model.js', $prefix . $rule . $suffix, flavor::js);
	try {
		$frontend->js_function_fragment($source, strlen($prefix));
		throw new RuntimeException('Expected fragment diagnostic');
	} catch (diagnostic $error) {
		check($error->source === $source && $error->offset === strlen($prefix) + strpos($rule, $bad),
			'Fragment syntax and UTF-8 diagnostics point into the original host buffer');
	}
}
foreach (['', "\xff"] as $host_suffix) {
	$source = new source_file('model.js', 'fn(x)) {return x;}' . $host_suffix, flavor::js);
	try {
		$frontend->js_function_fragment($source, 0);
		throw new RuntimeException('Expected unmatched header parenthesis rejection');
	} catch (diagnostic $error) {
		check($error->source === $source && $error->offset === 5
			&& $error->getMessage() === 'model.js:1:6: Expected { before closure body',
			'Unmatched header parenthesis reports column 6 regardless of host suffix');
	}
}

$qualified = $frontend->parse(new source_file('selector', 'return Shop\Customer::{Address, Address.{City.Name},};', flavor::php));
$selector = $qualified->main()->body()->statements[0]->value;
check($selector instanceof \scpp\compiler\ast_field_selector && $selector->name === 'Shop\Customer', 'Qualified selector');
$occurrences = [];
foreach ($selector->fields as $occurrence) {
	$occurrences[] = [$qualified->tokens->text_at($occurrence->token), $occurrence->parent, $occurrence->explicit];
}
check($occurrences === [['Address', -1, true], ['Address', -1, false], ['City', 1, false], ['Name', 2, true]],
	'Selector retains explicit leaves, repeated prefixes and grouped path parents');
// Keep written operand order and sparse label positions in both call and constructor syntax.
foreach (['pick', 'new Packet'] as $target) {
	$file = $frontend->parse(new source_file('args', 'return ' . $target . '(11, data:22, right:33, ...$xs);', flavor::php));
	$call = $file->main()->body()->statements[0]->value;
	check(array_map(static fn($arg) => $arg->source_text(), $call->arguments) === ['11', '22', '33', '$xs'], 'Written argument order');
	check($call->named->labels === [1 => 'data', 2 => 'right'] && $call->unpacked, 'Label positions and trailing unpack');
}
foreach ([
	'f(a:1,2);' => 'args:1:7: Positional argument after named argument',
	'f(a:...$xs);' => 'args:1:5: An unpacked vector cannot have an argument label',
	'f(...$xs,2);' => 'args:1:9: Unpacked vector must be the final argument',
	'f(1,);' => 'args:1:5: Trailing argument comma is deferred',
] as $text => $expected) {
	try {
		$frontend->parse(new source_file('args', $text, flavor::php));
		throw new RuntimeException('Expected argument rejection for ' . $text);
	} catch (diagnostic $error) {
		check($error->getMessage() === $expected, $error->getMessage());
	}
}
echo "Parser checks passed\n";
