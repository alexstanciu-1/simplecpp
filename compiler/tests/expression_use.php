<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

function check_use(bool $valid, string $message): void
{
	if (!$valid) throw new \RuntimeException($message);
}

function prepare_use(string $body): prepared_entry
{
	$source = <<<'SCPP'
		function ping(): void { echo "P"; }
		function val(): int { return 7; }
		function sink(int $i): int { return $i; }
		function edit(int &$i): void { $i++; }
		SCPP;
	return (new Source_Frontend())->prepare(new source_file('uses', $source . "\n" . $body, flavor::php), new entry_target(31));
}

/** Check the intended semantic failure after successful parsing. */
function reject_use(string $body, string $message): void
{
	try {
		prepare_use($body);
	} catch (diagnostic|diagnostic_group $error) {
		check_use(str_contains(strtolower($error->getMessage()), $message), "$body produced " . $error->getMessage());
		return;
	}
	throw new \RuntimeException("Accepted $body");
}

$entry = prepare_use(<<<'SCPP'
	class Values { public const int NUMBER = 3; }
	function make(): Values { echo "M"; return new Values(); }
	42;
	make()::NUMBER;
	false && val();
	true || val();
	return 0;
	SCPP);
[$literal, $qualified, $and, $or] = $entry->body()->statements;
check_use($literal->value->constant() === 42 && $literal->value->is_effect_free_literal(), 'Discarded literal');
$constant = $qualified->value;
check_use($constant instanceof ast_qualified_data && $constant->type_def() === $literal->value->type_def() && !$constant->is_effect_free_literal()
	&& $constant->receiver->completion() === return_behavior::value, 'Known result with an evaluated receiver');
foreach ([$and, $or] as $discard) {
	$logical = $discard->value;
	check_use($logical instanceof ast_binary_expression && $logical->operator->lazy() && $logical->left->constant_known()
		&& $logical->right->completion() === return_behavior::value, 'Lazy operands still require conditions');
}

$entry = prepare_use(<<<'SCPP'
	true ? ping() : val();
	false ? val() : ping();
	true ? ping() : ping();
	false ?: ping();
	true ? "text" : 42;
	match (1) { 1 => ping(), default => false ? val() : ping() };
	for (1 + 2; ping(), false; true ? ping() : val()) {}
	return 0;
	SCPP);
[$left, $right, $both, $short, $different, $match, $loop] = $entry->body()->statements;
foreach ([$left, $right, $both, $short, $different, $match] as $discard) {
	check_use($discard instanceof ast_discard_statement && $discard->value->access === expression_access::detached
		&& $discard->value->completion() === return_behavior::no_value,
		'Discard requires no common slot');
}
check_use($left->value->when_true->completion() === return_behavior::no_value
	&& $left->value->when_false->completion() === return_behavior::value, 'Void and value alternatives');
check_use($right->value->when_false->completion() === return_behavior::no_value
	&& $short->value->when_false->completion() === return_behavior::no_value, 'Void fallback');
check_use($different->value->when_true->type_def() !== $different->value->when_false->type_def(), 'Unrelated discarded values');
check_use($match->value->arms[0]->result->completion() === return_behavior::no_value
	&& $match->value->arms[1]->result->when_true->completion() === return_behavior::value, 'Nested discard through match');
check_use($loop->conditions[0]->completion() === return_behavior::no_value && $loop->conditions[1]->constant() === false
	&& $loop->updates[0]->value->when_true->completion() === return_behavior::no_value, 'Loop actions and non-final conditions discard');

$entry = prepare_use(<<<'SCPP'
	true ? throw new Exception("stop") : ping();
	match (1) { 1 => ping(), default => throw new Exception("stop") };
	$x int = match (1) { 1 => throw new Exception("stop"), default => val() };
	return true ? val() : throw new Exception("stop");
	SCPP);
