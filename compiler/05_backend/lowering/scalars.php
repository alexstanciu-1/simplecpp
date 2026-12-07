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
		$result = Lowered_Declarations::owner($fn->return_type_def()) ?? $fn->return_type_def();
		$void = !$fn->is_implicit_entry && $fn->return_type_def() === type_void::instance();
		if (($fn->is_async && ($result !== type_int64::instance() || $fn->has_receiver())) || (!$void && !$fn->is_implicit_entry && !Lowered_Declarations::integer($fn->return_type_def()) && $fn->return_type_def() !== type_string::instance() && !$result instanceof record_type_definition && !$result instanceof record_handle_definition && Scalar_Function_Lowering::error_type($result) === null && Scalar_Function_Lowering::carrier_name($result) === null && !$result instanceof owned_callable_type)) self::unsupported($fn);
		$inputs = [];
		$parameter_types = $owner_payloads = $callbacks = [];
		$defaults = [];
		foreach ($fn->parameters as $i => $p) {
			if ($p->default_value instanceof ast_integer_expression && $p->default_conversion() === value_conversion::identity) $defaults[$i] = $p->default_value->integer();
			if ($p->type_reference instanceof ast_variadic_type_reference && $p->type_def() === type_vector_int64::instance()) {
				$inputs[] = 'pack';
				continue;
			}
			if (($error_type = Scalar_Function_Lowering::error_type($p->type_def())) !== null) $parameter_types[$i] = $error_type;
			elseif ($p->type_def() instanceof callback_type_definition) {
				if ($p->mode !== passing_mode::value) self::unsupported($p);
				$callbacks[$i] = Lowered_Callables::signature($p->type_def(), $p);
			} elseif ($p->type_def() instanceof owned_callable_type) {
				$parameter_types[$i] = 'shared';
				$owner_payloads[$i] = $p->type_def()->name;
			} elseif ($p->type_def() instanceof record_type_definition) $parameter_types[count($inputs)] = 'r_' . Lowered_Declarations::symbol($p->type_def()->name);
			elseif (($owner = Lowered_Declarations::owner($p->type_def())) !== null) {
				$parameter_types[$i] = $owner instanceof unique_record_type_definition ? 'unique' : ($owner instanceof weak_record_type_definition ? 'weak' : 'shared');
				$owner_payloads[$i] = $owner->payload->declaration->name();
			} elseif ($p->type_def() === type_vector_int64::instance() && $p->mode !== passing_mode::value) $parameter_types[$i] = 'vector';
			elseif ($p->type_def() === type_string::instance()) $parameter_types[$i] = 'string';
			elseif (($carrier = Scalar_Function_Lowering::carrier_name($p->type_def())) !== null) $parameter_types[$i] = $carrier;
			elseif ($p->type_def() !== type_bool::instance() && !Lowered_Declarations::integer($p->type_def())) self::unsupported($p);
			$inputs[] = match ($p->mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		if ($fn->has_receiver()) {
			$parameter_types[count($inputs)] = 'r_' . Lowered_Declarations::symbol($fn->parent->name());
			$inputs[] = 'place';
		}
		$output = match (true) {
			Scalar_Function_Lowering::error_type($result) !== null => Scalar_Function_Lowering::error_type($result),
			$result instanceof record_type_definition => 'r_' . Lowered_Declarations::symbol($result->name),
			$result instanceof shared_record_type_definition, $result instanceof owned_callable_type => 'shared',
			$result instanceof weak_record_type_definition => 'weak',
			$result instanceof unique_record_type_definition => 'unique',
			$result === type_string::instance() => 'string',
			default => Scalar_Function_Lowering::error_type($result) ?? Scalar_Function_Lowering::carrier_name($result) ?? 'i64',
		};
		return new scalar_signature($fn->is_implicit_entry ? '@entry' : Lowered_Declarations::symbol($fn->name()), $inputs, $fn->reference_return_origin, $void, $parameter_types,
			$output, $defaults, $fn->variadic_slot(), $owner_payloads, $result instanceof record_handle_definition && $output !== 'exception' ? $result->payload->name : ($result instanceof owned_callable_type ? $result->name : null), $fn->is_async, $callbacks);
	}

}
