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
		$integer_result = Lowered_Declarations::integer_word_storage($result);
		$text_storage = Lowered_Declarations::owned_text_storage($result);
		$string_result = $text_storage !== null;
		$void = !$fn->is_implicit_entry && ($result === type_void::instance() || $result instanceof type_never);
		$optional_record = $result instanceof nullable_record_type_definition || $result instanceof record_result_type_definition;
		if ($optional_record && ($fn->returns_reference || $fn->is_async || $fn->has_receiver() || $fn->is_static)) self::unsupported($fn);
		$owner_hash = $fn->returns_reference ? null : (Scalar_Function_Lowering::application_hash_result($result)
			?? (!$fn->is_async ? lowered_weak_hash::from_type($result)?->drop() : null));
		$record_hash = !$fn->returns_reference ? Scalar_Function_Lowering::record_hash($result) : null;
		$record_table = $record_hash === null ? null : lowered_record_table::from($result);
		$task_carrier = $fn->is_async && $result instanceof carrier_type_definition && ($result instanceof type_nullable_string || Scalar_Function_Lowering::native_payload_carrier($result) || Scalar_Function_Lowering::error_type($result) === 'result_int64');
		$native_value_result = !$fn->returns_reference && (Scalar_Function_Lowering::native_scalar_result($result)
			|| ($result instanceof type_result_vector_string && !$fn->is_async)
			|| Scalar_Function_Lowering::boxed_carrier($result) || ($task_carrier && Scalar_Function_Lowering::native_payload_carrier($result))
			|| (!$fn->is_async && ($result instanceof text_builder_type || Scalar_Function_Lowering::stored_native_handle($result)
				|| Scalar_Function_Lowering::native_nullable_handle_signature($result)
				|| Scalar_Function_Lowering::nullable_native_vector($result) || Scalar_Function_Lowering::nullable_hash($result))));
		$native_result = $native_value_result || !$fn->returns_reference && ($task_carrier || Scalar_Function_Lowering::string_result_carrier($result));
		$vector_result = Lowered_Declarations::native_vector_storage($result);
		$sequence_result = !$fn->returns_reference && $result instanceof vector_type_definition
			&& !Scalar_Function_Lowering::published_text_collection($result)
			&& Scalar_Function_Lowering::sequence_result_element($result->element_type, !$fn->is_async);
		$scalar_result = (!$fn->returns_reference && Scalar_Function_Lowering::word_scalar($result)) || $result === type_null::instance();
		if ($fn->is_async) {
			$native_result_type = $void || $scalar_result || $record_table !== null || ($sequence_result && Lowered_Declarations::sequence_handle($result->element_type) === null) || Lowered_Declarations::integer($result)
				|| $task_carrier || Scalar_Function_Lowering::carrier_name($result) !== null
				|| $string_result || $result === type_vector_int64::instance()
				|| Scalar_Function_Lowering::native_integer_hash($result) === builtin_drop::hash_int64
				|| $result instanceof weak_record_type_definition
				|| ($result instanceof shared_record_type_definition && !$result->payload->exception_descendant())
				|| Scalar_Function_Lowering::box_kind($result) !== null || Lowered_Declarations::native_member_record($result) || (Lowered_Declarations::nested_drop_value($result) && $result->declaration->method('__destruct') === null);
			if ($fn->has_receiver() || $fn->returns_reference || !$native_result_type) self::unsupported($fn);
		}
		$cursor_result = $result instanceof generator_type_definition;
		if (!$optional_record && !$cursor_result && !$void && !$fn->is_implicit_entry && ($fn->returns_reference || $fn->is_async || Scalar_Function_Lowering::owner_optional($result) === null) && !Scalar_Function_Lowering::string_hash($result) && Scalar_Function_Lowering::word_hash_storage($result) === null && Scalar_Function_Lowering::box_kind($result) === null && !($result instanceof type_nullable_string && !$fn->returns_reference) && !$native_result && !$scalar_result && $record_hash === null && $owner_hash === null && $vector_result === null && !$sequence_result && !Lowered_Declarations::integer($fn->return_type_def()) && !$string_result && $integer_result === null && $result !== type_segment_range::instance() && !$result instanceof record_type_definition && !$result instanceof record_handle_definition && Scalar_Function_Lowering::error_type($result) === null && Scalar_Function_Lowering::carrier_name($result) === null && !$result instanceof owned_callable_type) self::unsupported($fn);
		$inputs = [];
		$parameter_types = $owner_payloads = $callbacks = $native_headers = [];
		$defaults = $default_symbols = [];
		if ($fn->returns_reference && Scalar_Function_Lowering::box_kind($result) !== null) self::unsupported($fn);
		if ($native_result || $result instanceof type_nullable_string || Scalar_Function_Lowering::string_hash($result) || Scalar_Function_Lowering::box_kind($result) !== null || Scalar_Function_Lowering::word_hash_storage($result) !== null) $native_headers = Scalar_Function_Lowering::native_storage_type($result)->cpp_headers();
		foreach ($fn->parameters as $i => $p) {
			$integer_input = Lowered_Declarations::integer_word_storage($p->type_def());
			if ($p->type_def() instanceof generator_type_definition) {
				$parameter_types[$i] = 'cursor_frame';
				$inputs[] = 'place';
				continue;
			}
			$default = $p->effective_default();
			if ($default instanceof ast_collection_expression && (!$default->elements || $p->type_def() === type_vector_int64::instance())
				&& ($p->type_def() instanceof vector_type_definition || $p->type_def() instanceof hash_type_definition)) $defaults[$i] = null;
			if ($p->type_def() instanceof callback_view_type) {
				$parameter_types[$i] = 'callback_view';
				$inputs[] = 'view';
				continue;
			}
			$type = $p->type_def();
			if ($type instanceof nullable_record_type_definition || $type instanceof record_result_type_definition) {
				if ($p->mode !== passing_mode::value || $fn->is_async || $fn->has_receiver() || $fn->is_static) self::unsupported($p);
				if ($default !== null) {
					if (!$type instanceof nullable_record_type_definition || $p->default_conversion() !== value_conversion::empty_carrier) self::unsupported($p);
					$defaults[$i] = null;
				}
				$parameter_types[$i] = Lowered_Declarations::optional_record_name($type);
				$inputs[] = 'snapshot';
				continue;
			}
			if (!$p->type_reference instanceof ast_variadic_type_reference
				&& ($borrow = Lowered_Declarations::collection_borrow($p->type_def(), $p->mode)) !== null) {
				[$parameter_types[$i], $mode] = $borrow;
				$inputs[] = $mode;
				if ($p->type_def() instanceof hash_type_definition) array_push($native_headers, ...$p->type_def()->cpp_headers());
				continue;
			}
			if (($optional = Scalar_Function_Lowering::owner_optional($p->type_def())) !== null || Scalar_Function_Lowering::nullable_native_vector($p->type_def()) || Scalar_Function_Lowering::native_nullable_handle_signature($p->type_def()) || Scalar_Function_Lowering::nullable_hash($p->type_def()) || $p->type_def() instanceof type_nullable_string || Scalar_Function_Lowering::string_hash($p->type_def())) {
				if ($p->effective_default() !== null && $p->default_conversion() === value_conversion::empty_carrier) $defaults[$i] = null;
				$parameter_types[$i] = $optional ?? Scalar_Function_Lowering::native_value_name($p->type_def());
				$inputs[] = match ($p->mode) {
						passing_mode::value => 'snapshot',
						passing_mode::reference => 'place',
						passing_mode::readonly_reference => 'view',
					};
				if ($optional === null) $native_headers = array_merge($native_headers, Scalar_Function_Lowering::native_storage_type($p->type_def())->cpp_headers());
				continue;
			}
			if (($box = Scalar_Function_Lowering::box_kind($p->type_def()) ?? Scalar_Function_Lowering::word_hash_storage($p->type_def())) !== null) {
				// The caller materializes the prepared default in boxed storage.
				if ($default !== null && $p->default_conversion() === value_conversion::box_scalar) $defaults[$i] = null;
				$parameter_types[$i] = $box->value;
				$inputs[] = match ($p->mode) {
					passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view'
				};
				$native_headers = array_merge($native_headers, $p->type_def()->cpp_headers());
				continue;
			}
			if (Scalar_Function_Lowering::published_text_collection($type = $p->type_def()) || Scalar_Function_Lowering::stored_native_handle($type)
				|| Scalar_Function_Lowering::native_scalar_result($type)) {
				$parameter_types[$i] = Scalar_Function_Lowering::native_value_name($type);
				$inputs[] = match ($p->mode) {
					passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view',
				};
				array_push($native_headers, ...$type->cpp_headers());
				continue;
			}
			$input = $p->type_def();
			if (!$p->type_reference instanceof ast_variadic_type_reference) {
				$collection = $input instanceof vector_type_definition && (Scalar_Function_Lowering::sequence_word_kind($input->element_type) !== null || Scalar_Function_Lowering::nested_sequence($input) || Lowered_Declarations::sequence_handle($input->element_type) !== null || Lowered_Declarations::vector_value_record($input->element_type)
					|| Scalar_Function_Lowering::native_integer_hash($input->element_type) === builtin_drop::hash_string
					|| Scalar_Function_Lowering::owner_hash_kind($input->element_type) === builtin_drop::hash_callable
					|| Lowered_Declarations::scalar_value_record($input->element_type, element_drop: !$fn->is_async)
					|| (!$fn->is_async && $input->element_type instanceof record_type_definition && lowered_stored_value::from($input->element_type) !== null)
					|| ($p->mode !== passing_mode::value && $input->element_type instanceof record_type_definition && $input->element_type->declaration->kind === record_kind::structure && Lowered_Declarations::word_and_string_fields($input->element_type)))
				? 'sequence' : (Scalar_Function_Lowering::application_hash_field($input) ?? lowered_record_table::from($input)?->name ?? Scalar_Function_Lowering::record_hash($input)?->value);
				if ($collection !== null) {
					$inputs[] = match ($p->mode) {
						passing_mode::value => 'snapshot', passing_mode::reference => 'place', passing_mode::readonly_reference => 'view'
					};
					$parameter_types[$i] = $collection;
					continue;
				}
			}
			$default = $p->effective_default();
			$parameter_text = Lowered_Declarations::owned_text_storage($p->type_def());
			if ($default instanceof ast_string_expression && $parameter_text !== null && $p->default_conversion() === value_conversion::identity) {
				$defaults[$i] = $default->bytes();
			} elseif ($default !== null && $p->default_conversion() === value_conversion::empty_owner
				&& Lowered_Declarations::owner($p->type_def()) instanceof shared_record_type_definition) {
				$defaults[$i] = null;
			} elseif ($default !== null && $p->default_conversion() === value_conversion::empty_carrier && Scalar_Function_Lowering::carrier_name($p->type_def()) !== null) {
				$defaults[$i] = null;
			} elseif ($default !== null && Scalar_Function_Lowering::carrier_name($p->type_def()) !== null && ($p->default_conversion() & value_conversion::WRAP)) {
				$value = $p->type_def()->payload_type->evaluate_constant($p->default_conversion() & ~value_conversion::WRAP, $default);
				if (!$value instanceof constant_evaluation) $defaults[$i] = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (int)$value;
			} elseif ($default !== null && (Scalar_Function_Lowering::word_scalar($p->type_def()) || $integer_input === 'i64' || $p->type_def() === type_null::instance())) {
				$value = $p->type_def()->evaluate_constant($p->default_conversion(), $default);
				if (!$value instanceof constant_evaluation) $defaults[$i] = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (int)$value;
			}
			if ($p->default_value instanceof ast_name_expression && ($case = $p->default_value->declaration()) instanceof ast_enum_case
				&& ($p->default_conversion() & ~value_conversion::WRAP) === value_conversion::identity) {
				$defaults[$i] = lowered_constant::enum_case($case)->value;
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
			if (!$p->type_reference instanceof ast_variadic_type_reference
				&& ($vector = Lowered_Declarations::native_vector_storage($input)) !== null) {
				$parameter_types[$i] = $vector;
				$inputs[] = 'snapshot';
				continue;
			}
			if (!$p->type_reference instanceof ast_variadic_type_reference && !$fn->is_async && !$fn->has_receiver()
				&& (Scalar_Function_Lowering::text_result($p->type_def()) || Scalar_Function_Lowering::boxed_carrier($p->type_def()) || (Scalar_Function_Lowering::native_handle($p->type_def())
					&& ($p->mode === passing_mode::value || $p->type_def() instanceof text_builder_type)))) {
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
			elseif ($integer_input === 'u64') $parameter_types[$i] = $integer_input;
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
			elseif ($parameter_text !== null) $parameter_types[$i] = $parameter_text;
			elseif (($carrier = Scalar_Function_Lowering::carrier_name($p->type_def())) !== null) $parameter_types[$i] = $carrier;
			elseif ($p->type_def() === type_float64::instance() && $p->mode !== passing_mode::value) $parameter_types[$i] = 'f64';
			elseif ($integer_input === null && !Scalar_Function_Lowering::word_scalar($p->type_def()) && $p->type_def() !== type_null::instance() && !Lowered_Declarations::integer($p->type_def())) self::unsupported($p);
			$inputs[] = match ($p->mode) {
				passing_mode::value => 'value',
				passing_mode::reference => 'place',
				passing_mode::readonly_reference => 'view',
			};
		}
		if ($fn->has_receiver() && $fn->parent instanceof ast_enum_declaration) $inputs[] = 'view';
		elseif ($fn->has_receiver()) {
			if ($fn->takes_receiver_control()) {
				$owner_payloads[count($inputs)] = $fn->parent->name();
				$parameter_types[count($inputs)] = 'shared';
				$inputs[] = 'view';
			}
			$parameter_types[count($inputs)] = $fn->parent->definition->exception_descendant() ? 'exception' : 'r_' . Lowered_Declarations::symbol($fn->parent->name());
			$inputs[] = 'place';
		}
		$output = match (true) {
			$cursor_result => 'cursor_frame',
			$optional_record => Lowered_Declarations::optional_record_name($result),
			Scalar_Function_Lowering::owner_optional($result) !== null => Scalar_Function_Lowering::owner_optional($result),
			Scalar_Function_Lowering::error_type($result) !== null => Scalar_Function_Lowering::error_type($result),
			$integer_result !== null => $integer_result,
			$result === type_segment_range::instance() => 'ir_segment_range',
			$result instanceof record_type_definition => 'r_' . Lowered_Declarations::symbol($result->name),
			$result instanceof shared_record_type_definition, $result instanceof owned_callable_type => 'shared',
			$result instanceof weak_record_type_definition => 'weak',
			$result instanceof unique_record_type_definition => 'unique',
			Scalar_Function_Lowering::string_hash($result) => Scalar_Function_Lowering::native_value_name($result),
			$owner_hash !== null => $owner_hash->value,
			$record_hash !== null => $record_table?->name ?? $record_hash->value,
			$sequence_result => 'sequence',
			$vector_result !== null => $vector_result,
			$native_result => substr(ltrim($result->cpp_type(), ':'), strlen('scpp::')),
			$result instanceof type_nullable_string => 'nullable_string',
			$text_storage !== null => $text_storage,
			default => Scalar_Function_Lowering::word_hash_storage($result)?->value ?? Scalar_Function_Lowering::box_kind($result)?->value ?? Scalar_Function_Lowering::error_type($result) ?? Scalar_Function_Lowering::carrier_name($result) ?? 'i64',
		};
		$name = $fn->name();
		$called = $fn->instance?->called->declaration();
		if ($called !== null && $called !== $fn->parent) $name = $called->name() . '::' . $name;
		$record_result = $optional_record || $cursor_result || (!$fn->returns_reference && Lowered_Declarations::managed_record($result));
		return new scalar_signature($fn->is_implicit_entry ? '@entry' : Lowered_Declarations::symbol($name), $inputs, $fn->reference_return_origin, $void, $parameter_types,
			$output, $defaults, $fn->variadic_slot(), $owner_payloads, $result instanceof record_handle_definition && $output !== 'exception' ? $result->payload->name : ($result instanceof owned_callable_type ? $result->name : null), $fn->is_async, $callbacks, array_unique($native_headers), $record_result, $default_symbols, $sequence_result ? (Lowered_Declarations::sequence_handle($result->element_type)?->value ?? (Scalar_Function_Lowering::sequence_word_kind($result->element_type) ?? Scalar_Function_Lowering::sequence_collection_element($result->element_type) ?? 'r_' . Lowered_Declarations::symbol($result->element_type->name))) : null, $record_table, $task_carrier,
			noreturn: $result instanceof type_never, static_method: $fn->is_static, native_result_storage: $native_value_result ? $result : null);
	}

}