[$ternary, $match, $local, $return] = $entry->body()->statements;
foreach ([$ternary->value->when_true, $match->value->arms[1]->result, $local->initializer->arms[0]->result, $return->value->when_false] as $throw) {
	check_use($throw->completion() === return_behavior::no_continuation && $throw->access === expression_access::detached,
		'Throw contributes no value or slot');
}
check_use($local->initializer->type_def() === $return->value->type_def() && $return->value->completion() === return_behavior::value,
	'Only returning alternatives supply the required value');

$visits = $entry->body()->expression_visits;
Function_Preparation::reset_body($entry->body());
check_use($ternary->value->when_true->conversion === null && $local->initializer->arms[0]->result->conversion === null,
	'Throw conversion survived reset');
$again = (new Preparation())->prepare($entry->file, $entry->target);
check_use($again->body()->expression_visits === $visits && $ternary->value->when_true->completion() === return_behavior::no_continuation
	&& $match->value->completion() === return_behavior::no_value && $local->initializer->completion() === return_behavior::value,
	'Repeated preparation changed selection facts');

foreach ([
	'true ? throw new Exception("left") : throw new Exception("right");',
	'match (1) { 1 => throw new Exception("first"), default => throw new Exception("other") };',
] as $selection) {
	$entry = prepare_use($selection);
	check_use($entry->body()->statements[0]->value->completion() === return_behavior::no_continuation, 'No returning path');
	reject_use($selection . ' return 0;', 'unconditional control transfer');
}

foreach ([
	'$x int = ping(); return 0;', '$x int = 0; $x = ping(); return 0;', 'return ping();', 'sink(ping()); return 0;',
	'edit(ping()); return 0;', 'return (int)ping();', 'return 1 + ping();', 'if (ping()) {} return 0;',
	'return true ? 1 : ping();', 'if (true ? false : ping()) {} return 0;', 'return match (1) { 1 => 42, default => ping() };',
	'false && ping(); return 0;', 'true || ping(); return 0;', 'for (; true, ping(); ) {} return 0;',
] as $body) reject_use($body, 'void');
reject_use('true ? val() : $missing; return 0;', 'missing');
reject_use('false && $missing; return 0;', 'missing');
reject_use('match (1) { 1 => ping(), default => throw 7 }; return 0;', 'exception');

$entry = prepare_use(<<<'SCPP'
	function stop():never { throw new Exception("stop"); }
	function quit(bool $flag):int { return $flag ? stop() : throw new Exception("other"); }
	function either(bool $flag):void { return $flag ? ping() : match (1) { 1 => ping(), default => stop() }; }
	function stopped():int { for (stop(); false; ) {} }
	function tested():int { if (stop()) {} }
	$optional ?int = null;
	$optional ?? ping();
	[ val(), val() ];
	$items vector<int> = [2];
	for ($items[0] = 2; $items[0], $items[0] > 0; $items[0] -= 1) {}
	$x = 1;
	$x ? $x = 0 : $x = 2;
	$x + $x++;
	if (true ? "0" : 42) {}
	if (match (1) { 1 => 42, default => "0" }) {}
	if ($optional ?? "0") {}
	return true ? 0 : stop();
	SCPP);
[, $fallback, $literal, , $header, , $assignment, $sum, $ternary, $match, $coalesce, $return] = $entry->body()->statements;
check_use($fallback->value->completion() === return_behavior::no_value
	&& $fallback->value->right->completion() === return_behavior::no_value, 'Discarded coalescing allows a void fallback');
check_use($literal->value instanceof ast_collection_expression && count($literal->value->elements) === 2, 'A discarded list is not destructuring');
check_use($header->initializers[0] instanceof ast_index_assignment && $header->updates[0] instanceof ast_index_compound,
	'Direct stores in loop actions');
check_use($assignment->value->when_true instanceof ast_condition_assignment && $sum->value->right instanceof ast_update_expression,
	'An assignment or update inside an expression stays with its operand');
$selections = [$ternary->arms[0]->condition, $match->arms[0]->condition, $coalesce->arms[0]->condition];
foreach ($selections as $selection) check_use($selection->condition_only, 'Selected alternatives supply their own truth conversion');
check_use(!$return->value->condition_only && $return->value->when_false->completion() === return_behavior::no_continuation,
	'A never call contributes no value to a returning selection');
