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
		$record_hash = !$fn->returns_reference ? Scalar_Function_Lowering::record_hash($result) : null;
		$vector_result = !$fn->returns_reference && in_array($result, [type_vector_int64::instance(), type_vector_string::instance()], true);
		$scalar_result = (!$fn->returns_reference && Scalar_Function_Lowering::word_scalar($result)) || $result === type_null::instance();
		if (($fn->is_async && (($result !== type_int64::instance() && $result !== type_string::instance()) || $fn->has_receiver())) || (!$void && !$fn->is_implicit_entry && !Scalar_Function_Lowering::string_hash($result) && Scalar_Function_Lowering::native_integer_hash($result) === null && Scalar_Function_Lowering::box_kind($result) === null && !($result instanceof type_nullable_string && !$fn->returns_reference) && !$scalar_result && $record_hash === null && !$vector_result && !Lowered_Declarations::integer($fn->return_type_def()) && $fn->return_type_def() !== type_string::instance() && !$result instanceof type_uint64 && $result !== type_segment_range::instance() && !$result instanceof record_type_definition && !$result instanceof record_handle_definition && Scalar_Function_Lowering::error_type($result) === null && Scalar_Function_Lowering::carrier_name($result) === null && !$result instanceof owned_callable_type)) self::unsupported($fn);
		$inputs = [];
		$parameter_types = $owner_payloads = $callbacks = $native_headers = [];
		$defaults = $default_symbols = [];
		if ($fn->returns_reference && Scalar_Function_Lowering::box_kind($result) !== null) self::unsupported($fn);
		if ($result instanceof type_nullable_string || Scalar_Function_Lowering::string_hash($result) || Scalar_Function_Lowering::box_kind($result) !== null || Scalar_Function_Lowering::native_integer_hash($result) !== null) $native_headers = $result->cpp_headers();
		foreach ($fn->parameters as $i => $p) {
			if ($p->type_def() instanceof callback_view_type) {
				$parameter_types[$i] = 'callback_view';
				$inputs[] = 'view';
				continue;
			}
			if ($p->type_def() instanceof type_nullable_string || Scalar_Function_Lowering::string_hash($p->type_def())) {
				$parameter_types[$i] = substr(ltrim($p->type_def()->cpp_type(), ':'), strlen('scpp::'));
				$inputs[] = match ($p->mode) { passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view' };
				$native_headers = array_merge($native_headers, $p->type_def()->cpp_headers());
				continue;
			}
			if (($box = Scalar_Function_Lowering::box_kind($p->type_def()) ?? Scalar_Function_Lowering::native_integer_hash($p->type_def())) !== null) {
				$parameter_types[$i] = $box->value;
				$inputs[] = match ($p->mode) { passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view' };
				$native_headers = array_merge($native_headers, $p->type_def()->cpp_headers());
				continue;
			}
			$default = $p->default_value;
			if ($default instanceof ast_string_expression && $p->type_def() === type_string::instance() && $p->default_conversion() === value_conversion::identity) {
				$defaults[$i] = $default->bytes();
			} elseif ($default !== null && Scalar_Function_Lowering::carrier_name($p->type_def()) !== null && ($p->default_conversion() & value_conversion::WRAP)) {
				$value = $p->type_def()->payload_type->evaluate_constant($p->default_conversion() & ~value_conversion::WRAP, $default);
				if (!$value instanceof constant_evaluation) $defaults[$i] = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (int)$value;
			} elseif ($default !== null && (Scalar_Function_Lowering::word_scalar($p->type_def()) || in_array($p->type_def(), [type_int64::instance(), type_null::instance()], true))) {
				$value = $p->type_def()->evaluate_constant($p->default_conversion(), $default);
				if (!$value instanceof constant_evaluation) $defaults[$i] = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (int)$value;
			}
			if ($p->default_value instanceof ast_name_expression && ($case = $p->default_value->declaration()) instanceof ast_enum_case
				&& $p->default_conversion() === value_conversion::identity) {
				$defaults[$i] = $case->initializer instanceof ast_integer_expression ? $case->initializer->integer()
					: array_search($case->short_name, array_keys($case->parent->cases), true);
				$default_symbols[$i] = 'case:' . $case->parent->name() . '::' . $case->short_name;
			}
			if ($p->type_reference instanceof ast_variadic_type_reference && $p->type_def() === type_vector_int64::instance()) {
				$inputs[] = 'pack';
				continue;
			}
			if ($p->mode === passing_mode::value && Lowered_Declarations::managed_record($p->type_def())) {
				$inputs[] = 'snapshot';
				$parameter_types[$i] = 'r_' . Lowered_Declarations::symbol($p->type_def()->name);
				continue;
			}
			if (!$p->type_reference instanceof ast_variadic_type_reference && in_array($p->type_def(), [type_vector_int64::instance(), type_vector_string::instance()], true)) {
				$parameter_types[$i] = $p->type_def() === type_vector_int64::instance() ? 'vector' : 'vector_string';
				$inputs[] = match ($p->mode) {
					passing_mode::value => 'snapshot',
					passing_mode::reference => 'place',
					passing_mode::readonly_reference => 'view',
				};
				continue;
			}
			if ((Scalar_Function_Lowering::native_handle($p->type_def()) || Scalar_Function_Lowering::text_result($p->type_def())) && !$p->type_reference instanceof ast_variadic_type_reference && ($p->mode === passing_mode::value || $p->type_def() instanceof text_builder_type) && !$fn->is_async && !$fn->has_receiver()) {
				$inputs[] = match ($p->mode) {
					passing_mode::value => 'snapshot',
					passing_mode::reference => 'place',
					passing_mode::readonly_reference => 'view',
				};
				$parameter_types[$i] = substr(ltrim($p->type_def()->cpp_type(), ':'), strlen('scpp::'));
				$native_headers = array_merge($native_headers, $p->type_def()->cpp_headers());
				continue;
			}
			if ($p->type_def() instanceof segment_type && Scalar_Function_Lowering::supports_segment($p->type_def())) $parameter_types[$i] = 'segment';
			elseif ($p->type_def() instanceof fixed_array_type && $p->mode !== passing_mode::value) $parameter_types[$i] = 'bytes_' . $p->type_def()->bytes;
			elseif ($p->type_def() instanceof type_uint64) $parameter_types[$i] = 'u64';
			elseif ($p->type_def() === type_segment_range::instance()) $parameter_types[$i] = 'ir_segment_range';
			elseif (($error_type = Scalar_Function_Lowering::error_type($p->type_def())) !== null) $parameter_types[$i] = $error_type;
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
			}
			elseif ($p->type_def() === type_string::instance()) $parameter_types[$i] = 'string';
			elseif (($carrier = Scalar_Function_Lowering::carrier_name($p->type_def())) !== null) $parameter_types[$i] = $carrier;
			elseif ($p->type_def() === type_float64::instance() && $p->mode !== passing_mode::value) $parameter_types[$i] = 'f64';
			elseif (!Scalar_Function_Lowering::word_scalar($p->type_def()) && $p->type_def() !== type_null::instance() && !Lowered_Declarations::integer($p->type_def())) self::unsupported($p);
			$inputs[] = match ($p->mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		if ($fn->has_receiver() && $fn->parent instanceof ast_enum_declaration) $inputs[] = 'view';
		elseif ($fn->has_receiver()) {
			$parameter_types[count($inputs)] = 'r_' . Lowered_Declarations::symbol($fn->parent->name());
			$inputs[] = 'place';
		}
		$output = match (true) {
			Scalar_Function_Lowering::error_type($result) !== null => Scalar_Function_Lowering::error_type($result),
			$result instanceof type_uint64 => 'u64',
			$result === type_segment_range::instance() => 'ir_segment_range',
			$result instanceof record_type_definition => 'r_' . Lowered_Declarations::symbol($result->name),
			$result instanceof shared_record_type_definition, $result instanceof owned_callable_type => 'shared',
			$result instanceof weak_record_type_definition => 'weak',
			$result instanceof unique_record_type_definition => 'unique',
			Scalar_Function_Lowering::string_hash($result) => substr(ltrim($result->cpp_type(), ':'), strlen('scpp::')),
			$record_hash !== null => $record_hash->value,
			$vector_result => $result === type_vector_int64::instance() ? 'vector' : 'vector_string',
			$result instanceof type_nullable_string => 'nullable_string',
			$result === type_string::instance() => 'string',
			default => Scalar_Function_Lowering::native_integer_hash($result)?->value ?? Scalar_Function_Lowering::box_kind($result)?->value ?? Scalar_Function_Lowering::error_type($result) ?? Scalar_Function_Lowering::carrier_name($result) ?? 'i64',
		};
		return new scalar_signature($fn->is_implicit_entry ? '@entry' : Lowered_Declarations::symbol($fn->name()), $inputs, $fn->reference_return_origin, $void, $parameter_types,
			$output, $defaults, $fn->variadic_slot(), $owner_payloads, $result instanceof record_handle_definition && $output !== 'exception' ? $result->payload->name : ($result instanceof owned_callable_type ? $result->name : null), $fn->is_async, $callbacks, array_unique($native_headers), !$fn->returns_reference && Lowered_Declarations::managed_record($result), $default_symbols);
	}

}
