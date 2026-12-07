<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/publication.php';

/** Consume exact prepared scalar facts. Unsupported source has no fallback to another emitter. */
final class Scalar_Lowering
{
	public static function unsupported(ast_node $node): never
	{
		throw new diagnostic($node->source(), $node->byte_start(), 'Unsupported scalar lowering: ' . $node::class);
	}

	/** Translate a prepared free-function signature, including the returned borrow origin. */
	public static function signature(ast_function_declaration $fn): scalar_signature
	{
		$void = !$fn->is_implicit_entry && $fn->return_type_def() === type_void::instance();
		if ($fn->is_async || (!$void && !$fn->is_implicit_entry && !Lowered_Declarations::integer($fn->return_type_def()) && !($fn->return_type_def() instanceof record_type_definition))) self::unsupported($fn);
		$inputs = [];
		$records = [];
		$defaults = [];
		foreach ($fn->parameters as $i => $p) {
			if ($p->default_value instanceof ast_integer_expression && $p->default_conversion() === value_conversion::identity) $defaults[$i] = $p->default_value->integer();
			if ($p->type_reference instanceof ast_variadic_type_reference && $p->type_def() === type_vector_int64::instance()) {
				$inputs[] = 'pack';
				continue;
			}
			if ($p->type_def() instanceof record_type_definition) $records[count($inputs)] = 'r_' . Lowered_Declarations::symbol($p->type_def()->name);
			elseif (!Lowered_Declarations::integer($p->type_def())) self::unsupported($p);
			$inputs[] = match ($p->mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		return new scalar_signature($fn->is_implicit_entry ? '@entry' : Lowered_Declarations::symbol($fn->name()), $inputs, $fn->reference_return_origin, $void, $records,
			$fn->return_type_def() instanceof record_type_definition ? 'r_' . Lowered_Declarations::symbol($fn->return_type_def()->name) : 'i64', $defaults, $fn->variadic_slot());
	}

}
