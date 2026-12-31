<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

function check_expression_fact(bool $valid, string $message): void
{
	if (!$valid) throw new \RuntimeException($message);
}

$target = new entry_target(31);
$file = new source_file('facts', '$x int = 1; $y int = $x; $p int = ++$x; $q int = $x++; return 0;', flavor::php);
$entry = (new Source_Frontend())->prepare($file, $target);
for ($pass = 0; $pass < 2; ++$pass) {
	[$initial, $copy, $prefix, $postfix] = $entry->body()->statements;
	$literal = $initial->initializer;
	$read = $copy->initializer;
	check_expression_fact($literal->is_effect_free_literal() && $literal->constant_known(), 'Safe literal');
	check_expression_fact($read->constant_known() && !$read->is_effect_free_literal(), 'Constant read is no literal proof');
	check_expression_fact($read->access->can_borrow(false) && $read->access->can_replace(), 'Mutable slot');
	check_expression_fact($prefix->initializer->access->can_replace() && !$prefix->initializer->access->can_borrow(true), 'Prefix destination');
	check_expression_fact(!$postfix->initializer->access->can_replace(), 'Postfix snapshot');
	Function_Preparation::reset_body($entry->body());
	check_expression_fact($read->access === expression_access::detached && !$prefix->initializer->access->can_replace(), 'Stale access');
	if (!$pass) $entry = (new Preparation())->prepare($entry->file, $target);
}
check_expression_fact(expression_access::readonly_slot->can_borrow(true)
	&& !expression_access::readonly_slot->can_borrow(false) && !expression_access::readonly_slot->can_replace(), 'Readonly slot');

$key = new ast_name_expression('key', 1, 2);
$hash = new ast_key_hash(0, 3, $key);
$initial->settle_type(type_registry::integer(), null);
$reset = new \ReflectionMethod(Function_Preparation::class, 'expression');
for ($pass = 0; $pass < 2; ++$pass) {
	$key->settle_local($initial);
	$hash->settle_hash();
	$reset->invoke(null, $hash);
	check_expression_fact($key->access === expression_access::detached, 'Stale key hash operand');
}
foreach ([type_void::instance(), type_never::instance()] as $type) {
	$probe = new ast_keyword_expression('probe', 0, 1);
	$probe->settle_keyword($type);
	check_expression_fact($probe->completion() === ($type === type_void::instance()
		? return_behavior::no_value : return_behavior::no_continuation), 'Void versus never');
	try {
		$probe->select_access(expression_access::replaceable);
		throw new \RuntimeException('Granted a destination without a result');
	} catch (\LogicException) {
	}
}
