<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] ?? dirname(__DIR__, 2)) . '/boot.php';

/** Compare generated promises with the actual concrete preparation entry points.
 * @param array<string,bool> $unproven Calculations missing a common guarantee.
 */
function verify_integer_guarantees(type_definition $type, array &$unproven): int
{
	$flags = Generic_Capabilities::closure(Generic_Capabilities::INTEGER);
	if (!type_registry::is_integer_provider($type) || Generic_Capabilities::missing($type, $flags, flavor::php) !== null) {
		throw new \RuntimeException("Missing provider for $type->name");
	}
	if (type_registry::INTEGER_CONDITION !== $type->supports_scalar_condition()) {
		throw new \RuntimeException("Condition mismatch for $type->name");
	}
	foreach (unary_operator::cases() as $op) {
		if (in_array($op, type_registry::INTEGER_UNARY, true) !== ($type->unary_result($op) === $type)) {
			throw new \RuntimeException("Unary mismatch for $type->name $op->name");
		}
	}
	foreach (update_operator::cases() as $op) {
		if (in_array($op, type_registry::INTEGER_UPDATES, true) !== $type->supports_update($op)) {
			throw new \RuntimeException("Update mismatch for $type->name $op->name");
		}
	}
	$word = type_registry::integer();
	$checked = 0;
	foreach ([[true, true], [true, false], [false, true]] as [$left_binder, $right_binder]) {
		$left = $left_binder ? $type : $word;
		$right = $right_binder ? $type : $word;
		foreach ([false, true] as $compound) foreach (binary_operator::cases() as $op) {
			$role = type_registry::integer_guarantee($op, $left_binder, $right_binder, $compound);
			$expected = match ($role) {
				'binder' => $type,
				'word' => $word,
				'boolean' => type_registry::boolean(),
				null => null,
			};
			$result = $left->calculation($op, $right, flavor::php, $compound, $execution, $lc, $rc, $write);
			$context = "$left->name $op->name $right->name" . ($compound ? ' compound' : '');
			if ($role === null) {
				// A concrete provider can supply extra operations. Every omitted guarantee
				// must have at least one provider that cannot supply that calculation.
				$key = (int)$left_binder . (int)$right_binder . (int)$compound . $op->name;
				$unproven[$key] = ($unproven[$key] ?? true) && $result !== null;
				continue;
			}
			if ($result !== $expected) throw new \RuntimeException("Result mismatch for $context, guarantee " . ($role ?? 'absent'));
			if ($compound && $write !== ($result === $left ? value_conversion::identity : value_conversion::integer_checked)) {
				throw new \RuntimeException("Write-back mismatch for $context");
			}
			++$checked;
		}
	}
	return $checked;
}

$total = 0;
$unproven = [];
foreach (['int', 'byte', 'int8', 'int16', 'uint16', 'int32', 'uint32'] as $name) {
	$total += verify_integer_guarantees(type_registry::resolve($name), $unproven);
}
if ($missing = array_filter($unproven)) throw new \RuntimeException('Unpublished calculations ' . implode(', ', array_keys($missing)));
foreach (['uint64', 'bool', 'string', 'float'] as $name) {
	$type = type_registry::resolve($name);
	if (type_registry::is_integer_provider($type) || Generic_Capabilities::missing($type, Generic_Capabilities::INTEGER, flavor::php) !== 'Integer') {
		throw new \RuntimeException("Unexpected Integer provider $name");
	}
}
echo "Verified $total Integer calculation results and all unary, update and condition guarantees\n";
