<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/numeric.php';

/** Scalar operands and direct calls evaluated in the current function. */
trait Scalar_Expressions
{
	use Lowered_Numeric;
	/** Carry the exact binary64 immediate in the IR's integer operand. */
	public static function float_bits(float $value): int
	{
		return unpack('q', pack('d', $value))[1];
	}

	/** A named scalar first borrowed here acquires one stable slot for all later uses. */
	private function reference(ast_expression $argument): scalar_place
	{
		if ($this->guarded_receivers && ($selected = $this->guarded_receivers[spl_object_id($argument)] ?? null) !== null) return $selected;
		if ($argument instanceof ast_index_expression && ($segment = $argument->receiver->type_def()) instanceof segment_type && ($segment->element instanceof record_type_definition || in_array($segment->element, [type_float64::instance(), type_bool::instance()], true)) && $segment->key === null) {
			$slot = $this->function->temporary_place(match ($segment->element) {
				type_bool::instance() => 'bool',
				type_float64::instance() => 'f64',
				default => $this->declarations->layout($segment->element, $this->function)->name,
			});
			$this->function->instructions[] = new lowered_segment_slot($this->reference($argument->receiver), $this->value($argument->index), $segment->read_only, $slot);
			return $slot;
		}
		if ($argument instanceof ast_index_expression && $argument->receiver->type_def() instanceof vector_type_definition
			&& $argument->receiver->type_def() !== type_vector_int64::instance()) return $this->sequence_source($argument);
		if ($argument instanceof ast_index_expression && self::record_hash($argument->receiver->type_def()) !== null) return $this->record_source($argument);
		if ($argument instanceof ast_field_expression && $argument->receiver->type_def() === type_segment_range::instance()) {
			return $this->function->field($this->range_place($argument->receiver), $argument->field);
		}
		if ($argument instanceof ast_this_expression) return $this->receiver ?? Scalar_Lowering::unsupported($argument);
		if ($argument instanceof ast_field_expression && $argument->receiver->member_borrow instanceof record_result_type_definition
			&& self::record_carrier($argument->receiver->type_def())) {
			return $this->function->field($this->record_result_receiver($argument->receiver), $argument->field);
		}
		if ($argument instanceof ast_field_expression && (($owner = Lowered_Declarations::owner($argument->receiver->type_def())) instanceof shared_record_type_definition || $owner instanceof unique_record_type_definition)) {
			$source = ($owner instanceof shared_record_type_definition && ($argument->receiver instanceof ast_nullsafe_member || $argument->receiver instanceof ast_new_expression
					|| $argument->receiver instanceof ast_object_access_expression
				|| $argument->receiver instanceof ast_ternary_expression
				|| ($argument->receiver instanceof ast_binary_expression && $argument->receiver->operator === binary_operator::coalesce)
					|| ($argument->receiver instanceof ast_call_expression && $argument->receiver->reference_origin() === null)))
				|| ($argument->receiver instanceof ast_index_expression && (self::owner_hash_kind($argument->receiver->receiver->type_def()) !== null
					|| self::owner_optional($argument->receiver->receiver->type_def()) !== null))
				? $this->owner_snapshot(builtin_drop::shared, $argument->receiver) : $this->reference($argument->receiver);
			$base = $this->function->require_owner($source, $this->declarations->layout($owner->payload, $this->function, true));
			return $this->function->field($base, $argument->field);
		}
		if ($argument instanceof ast_field_expression && $argument->receiver->type_def() instanceof record_type_definition) {
			$receiver = $argument->receiver;
			$base = $receiver instanceof ast_call_expression && $receiver->reference_origin() === null
				? $this->record_source($receiver) : $this->reference($receiver);
			return $this->function->field($base, $argument->field);
		}
		if ($argument instanceof ast_name_expression && ($global = $argument->declaration()) instanceof ast_global_declaration) {
			if ($argument instanceof ast_qualified_data) $this->discard_static_qualifier($argument->receiver);
			$name = 'g_' . Lowered_Declarations::symbol($global->name());
			return $this->function->globals[$name] ??= new scalar_place($name, Lowered_Declarations::storage($global)->type, global: true);
		}
		if ($argument instanceof ast_call_expression && $argument->reference_origin() !== null) {
			$result = $this->call($argument);
			if ($result instanceof scalar_place) return $result;
			Scalar_Lowering::unsupported($argument);
		}
		if (!$argument instanceof ast_name_expression || ($binding = $argument->local_binding()) === null) Scalar_Lowering::unsupported($argument);
		$id = spl_object_id($binding);
		$current = $this->aliases[$argument->name] ?? $this->locals[$id] ?? Scalar_Lowering::unsupported($argument);
		if ($current instanceof scalar_place) return $current;
		$place = $this->function->place();
		$this->function->store($place, $current);
		return $this->locals[$id] = $place;
	}