Function_Preparation::reset_body($entry->body());
foreach ($selections as $selection) check_use(!$selection->condition_only, 'Condition selection survived reset');
(new Preparation())->prepare($entry->file, $entry->target);
foreach ($selections as $selection) check_use($selection->condition_only, 'Condition selection missing after reprepare');
reject_use('function bad():void { return true ? ping() : 1; } return 0;', 'void function cannot return a value');
reject_use('function bad():void { return match (1) { 1 => ping(), default => 2 }; } return 0;', 'void function cannot return a value');
reject_use('$x ?int = null; if ($x ?? ping()) {} return 0;', 'void call');
reject_use('$x ?int = null; $y = $x ?? "0"; return 0;', 'coalescing fallback requires');
reject_use('function stop():never { throw new Exception("stop"); } for (; stop(), false;) {} return 0;', 'unconditional control transfer');

$entry = prepare_use(<<<'SCPP'
	$x = 1;
	$y = 2;
	$items vector<int> = true ? [val()] : [2];
	edit($x ?: $y);
	(true ? $x : $items[0]) += val();
	return $x;
	SCPP);
[, , $items, $edit, $update, $return] = $entry->body()->statements;
$borrow = $edit->value->arguments[0];
$target = $update->value->target;
$visits = $entry->body()->expression_visits;
foreach ([false, true] as $repeat) {
	if ($repeat) {
		Function_Preparation::reset_body($entry->body());
		check_use($borrow->access === expression_access::detached && !$target->when_false->access->can_replace(),
			'Selected storage permissions survived reset');
		$entry = (new Preparation())->prepare($entry->file, $entry->target);
	}
	check_use($items->initializer->when_true->type_def() === $items->type_def()
		&& $items->initializer->when_false->type_def() === $items->type_def(), 'Both literals need the construction context');
	check_use($borrow->condition->access->can_borrow(false) && $borrow->when_false->access->can_borrow(false)
		&& $borrow->access->can_borrow(false) && !$borrow->condition_only, 'Elvis must lend the tested slot on success');
	check_use($target->when_true->access->can_borrow(false) && $target->when_false->access->can_replace()
		&& !$target->when_false->access->can_borrow(false), 'Mixed destinations keep distinct storage permissions');
	check_use($return->value->type_def() === $borrow->condition->type_def() && $entry->body()->expression_visits === $visits,
		'Repeated preparation changed the read type or visit count');
}
// The selected word slot supports a scoped reference even though it cannot lend an unrestricted address.
prepare_use('$x = 1; $items vector<int> = [2]; edit(true ? $x : $items[0]);');
reject_use('$x = 1; $items hash<int,string> = ["k"=>2]; edit(true ? $x : $items["k"]);', 'reference argument requires');
reject_use('$x = 1; (true ? $x : val()) = 3;', 'writable destination');

foreach (expression_use::cases() as $use) {
	$request = match ($use) {
		expression_use::value, expression_use::condition => expression_request::read_value,
		expression_use::readonly_reference, expression_use::mutable_reference => expression_request::borrow_value,
		expression_use::replacement, expression_use::update => expression_request::select_destination,
		expression_use::construction => expression_request::construct_value,
		expression_use::discard, expression_use::void_return => expression_request::discard_expression,
	};
	check_use($use->request() === $request, "Unexpected request for $use->name");
	check_use($use->joins_values() === in_array($use, [expression_use::value, expression_use::construction], true),
		"Common arm type for $use->name");
	check_use($use->allows_void() === ($request === expression_request::discard_expression), "Void permission for $use->name");
	check_use($use->selects_destination() === ($request === expression_request::select_destination), "Destination for $use->name");
	check_use($use->selects_slot() === in_array($request, [expression_request::borrow_value, expression_request::select_destination], true),
		"Slot selection for $use->name");
}
