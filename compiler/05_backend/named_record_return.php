<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the owning local whose final direct return transfers its lifetime to the caller. */
function named_record_return(ast_function_body $body, bool $has_subobject_drops = false): ?ast_local_declaration
{
	$fn = $body->parent;
	if (!$fn instanceof ast_function_declaration || $fn->is_async || $fn->returns_reference) return null;
	$type = $fn->return_type_def();
	if (Resolved_Value::record_layout($type) !== $type
		|| (!$has_subobject_drops && $type->declaration->method('__destruct') === null)) return null;
	$local = $body->returned_local();
	return $local?->type_def() === $type ? $local : null;
}
