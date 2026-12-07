<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Scalar operands and direct calls evaluated in the current function. */
trait Scalar_Expressions
{
	/** A named scalar first borrowed here acquires one stable slot for all later uses. */
	private function reference(ast_expression $argument): scalar_place
	{
		if ($argument instanceof ast_index_expression && $argument->receiver->type_def() instanceof vector_type_definition
			&& $argument->receiver->type_def() !== type_vector_int64::instance()) return $this->sequence_source($argument);
		if ($argument instanceof ast_this_expression) return $this->receiver ?? Scalar_Lowering::unsupported($argument);
		if ($argument instanceof ast_qualified_data) Scalar_Lowering::unsupported($argument);
		if ($argument instanceof ast_field_expression && (($owner = $argument->receiver->type_def()) instanceof shared_record_type_definition || $owner instanceof unique_record_type_definition)) {
			$base = $this->function->require_owner($this->reference($argument->receiver), $this->declarations->layout($owner->payload, $this->function, true));
			return $this->function->field($base, $argument->field);
		}
		if ($argument instanceof ast_field_expression && $argument->receiver->type_def() instanceof record_type_definition) {
			return $this->function->field($this->reference($argument->receiver), $argument->field);
		}
		if ($argument instanceof ast_name_expression && ($global = $argument->declaration()) instanceof ast_global_declaration) {
			if ($global->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($argument);
			$name = 'g_' . Lowered_Declarations::symbol($global->name());
			return $this->function->globals[$name] ??= new scalar_place($name, global: true);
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
		if ($value instanceof ast_take_expression) return $this->take_scalar($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce && self::carrier_name($value->left->type_def()) !== null) return $this->coalesce_scalar($value);
		if ($value instanceof ast_isset_expression && self::carrier_name($value->operand->type_def()) !== null) return $this->function->load($this->function->field($this->carrier_operand($value->operand), 'present'));
		if ($value instanceof ast_cast_expression && $value->type_def() === type_int64::instance() && ($value->conversion() & value_conversion::EXTRACT) && self::carrier_name($value->operand->type_def()) !== null) return $this->carrier_extract($value->operand);
		if (self::carrier_name($value->type_def()) !== null) return $this->function->load($this->carrier_operand($value));
		if ($value instanceof ast_cast_expression && $value->type_def() === type_int64::instance() && $value->operand->type_def() === type_bool::instance()) return $this->value($value->operand);
		if ($value instanceof ast_object_access_expression && $value->test) {
			$result = $this->function->place();
			$this->scoped(fn() => $this->object_access($value, $this->owner_snapshot(builtin_drop::shared, $value->operand), $result));
			return $this->function->load($result);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof hash_type_definition) return $this->hash_read($value);
		if ($value instanceof ast_await_expression) {
			if ($value->suspends !== $this->function->signature->async) Scalar_Lowering::unsupported($value);
			return $this->call($value->operand);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof fixed_array_type && $value->type_def() === type_uint8::instance()) {
			return $this->function->define(scalar_opcode::byte_load, [$this->fixed_source($value)]);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() === type_string::instance()) return $this->string_byte($value);
		if ($value instanceof ast_cast_expression) {
			if ($value->type_def() === type_int64::instance() && self::box_kind($value->operand->type_def()) !== null) return $this->box_to_integer($value->operand);
			if ($value->type_def() === type_uint8::instance()) return $this->byte_operand($value->operand, $value->conversion());
			if ($value->type_def() === type_int64::instance() && $value->operand->type_def() === type_uint8::instance()
				&& in_array($value->conversion(), [value_conversion::integer_proven, value_conversion::integer_widen], true)) return $this->value($value->operand);
		}
		if ($value instanceof ast_keyword_expression && in_array($value->word, ['true', 'false'], true)) return (int)($value->word === 'true');
		if ($value instanceof ast_match_expression || $value instanceof ast_ternary_expression || $value instanceof ast_not_expression
			|| ($value instanceof ast_binary_expression && ($value->operator->lazy() || self::predicate($value->operator) !== null))) {
			$type = $value->type_def();
			if (!Lowered_Declarations::integer($type) && $type !== type_bool::instance() && !$type instanceof record_type_definition) Scalar_Lowering::unsupported($value);
			return $this->selection($value);
		}
		if ($value instanceof ast_qualified_data) Scalar_Lowering::unsupported($value);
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
		if ($value->type_def() instanceof record_type_definition || $value instanceof ast_field_expression) {
			return $this->function->load($this->reference($value));
		}
		if (!Lowered_Declarations::integer($value->type_def()) && !in_array($value->type_def(), [type_bool::instance(), type_uint8::instance()], true)) Scalar_Lowering::unsupported($value);
		if ($value::class === ast_index_expression::class) {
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
				$key = $decl instanceof ast_enum_case ? 'case:' . $decl->parent->name() . '::' . $decl->short_name : $decl->symbol_key();
				return $this->function->constants[$key] = $this->declarations->constants[$key]->value;
			}
			if ($decl instanceof runtime_integer_constant) return $this->function->constants[$decl->symbol_key()] = $decl->value;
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
		if ($value instanceof ast_call_expression) {
			$enum = $value->arguments[0] ?? null;
			if ($enum !== null && $enum->type_def() instanceof enum_type_definition
				&& $value->function_def() === $enum->type_def()->helper_function(dependency_use::enum_value)) return $this->value($enum);
			$result = $this->call($value);
			return $result instanceof scalar_place ? $this->function->load($result) : $result;
		}
		Scalar_Lowering::unsupported($value);
	}

}