	/** Read the result as an i64, snapshotting borrowed storage at the read site. */
	private function value(ast_expression $value): int|string
	{
		if ($value->operand_conversion() & value_conversion::EXTRACT) {
			return $this->word_operand($value->operand_type(), $value, $value->operand_conversion());
		}
		if ($value instanceof ast_isset_expression && self::record_carrier($value->operand->type_def())) {
			return $this->function->load($this->optional_record_operand($value->operand)->present);
		}
		if ($value instanceof ast_name_expression && $value->payload_case !== null) {
			return $this->function->load($this->payload_enum_value($value->payload_case, null));
		}
		if ($value instanceof ast_key_comparison && $value->tests_key()) return $this->boxed_key_comparison($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& $value->left instanceof ast_index_expression && $value->left->coalescing_lookup !== null
			&& in_array($value->type_def(), [type_int64::instance(), type_uint8::instance(), type_bool::instance()], true)) return $this->coalesce_hash_word($value);
		if ($value instanceof ast_this_expression && $value->type_def() instanceof enum_type_definition) return $this->function->load($this->reference($value));
		if ($value instanceof ast_update_expression && $value->update::class === ast_update_statement::class) return $this->update_local($value->update);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& (self::carrier_name($value->left->type_def()) !== null || self::error_type($value->left->type_def()) === 'result_int64'
				|| ($value->type_def() === type_bool::instance() && self::native_scalar_result($value->left->type_def())))) return $this->coalesce_scalar($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::logical_xor) {
			$left = $this->truth_word($value->left);
			$right = $this->truth_word($value->right);
			return $this->function->define(scalar_opcode::bit_xor, [$left, $right]);
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::compare && $value->execution_type() === type_float64::instance()
			&& (($value->left_conversion | $value->right_conversion) & value_conversion::EXTRACT)) return $this->numeric_binary($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::compare
			&& $value->execution_type() === type_string::instance()) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->store($out, $this->compare_strings($value)));
			return $this->function->load($out);
		}
		if ($value instanceof ast_binary_expression && $value->type_def() === type_int64::instance()
			&& $value->execution_type() instanceof boxed_type_definition) {
			$out = $this->function->place();
			$this->boxed_operation($value, $out);
			return $this->function->load($out);
		}
		if ($value::class === ast_binary_expression::class && $value->execution_type() === type_int64::instance()
			&& $value->type_def() === type_int64::instance()
			&& (($value->left_conversion | $value->right_conversion) & value_conversion::EXTRACT)
			&& !$value->operator->lazy()) return $this->numeric_binary($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::compare
			&& ($value->left->type_def() === type_int64::instance() || self::word_scalar($value->left->type_def()))
			&& ($value->right->type_def() === type_int64::instance() || self::word_scalar($value->right->type_def()))) return $this->numeric_binary($value);
		if ($value instanceof ast_condition_assignment) {
			$type = $value->target->type_def();
			if ($type !== type_int64::instance() && !self::word_scalar($type)) Scalar_Lowering::unsupported($value);
			$next = $this->word_operand($type, $value->value, $value->conversion);
			$this->function->store($this->reference($value->target), $next);
			return $next;
		}
		if ($value instanceof ast_unary_expression && (self::narrow_integer($value->type_def()) || $value->type_def() === type_uint8::instance()) && $value->operand->type_def() === $value->type_def()) {
			return $this->narrow_unary($value);
		}
		if ($value instanceof ast_unary_expression && $value->type_def() === type_int64::instance()
			&& ($type = $value->operand->type_def()) instanceof carrier_type_definition && $type->payload_type === type_int64::instance()) {
			$payload = $this->word_operand(type_int64::instance(), $value->operand, value_conversion::EXTRACT | value_conversion::identity);
			return match ($value->operator) {
				unary_operator::positive => $payload,
				unary_operator::negative => $this->function->define(scalar_opcode::subtract, [0, $payload]),
				unary_operator::bit_not => $this->function->define(scalar_opcode::bit_xor, [$payload, -1]),
				default => Scalar_Lowering::unsupported($value),
			};
		}
		if ($value instanceof ast_unary_expression && $value->operator === unary_operator::bit_not
			&& $value->type_def() === type_int64::instance()) {
			$type = $value->operand->type_def();
			if ($type instanceof boxed_type_definition) return $this->boxed_complement($value->operand);
			if ($type === type_int64::instance()) return $this->function->define(scalar_opcode::bit_xor, [$this->value($value->operand), -1]);
		}
		if ($value instanceof ast_unary_expression && $value->type_def() === type_int64::instance() && $value->operand->type_def() === type_int64::instance()) {
			if ($value->operator === unary_operator::positive) return $this->value($value->operand);
			if ($value->operator === unary_operator::negative) return $this->function->define(scalar_opcode::subtract, [0, $this->value($value->operand)]);
		}
		if ($value::class === ast_binary_expression::class && $value->execution_type() === type_uint8::instance()
			&& $value->type_def() === type_uint8::instance()) return $this->numeric_binary($value);
		if ($value::class === ast_binary_expression::class && !$value->operator->lazy()
			&& (self::narrow_integer($value->left->type_def()) || self::narrow_integer($value->right->type_def())
				|| $value->left->type_def() === type_uint8::instance() || $value->right->type_def() === type_uint8::instance())
			&& (self::narrow_integer($value->execution_type()) || $value->execution_type() === type_int64::instance())
			&& (self::narrow_integer($value->type_def()) || $value->type_def() === type_int64::instance())) return $this->numeric_binary($value);
		if ($value instanceof ast_take_expression) return $this->take_scalar($value);
		if ($value instanceof ast_isset_expression && ($entry = $value->indexed_entry) !== null
			&& ($receiver = $entry->read_receiver_type()) instanceof boxed_type_definition) {
			return $this->boxed_entry_isset($entry, $receiver);
		}
		if ($value instanceof ast_isset_expression && ($entry = $value->indexed_entry) !== null && $entry->receiver->member_borrow !== null) {
			return $this->nullable_collection_entry_presence($entry);
		}
		if ($value instanceof ast_isset_expression && $value->indexed_entry !== null && $value->indexed_entry->receiver->type_def() instanceof hash_type_definition)
			return $this->hash_entry_presence($value->indexed_entry);
		if ($value instanceof ast_isset_expression && $value->operand->type_def() instanceof enum_type_definition) {
			$this->scoped(fn() => $this->value($value->operand));
			return 1;
		}
		if ($value instanceof ast_isset_expression && ($kind = self::owner_optional($value->operand->type_def())) !== null) {
			return $this->function->define(scalar_opcode::result_present, [$this->optional_operand($value->operand, $kind, value_conversion::identity)]);
		}
		if ($value instanceof ast_isset_expression && (self::text_result($type = $value->operand->type_def())
			|| self::nullable_native_vector($type) || self::nullable_hash($type)
			|| ($type instanceof carrier_type_definition && $type->family === 'result' && (self::native_handle($type->payload_type) || self::boxed_carrier($type))))) {
			return $this->native_carrier_presence($value->operand);
		}
		if ($value instanceof ast_isset_expression && $value->operand instanceof ast_index_expression
			&& $value->operand->type_def() instanceof owned_callable_type) {
			$entry = $value->operand;
			if ($entry->receiver->type_def() instanceof hash_type_definition) return $this->hash_entry_presence($entry);
			if ($entry->receiver->type_def() instanceof vector_type_definition) return $this->sequence_callable_presence($entry);
		}
		if ($value instanceof ast_isset_expression && $value->operand->type_def() instanceof owned_callable_type) {
			$out = $this->function->place();
			$this->scoped(function () use ($value, $out) {
				$slot = $value->operand instanceof ast_name_expression || $value->operand instanceof ast_field_expression
					? $this->reference($value->operand) : $this->owner_snapshot(builtin_drop::shared, $value->operand);
				$this->function->store($out, $this->function->define(scalar_opcode::owner_present, [$slot]));
			});
			return $this->function->load($out);
		}
		if ($value instanceof ast_isset_expression && self::error_type($value->operand->type_def()) === 'result_int64')
			return $this->observe_result($value->operand, scalar_opcode::result_present);
		if ($value instanceof ast_isset_expression && $value->operand->type_def() instanceof type_exception)
			return $this->observe_result($value->operand, scalar_opcode::error_present, 'exception');
		if ($value instanceof ast_isset_expression && (self::nullable_handle($value->operand->type_def())
			|| self::native_structured_scalar_result($value->operand->type_def()) || $value->operand->type_def() instanceof type_result_vector_string)) {
			return $this->function->define(scalar_opcode::result_present, [$this->runtime_carrier_operand($value->operand)]);
		}
		if ($value instanceof ast_isset_expression && ($value->operand->type_def() instanceof type_nullable_string || self::opaque_falseable($value->operand->type_def()) || $value->operand->type_def() instanceof type_nullable_json_parse_error)) {
			return $this->function->define(scalar_opcode::result_present, [$this->reference($value->operand)]);
		}
		if ($value instanceof ast_isset_expression && self::carrier_name($value->operand->type_def()) !== null) return $this->carrier_presence($this->carrier_operand($value->operand), true);
		if (self::extracted_cast($value) && (self::word_scalar($value->type_def()) || $value->type_def() === type_int64::instance())) return $this->converted_carrier_word($value);
		if (self::carrier_name($value->type_def()) !== null) return $this->function->load($this->carrier_operand($value));
		if ($value instanceof ast_cast_expression && $value->type_def() === type_int64::instance() && $value->operand->type_def() === type_bool::instance()) return $this->value($value->operand);
		if ($value instanceof ast_object_access_expression && $value->test) {
			$result = $this->function->place();
			$this->scoped(fn() => $this->object_access($value, $this->owner_snapshot(builtin_drop::shared, $value->operand), $result));
			return $this->function->load($result);
		}
		if ($value instanceof ast_index_expression && $value->receiver->member_borrow !== null) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->nullable_collection_read($value, $out));
			return $this->function->load($out);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof constant_table_type) {
			$out = $this->function->place();
			$this->function->instructions[] = $this->constant_table_read($this->constant_table_source($value->receiver), $this->value($value->index), $out);
			return $this->function->load($out);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof vector_type_definition
			&& self::sequence_word_kind($value->type_def()) !== null) return $this->function->load($this->sequence_source($value));
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof type_vector_bool_t) return $this->native_scalar_vector_read($value);
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof hash_type_definition) return $this->hash_read($value);
		if ($value instanceof ast_await_expression) {
			if ($value->suspends !== $this->function->signature->async) Scalar_Lowering::unsupported($value);
			return $this->call($value->operand);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof fixed_array_type && $value->type_def() === type_uint8::instance()) {
			$result = $this->function->place();
			$this->scoped(fn() => $this->function->store($result, $this->function->define(scalar_opcode::byte_load, [$this->fixed_source($value)])));
			return $this->function->load($result);
		}
		if ($value instanceof ast_index_expression && ($value->receiver->type_def() === type_string::instance()
			|| ($value->extract_receiver && self::string_result_carrier($value->receiver->type_def())))) return $this->string_byte($value);
		if ($value instanceof ast_name_expression && self::narrow_integer($value->type_def()) && ($binding = $value->local_binding()) !== null) {
			$local = $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($value);
			return $local instanceof scalar_place ? $this->function->load($local) : $local;
		}
		if ($value instanceof ast_call_expression) {
			$enum = $value->arguments[0] ?? null;
			if ($value->runtime_binding()?->name() === 'enum_value' && $enum !== null && $enum->type_def() instanceof enum_type_definition
				&& $value->function_def() === $enum->type_def()->helper_function(dependency_use::enum_value)) return $this->value($enum);
			if (self::narrow_integer($value->type_def()) && $value->has_direct_signature()) return $this->call($value);
		}
		if ($value instanceof ast_cast_expression) {
			if ($value->type_def() === type_bool::instance() && ($value->operand->type_def() === type_int64::instance() || self::word_scalar($value->operand->type_def()))) {
				return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
			}
			if ($value->type_def() === type_bool::instance() && self::box_kind($value->operand->type_def()) !== null && $value->conversion() === value_conversion::unbox_explicit) {
				$out = $this->function->place();
				$this->scoped(function () use ($value, $out) {
					$type = $value->operand->type_def();
					$read = type_bool::instance()->lower_cpp_conversion($value->conversion(), 'input', source_type: $type);
					$recipe = new cpp_inline_adapter('boxed_to_bool', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_bool::instance(), "return $read;", false, headers: $type->cpp_headers());
					$slot = $this->box_operand($value->operand);
					$this->numeric_recipe($recipe, [new lowered_runtime_argument($slot->type, $slot)], $out);
				});
				return $this->function->load($out);
			}
			if ($value->type_def() === type_int64::instance() && in_array($value->conversion() & value_conversion::OPERATION_MASK, [value_conversion::decimal_text, value_conversion::decimal_literal], true))
				return $this->decimal_integer($value->operand, $value->conversion());
			if ($value->type_def() === type_null::instance() && $value->conversion() === value_conversion::identity) return $this->value($value->operand);
			if ($value->conversion() === value_conversion::identity && $value->type_def() === type_int64::instance()
				&& $value->operand->type_def() === $value->type_def()) return $this->value($value->operand);
			if ($value->type_def() === type_int64::instance() && $value->operand->type_def() === type_float64::instance()) {
				return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
			}
			if (self::narrow_integer($value->type_def())) return $this->narrow_operand($value->type_def(), $value->operand, $value->conversion());
			if ($value->type_def() === type_int64::instance() && self::narrow_integer($value->operand->type_def()) && in_array($value->conversion(), [value_conversion::integer_widen, value_conversion::integer_proven], true)) return $this->value($value->operand);
			if ($value->type_def() === type_int64::instance() && self::box_kind($value->operand->type_def()) !== null) return $this->box_to_integer($value->operand);
			if ($value->type_def() === type_uint8::instance()) return $this->word_operand(type_uint8::instance(), $value->operand, $value->conversion());
			if ($value->type_def() === type_int64::instance() && $value->operand->type_def() === type_uint8::instance()
				&& in_array($value->conversion(), [value_conversion::integer_proven, value_conversion::integer_widen], true)) return $this->value($value->operand);
		}
		if ($value instanceof ast_keyword_expression && $value->word === 'null') return 0;
		if ($value instanceof ast_keyword_expression && in_array($value->word, ['true', 'false'], true)) return (int)($value->word === 'true');
		if ($value instanceof ast_comparison_chain) return $this->truth_word($value);
		if ($value instanceof ast_match_expression || $value instanceof ast_ternary_expression || $value instanceof ast_not_expression
			|| ($value instanceof ast_binary_expression && ($value->operator->lazy() || self::predicate($value->operator) !== null))) {
			$type = $value->type_def();
			if (!Lowered_Declarations::integer($type) && !self::narrow_integer($type) && $type !== type_bool::instance() && !$type instanceof record_type_definition) Scalar_Lowering::unsupported($value);
			return $this->selection($value);
		}
		if ($value->type_def() === type_segment_range::instance()) return $this->function->load($this->range_place($value));
		if (Lowered_Declarations::managed_record($value->type_def())) Scalar_Lowering::unsupported($value);
		if (($value instanceof ast_keyed_collection_expression || $value instanceof ast_collection_expression || $value instanceof ast_struct_default)
			&& $value->type_def() instanceof record_type_definition) {
			$place = $this->function->place($this->declarations->layout($value->type_def(), $this->function)->name);
			$this->initialize_record($place, $value);
			return $this->function->load($place);
		}
		if ($value instanceof ast_call_expression && $value->type_def() instanceof record_type_definition) {
			$result = $this->call($value);
			return $result instanceof scalar_place ? $this->function->load($result) : $result;
		}
		if ($value instanceof ast_field_expression && self::published_field($value) && in_array($value->type_def(), [type_int64::instance(), type_bool::instance()], true)) {
			$place = $this->function->place();
			$this->function->instructions[] = $this->native_field($value, $place);
			return $this->function->load($place);
		}
		if ($value instanceof ast_field_expression && $value->receiver instanceof ast_call_expression
			&& $value->receiver->reference_origin() === null && ($owner = $value->receiver->type_def()) instanceof shared_record_type_definition
			&& in_array($value->type_def(), [type_int64::instance(), type_bool::instance()], true)) {
			// Only the scalar escapes the read. Release the returned owner before the next argument or callee.
			$result = $this->function->place();
			$this->scoped(function () use ($value, $owner, $result) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $value->receiver);
				$payload = $this->function->require_owner($selected, $this->declarations->layout($owner->payload, $this->function, true));
				$this->function->store($result, $this->function->load($this->function->field($payload, $value->field)));
			});
			return $this->function->load($result);
		}
		if ($value instanceof ast_new_expression && $value->type_def() instanceof record_type_definition
			&& $value->type_def()->declaration->is_restricted_union) {
			return $this->function->load($this->record_source($value));
		}
		if ($value->type_def() instanceof record_type_definition || $value instanceof ast_field_expression) {
			return $this->function->load($this->reference($value));
		}
		if (!($value instanceof ast_name_expression && self::narrow_integer($value->type_def()) && $value->declaration() instanceof ast_constant_declaration)
			&& !$value->type_def() instanceof type_uint64 && !Lowered_Declarations::integer($value->type_def()) && !in_array($value->type_def(), [type_null::instance(), type_bool::instance(), type_uint8::instance()], true)) Scalar_Lowering::unsupported($value);
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof segment_type) {
			if ($value->type_def() === type_bool::instance()) return $this->function->load($this->reference($value));
			return $this->function->define(scalar_opcode::segment_read, [$this->reference($value->receiver), $this->value($value->index)]);
		}
		if ($value::class === ast_index_expression::class || $value instanceof ast_destructure_read) {
			if ($value->receiver->type_def() === type_vector_int64::instance() && !$value->receiver instanceof ast_name_expression) {
				$out = $this->function->place();
				$this->scoped(function () use ($value, $out) {
					$slot = $this->scalar_collection_operand($value->receiver);
					$this->function->store($out, $this->function->define(scalar_opcode::vector_at, [$slot, $this->value($value->index)]));
				});
				return $this->function->load($out);
			}
			$slot = $this->pack($value->receiver);
			return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_at : scalar_opcode::pack_at, [$slot, $this->value($value->index)]);
		}
		if ($value instanceof ast_integer_expression) return $value->integer();
		if ($value instanceof ast_name_expression && ($binding = $value->local_binding()) !== null) {
			$local = $this->aliases[$value->name] ?? $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($value);
			return $local instanceof scalar_place ? $this->function->load($local) : $local;
		}

		if ($value instanceof ast_name_expression) {
			$decl = $value->declaration();
			if ($decl instanceof ast_global_declaration) return $this->function->load($this->reference($value));
			if ($decl instanceof ast_enum_case || $decl instanceof ast_constant_declaration) {
				if ($value instanceof ast_qualified_data) $this->discard_static_qualifier($value->receiver);
				$key = $decl instanceof ast_enum_case ? 'case:' . $decl->parent->name() . '::' . $decl->short_name : $decl->symbol_key();
				return $this->function->constants[$key] = $this->declarations->constants[$key]->value;
			}
			if ($decl instanceof runtime_integer_constant) return $this->function->constants[$decl->symbol_key()] = $decl->value;
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::bit_or && $value->type_def() === type_int64::instance()
			&& ($value->left_conversion | $value->right_conversion) === value_conversion::identity) {
			return $this->function->define(scalar_opcode::bit_or, [$this->value($value->left), $this->value($value->right)]);
		}
		if ($value instanceof ast_binary_expression && in_array($value->operator, [binary_operator::add, binary_operator::subtract, binary_operator::multiply], true)
			&& ($value->left_conversion | $value->right_conversion) === value_conversion::identity) {
			$op = match ($value->operator) {
				binary_operator::add => scalar_opcode::add,
				binary_operator::subtract => scalar_opcode::subtract,
				binary_operator::multiply => scalar_opcode::multiply,
			};
			return $this->function->define($op, [$this->value($value->left), $this->value($value->right)]);
		}
		if ($value::class === ast_binary_expression::class && $value->execution_type() === type_int64::instance()
			&& $value->type_def() === type_int64::instance() && $value->left->type_def() === type_int64::instance()
			&& $value->right->type_def() === type_int64::instance() && !$value->operator->lazy()) return $this->numeric_binary($value);
		if ($value instanceof ast_call_expression) {
			$result = $this->call($value);
			return $result instanceof scalar_place ? $this->function->load($result) : $result;
		}
		Scalar_Lowering::unsupported($value);
	}

}
