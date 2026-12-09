<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Literal initialization cannot observe a sibling when the prepared scalar conversion cannot fail. */
function inert_literal_argument(ast_expression $argument, type_definition $type, int $conversion): bool
{
	// An owning conversion can allocate, and a lambda can snapshot a sibling's mutable storage.
	if ($type instanceof owned_callable_type) return false;
	return $argument instanceof ast_callable_reference || $argument instanceof ast_lambda_expression || (($argument instanceof ast_integer_expression || $argument instanceof ast_float_expression
		|| $argument instanceof ast_keyword_expression) && inert_scalar_conversion($type, $conversion));
}

/** Only plain, nonthrowing scalar conversions can move across an old-value read. */
function inert_scalar_conversion(type_definition $type, int $conversion): bool
{
	if (!$type->cpp_trivial_value()) return false;
	return match ($conversion) {
		value_conversion::identity, value_conversion::boolean_integer, value_conversion::integer_boolean,
		value_conversion::integer_widen, value_conversion::integer_proven, value_conversion::numeric_floating,
		value_conversion::floating_boolean, value_conversion::floating_integer_proven => true,
		default => false,
	};
}
