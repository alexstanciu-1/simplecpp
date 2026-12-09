<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the owning local whose final direct return transfers its lifetime to the caller. */
function named_record_return(ast_function_body $body, bool $has_subobject_drops = false): ?ast_local_declaration
{
	$fn = $body->parent;
	if (!$fn instanceof ast_function_declaration || $fn->is_async || $fn->returns_reference) return null;
	$type = $fn->return_type_def();
	if (!$type instanceof record_type_definition || $type->declaration->kind !== record_kind::structure
		|| (!$has_subobject_drops && $type->declaration->method('__destruct') === null)) return null;
	$last = $body->statements[array_key_last($body->statements)] ?? null;
	if (!$last instanceof ast_return_statement || !$last->value instanceof ast_name_expression
		|| $last->conversion() !== value_conversion::identity) return null;
	$local = $last->value->local_binding();
	return $local !== null && $local::class === ast_local_declaration::class && $local->type_def() === $type
		&& in_array($local, $body->statements, true) ? $local : null;
}
