<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../host/syntax.php';

function check_parsed(bool $valid, string $message): void
{
	if (!$valid) throw new \RuntimeException($message);
}

/** Check both the written range and the owner chain down to each indexed operand. */
function check_index_update(ast_node $owner, ast_node $node, string $text): void
{
	check_parsed($node->parent === $owner && $node->source_text() === $text, "Update range or owner for $text");
	if ($node instanceof ast_discard_statement) {
		$owner = $node;
		$node = $node->value;
	}
	if ($node instanceof ast_update_expression) {
		check_parsed($node->parent === $owner && $node->source_text() === $text, "Update expression for $text");
		$owner = $node;
		$node = $node->update;
	}
	check_parsed($node instanceof ast_index_update && $node->parent === $owner && $node->source_text() === $text, "Update for $text");
	$operator = str_contains($text, '++') ? update_operator::increment : update_operator::decrement;
	$postfix = str_ends_with($text, '++') || str_ends_with($text, '--');
	check_parsed($node->operator === $operator && $node->postfix === $postfix, "Update direction for $text");
	$target = $node->target;
	check_parsed($target->parent === $node && $target->receiver->parent === $target && $target->index->parent === $target,
		"Index parents for $text");
	check_parsed($target->source_text() === ($postfix ? substr($text, 0, -2) : substr($text, 2)), "Index range for $text");
}

$frontend = new Source_Frontend();
foreach ([[flavor::php, '$t int', '$a'], [flavor::cpp, 'int t', 'a'], [flavor::js, 'let t: int', 'a']] as [$flavor, $decl, $a]) {
	$source = <<<SOURCE
		$decl = ++{$a}[0] + {$a}[key()]-- * 3;
		use_it(--{$a}[1], {$a}[2]++);
		for (++{$a}[0]; {$a}[1]++ < 3; --{$a}[2], {$a}[3]++) {}
		SOURCE;
	$file = $frontend->parse(new source_file('updates', $source, $flavor));
	$body = $file->main()->body();
	[$local, $call, $loop] = $body->statements;
	check_parsed($local instanceof ast_local_declaration && $local->parent === $body, 'Declaration lost to expression parsing');
	$sum = $local->initializer;
	check_parsed($sum instanceof ast_binary_expression && $sum->operator === binary_operator::add && $sum->parent === $local,
		'Initializer addition');
	$product = $sum->right;
	check_parsed($product instanceof ast_binary_expression && $product->operator === binary_operator::multiply && $product->parent === $sum,
		'Multiplication precedence');
	check_index_update($sum, $sum->left, "++{$a}[0]");
	check_index_update($product, $product->left, "{$a}[key()]--");
	$invoke = $call->value;
	check_parsed($invoke instanceof ast_call_expression && $invoke->parent === $call && count($invoke->arguments) === 2, 'Call arguments');
	check_index_update($invoke, $invoke->arguments[0], "--{$a}[1]");
	check_index_update($invoke, $invoke->arguments[1], "{$a}[2]++");
	check_parsed($loop instanceof ast_for_statement && count($loop->updates) === 2, 'For header separators');
	check_index_update($loop, $loop->initializers[0], "++{$a}[0]");
	$test = $loop->conditions[0];
	check_parsed($test instanceof ast_binary_expression && $test->operator === binary_operator::less && $test->parent === $loop,
		'For condition precedence');
	check_index_update($test, $test->left, "{$a}[1]++");
	check_index_update($loop, $loop->updates[0], "--{$a}[2]");
	check_index_update($loop, $loop->updates[1], "{$a}[3]++");
}

foreach (flavor::cases() as $flavor) {
	$text = $flavor === flavor::python ? "42\n1 + 2 * 3\n" : '42; 1 + 2 * 3;';
	$file = $frontend->parse(new source_file('discard', $text, $flavor));
	$body = $file->main()->body();
	check_parsed(count($body->statements) === 2, 'Discard boundaries');
	foreach ($body->statements as $i => $statement) {
		check_parsed($statement instanceof ast_discard_statement && $statement->parent === $body && $statement->value->parent === $statement,
			'Discard parents');
		check_parsed($statement->value->source_text() === ['42', '1 + 2 * 3'][$i], 'Discard expression range');
	}
}

$file = $frontend->parse(new source_file('actions', 'for (1 + 2; 7, true; $a[0]++ + 3) {}', flavor::php));
$loop = $file->main()->body()->statements[0];
check_parsed($loop instanceof ast_for_statement && count($loop->conditions) === 2 && $loop->conditions[0]->parent === $loop,
	'For condition list');
foreach ([$loop->initializers[0], $loop->updates[0]] as $action) {
	check_parsed($action instanceof ast_discard_statement && $action->parent === $loop && $action->value instanceof ast_binary_expression
		&& $action->value->parent === $action && $action->value->operator === binary_operator::add, 'Discarded for action');
}
$sum = $loop->updates[0]->value;
check_index_update($sum, $sum->left, '$a[0]++');

$file = $frontend->parse(new source_file('assignment', 'return $x = $a[0] = 9 + 1;', flavor::php));
$return = $file->main()->body()->statements[0];
$outer = $return->value;
check_parsed($outer instanceof ast_condition_assignment && $outer->parent === $return && $outer->operator === null
	&& $outer->target->parent === $outer && $outer->target->source_text() === '$x', 'Outer assignment');
$inner = $outer->value;
check_parsed($inner instanceof ast_condition_assignment && $inner->parent === $outer && $inner->target instanceof ast_index_expression
	&& $inner->target->parent === $inner && $inner->source_text() === '$a[0] = 9 + 1', 'Right-associative assignment');
check_parsed($inner->value instanceof ast_binary_expression && $inner->value->parent === $inner
	&& $inner->value->operator === binary_operator::add, 'Assignment precedence');

$file = $frontend->parse(new source_file('grouping', 'return ($x += $a[0]++) * 2;', flavor::php));
$product = $file->main()->body()->statements[0]->value;
check_parsed($product instanceof ast_binary_expression && $product->operator === binary_operator::multiply, 'Grouped compound assignment');
$write = $product->left;
check_parsed($write instanceof ast_condition_assignment && $write->operator === binary_operator::add && $write->parent === $product,
	'Compound assignment operator');
check_index_update($write, $write->value, '$a[0]++');

$source = 'return f(++$a[0], $a[1]--, ($a[2] ??= 7)++, $x = $a[3] += 4);';
$file = $frontend->parse(new source_file('inspected', $source, flavor::php));
[$prefix, $postfix, $conditional, $assignment] = Syntax_Inspection::file($file)['statements'][0]['value']['arguments'];
check_parsed($prefix['kind'] === 'prefix_update' && $prefix['target']['kind'] === 'index' && !array_key_exists('fallback', $prefix),
	'Inspection of prefix indexed update');
check_parsed($postfix['kind'] === 'postfix_update' && $postfix['operator'] === 'decrement' && !array_key_exists('fallback', $postfix),
	'Inspection of postfix indexed update');
check_parsed($conditional['kind'] === 'postfix_update' && $conditional['fallback']['spelling'] === '7', 'Conditional update fallback');
check_parsed($assignment['target'] === 'x' && $assignment['value']['operator'] === 'add'
	&& $assignment['value']['target']['index']['spelling'] === '3', 'Inspection of composed assignment target');

$file = $frontend->parse(new source_file('selected', 'return f((true ? $x : $y)++, ++($x = 5), $y--);', flavor::php));
[$branch, $assigned, $local] = Syntax_Inspection::file($file)['statements'][0]['value']['arguments'];
check_parsed($branch['kind'] === 'postfix_update' && $branch['target']['kind'] === 'ternary'
	&& $branch['target']['when_false']['name']['text'] === 'y', 'Selected branch update target');
check_parsed($assigned['kind'] === 'prefix_update' && $assigned['target']['kind'] === 'condition_assignment'
	&& $assigned['target']['target'] === 'x', 'Continued assignment update target');
check_parsed($local['name']['text'] === 'y' && !isset($local['target']), 'Plain update keeps its local name');

foreach (['return ++;', 'return $a[0++;', 'f($a[0]++ ++$a[1]);', 'return $x = ;', '1 + ;', 'for (; true; ++$a[1],) {}'] as $source) {
	try {
		$frontend->parse(new source_file('malformed', $source, flavor::php));
	} catch (diagnostic|diagnostic_group) {
		continue;
	}
	throw new \RuntimeException("Accepted malformed expression in $source");
}
