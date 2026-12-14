<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Exact integer conversions and native arithmetic helpers selected by the numeric publication. */
trait Lowered_Numeric
{
	/** These by-value types use one normalized word at a private IR call boundary. */
	public static function word_scalar(type_definition $type): bool
	{
		return Lowered_Declarations::subword_integer($type) || in_array($type, [type_bool::instance(), type_float64::instance()], true);
	}

	/** Fold validated decimal literals and evaluate dynamic text once before checked parsing. */
	private function decimal_integer(ast_expression $source, int $conversion): int|string
	{
		$target = type_int64::instance();
		if ($conversion === value_conversion::decimal_literal) return $target->evaluate_constant($conversion, $source);
		$out = $this->function->place();
		$this->scoped(function () use ($source, $conversion, $target, $out) {
			$text = type_string::instance();
			if ($conversion & value_conversion::EXTRACT) {
				$slot = $this->function->place('string');
				$this->initialize_string($slot, $source, value_conversion::EXTRACT | value_conversion::identity);
			} else $slot = $this->string_operand($source);
			$body = $target->lower_cpp_conversion(value_conversion::decimal_text, 'input', source_type: $text);
			$recipe = new cpp_inline_adapter('decimal_integer', [new cpp_adapter_parameter($text, 'input', cpp_adapter_mode::const_reference)],
				$target, "return $body;", false, headers: $target->conversion_headers($conversion));
			$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $slot)], $out);
		});
		return $this->function->load($out);
	}

	/** Apply scalar conversion before passing the operand to a word operation. */
	private function word_operand(type_definition $target, ast_expression $source, int $conversion): int|string
	{
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $target === type_bool::instance() && $source->type_def() instanceof type_result_bool_t) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->define(scalar_opcode::result_copy_payload, [$out, $this->runtime_carrier_operand($source)]));
			return $this->function->load($out);
		}
		if (($conversion & value_conversion::EXTRACT) && self::boxed_carrier($source->type_def())) {
			$out = $this->function->place();
			$this->write_carrier_conversion($out, $target, $source, $conversion);
			return $this->function->load($out);
		}
		if ($target === type_uint8::instance() && ($conversion & value_conversion::EXTRACT) && $source->type_def() instanceof carrier_type_definition && $source->type_def()->payload_type === type_int64::instance()) {
			$word = $this->word_operand(type_int64::instance(), $source, value_conversion::EXTRACT | value_conversion::identity);
			return match ($conversion & value_conversion::OPERATION_MASK) {
				value_conversion::integer_checked => $this->function->define(scalar_opcode::checked_byte, [$word]),
				value_conversion::integer_proven => $word,
				default => Scalar_Lowering::unsupported($source),
			};
		}
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $target === type_int64::instance() && self::error_type($source->type_def()) === 'result_int64')
			return $this->observe_result($source, scalar_opcode::result_payload);
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && self::carrier_name($source->type_def()) !== null && $source->type_def()->payload_type === $target) return $this->carrier_extract($source);
		if ($target === type_int64::instance() && in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true)
			&& self::box_kind($source->type_def()) !== null) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->write_boxed_integer($out, $source, $conversion));
			return $this->function->load($out);
		}
		if ($target === type_float64::instance() && ($input = $source->type_def()) instanceof boxed_type_definition
			&& in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment, value_conversion::unbox_explicit], true)) {
			$out = $this->function->place();
			$this->scoped(function () use ($source, $input, $target, $conversion, $out) {
				$value = $this->box_operand($source);
				$body = $target->lower_cpp_conversion($conversion, 'input', source_type: $input);
				$recipe = new cpp_inline_adapter('unbox_float', [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::const_reference)],
					$target, "return $body;", false);
				$this->numeric_recipe($recipe, [new lowered_runtime_argument($value->type, $value)], $out, true);
			});
			return $this->function->load($out);
		}
		if (($conversion & value_conversion::EXTRACT)
			&& (self::carrier_name($source->type_def()) !== null || self::native_structured_scalar_result($source->type_def())
				|| self::native_scalar_result($source->type_def()) || $source->type_def() instanceof type_result_int64)) {
			$out = $this->function->place();
			$this->write_carrier_conversion($out, $target, $source, $conversion);
			return $this->function->load($out);
		}
		if (self::narrow_integer($target)) return $this->narrow_operand($target, $source, $conversion);
		if ($target === type_uint8::instance() && $source->type_def() !== type_float64::instance()) return $this->byte_operand($source, $conversion);
		if ($conversion === value_conversion::identity) return $target === type_float64::instance() ? $this->float_operand($source) : $this->value($source);
		if ($target === type_int64::instance() && in_array($conversion, [value_conversion::integer_widen, value_conversion::integer_proven, value_conversion::boolean_integer], true)) return $this->value($source);
		if (!in_array($conversion, [value_conversion::numeric_floating, value_conversion::integer_boolean, value_conversion::floating_boolean,
			value_conversion::floating_integer_proven, value_conversion::floating_integer_checked], true)) Scalar_Lowering::unsupported($source);
		$input = $source->type_def();
		$value = $input === type_float64::instance() ? new lowered_runtime_argument('float64_bits', $this->float_operand($source)) : $this->value($source);
		$body = $target->lower_scalar_conversion($conversion, 'input', source_type: $input);
		$recipe = new cpp_inline_adapter('scalar_conversion', [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::value)],
			$target, "return $body;", false, headers: $target->scalar_conversion_headers($conversion));
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$value], $out, $target === type_float64::instance());
		return $this->function->load($out);
	}

	private static function narrow_integer(type_definition $type): bool
	{
		return Lowered_Declarations::narrow_integer($type);
	}

	/**
	 * Publish the selected native recipe after its scalar operands have been evaluated.
	 * @param list<int|string|lowered_runtime_argument> $operands
	 */
	private function numeric_recipe(cpp_inline_adapter $recipe, array $operands, scalar_place $out, bool $float_result_bits = false): void
	{
		$arguments = [];
		foreach ($operands as $value) $arguments[] = $value instanceof lowered_runtime_argument ? $value : new lowered_runtime_argument('int', $value);
		$header = $recipe->headers[0] ?? $recipe->parameters[0]->type->cpp_headers()[0];
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $header, $arguments, $out,
			adapter: new lowered_native_adapter($recipe), float_result_bits: $float_result_bits);
	}

	/** Compare the input bytes once against the published cases. A nullable lookup uses -1 for a miss internally. */
	private function lookup_string_enum(enum_type_definition $type, ast_call_expression $site, bool $nullable): string
	{
		$clauses = [];
		$headers = ['scpp/string.hpp' => true];
		foreach ($type->declaration->cases as $case) {
			$key = 'case:' . $type->name . '::' . $case->short_name;
			$contract = $this->declarations->constants[$key];
			$this->function->constants[$key] = $contract->value;
			$test = Cpp_String_Literals::equal_bytes('input', $contract->backing_bytes, $headers);
			$clauses[] = "if ($test) return $contract->value;";
		}
		if (!$nullable) $headers['stdexcept'] = true;
		$clauses[] = $nullable ? 'return -1;' : 'throw std::runtime_error("Invalid value for enum helper");';
		$recipe = new cpp_inline_adapter('string_enum_lookup', [new cpp_adapter_parameter(type_string::instance(), 'input', cpp_adapter_mode::const_reference)],
			type_int64::instance(), implode(' ', $clauses), false, headers: array_keys($headers));
		$out = $this->function->place();
		$this->scoped(function () use ($recipe, $site, $out) {
			$operand = $this->string_operand($site->runtime_operands()[0]);
			$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $operand)], $out);
		});
		return $this->function->load($out);
	}

	/** An integer-backed enum accepts exactly the published case values, before any backing-width conversion. */
	private function checked_enum_value(enum_type_definition $type, ast_call_expression $site): string
	{
		if ($type->backing() === type_string::instance()) return $this->lookup_string_enum($type, $site, false);
		$input = $site->runtime_operands()[0];
		if (!Lowered_Declarations::integer_enum($type) || !Lowered_Declarations::signed_word_integer($input->type_def())) Scalar_Lowering::unsupported($site);
		$word = type_int64::instance();
		$cases = [];
		foreach ($type->declaration->cases as $case) {
			$key = 'case:' . $type->name . '::' . $case->short_name;
			$contract = $this->declarations->constants[$key];
			$this->function->constants[$key] = $contract->value;
			$cases[] = 'case ' . $contract->cpp_word() . ':';
		}
		$body = implode(' ', $cases);
		if ($cases) $body .= ' return value;';
		$recipe = new cpp_inline_adapter('checked_enum_value', [new cpp_adapter_parameter($word, 'value', cpp_adapter_mode::value)],
			$word, 'switch (value) { ' . $body . ' default: throw std::runtime_error("Invalid value for enum helper"); }', false, headers: ['stdexcept']);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$this->value($input)], $out);
		return $this->function->load($out);
	}

	/** Transport binary64 by its exact bits until a native parameter consumes it. */
	private function float_operand(ast_expression $source): int|string
	{
		if ($source instanceof ast_binary_expression && $source->numeric_execution === numeric_execution::native_floating) {
			return $this->numeric_binary($source);
		}
		if ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce
			&& (self::carrier_name($source->left->type_def()) !== null || self::native_scalar_result($source->left->type_def()))) return $this->coalesce_scalar($source);
		if ($source instanceof ast_ternary_expression) {
			$result = $this->function->place();
			$this->write_conditional($source, function (ast_expression $arm, int $conversion) use ($result) {
				if ($arm instanceof ast_throw_expression) $this->write_selected_value($result, $arm);
				else $this->function->store($result, $this->word_operand(type_float64::instance(), $arm, $conversion));
			});
			return $this->function->load($result);
		}
		if (self::extracted_cast($source)) return $this->converted_carrier_word($source);
		if ($source instanceof ast_await_expression && $source->type_def() === type_float64::instance()) return $this->value($source);
		if ($source::class === ast_binary_expression::class && $source->type_def() === type_float64::instance()
			&& ($source->execution_type() === type_float64::instance() || $source->operator === binary_operator::true_divide)) return $this->numeric_binary($source);
		if ($source instanceof ast_call_expression && ($fn = $this->runtime_binding($source, type_float64::instance())) !== null) {
			$out = $this->function->place();
			$this->function->instructions[] = $this->runtime_call($fn, $source, $out);
			return $this->function->load($out);
		}
		if ($source instanceof ast_call_expression && $source->type_def() === type_float64::instance() && $source->has_direct_signature()) return $this->call($source);
		if ($source instanceof ast_index_expression && $source->receiver->member_borrow !== null) return $this->value($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof type_vector_float64) return $this->native_scalar_vector_read($source);
		if (($source instanceof ast_field_expression || ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof segment_type)) && $source->type_def() === type_float64::instance()) return $this->function->load($this->reference($source));
		if ($source instanceof ast_name_expression && ($decl = $source->declaration()) instanceof ast_constant_declaration) {
			$key = $decl->symbol_key();
			return $this->function->constants[$key] = $this->declarations->constants[$key]->value;
		}
		if ($source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration) return $this->function->load($this->reference($source));
		if ($source instanceof ast_float_expression) return self::float_bits($source->floating());
		if ($source instanceof ast_unary_expression && $source->operand instanceof ast_float_expression && is_float($source->constant())) return self::float_bits($source->constant());
		if ($source instanceof ast_unary_expression && $source->type_def()->scalar_kind() === value_kind::floating) return $this->numeric_unary($source);
		if ($source instanceof ast_cast_expression && $source->type_def() === type_float64::instance()
			&& ($source->operand->type_def() === type_int64::instance() || self::word_scalar($source->operand->type_def())
				|| $source->conversion() === value_conversion::unbox_explicit)) {
			return $this->word_operand($source->type_def(), $source->operand, $source->conversion());
		}
		if ($source instanceof ast_name_expression && ($binding = $source->local_binding()) !== null && isset($this->locals[spl_object_id($binding)])) {
			$local = $this->locals[spl_object_id($binding)];
			return $local instanceof scalar_place ? $this->function->load($local) : $local;
		}
		Scalar_Lowering::unsupported($source);
	}

	/** Produce the narrow integer operand required by the destination type. */
	private function narrow_operand(type_definition $target, ast_expression $source, int $conversion): int|string
	{
		$source_type = $source->type_def();
		if ($source_type === type_float64::instance()) {
			if (!in_array($conversion, [value_conversion::floating_integer_checked, value_conversion::floating_integer_proven], true)) Scalar_Lowering::unsupported($source);
			$value = new lowered_runtime_argument('float64_bits', $this->float_operand($source));
			$input_type = $source_type;
		} else {
			if (!Lowered_Declarations::signed_word_integer($source_type) && $source_type !== type_bool::instance()) Scalar_Lowering::unsupported($source);
			$value = $this->value($source);
			if (in_array($conversion, [value_conversion::identity, value_conversion::boolean_integer, value_conversion::integer_proven, value_conversion::integer_widen], true)) return $value;
			if ($conversion !== value_conversion::integer_checked) Scalar_Lowering::unsupported($source);
			$input_type = type_int64::instance();
		}
		$headers = $target->scalar_conversion_headers($conversion);
		$body = $target->lower_scalar_conversion($conversion, 'input', source_type: $source_type);
		$recipe = new cpp_inline_adapter('checked_integer', [new cpp_adapter_parameter($input_type, 'input', cpp_adapter_mode::value)],
			$target, "return $body;", false, headers: $headers);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$value], $out);
		return $this->function->load($out);
	}

	/** Apply the prepared conversion or compound operation to a selected local place. */
	private function write_scalar_local(ast_assignment_statement $site, scalar_place $slot, type_definition $type): void
	{
		if ($site->operator === null) {
			$conversion = $site->conversion();
			$write = fn() => $this->function->store($slot, $this->word_operand($type, $site->value, $conversion));
			if ($conversion === value_conversion::identity) $write();
			else $this->scoped($write);
		} elseif (($site->conversion() | $site->left_conversion() | $site->write_back()) === value_conversion::identity
			&& $site->execution_type()->numeric_execution_strategy($site->operator) === numeric_execution::integer_word) {
			$old = $this->function->load($slot);
			$value = $this->function->define(self::integer_word_opcode($site->operator), [$old, $this->value($site->value)]);
			$this->function->store($slot, $value);
		} else {
			$this->scalar_compound($site, $slot, $type);
		}
	}

	/** Read the selected place, apply the compound operator and write it back. */
	private function scalar_compound(ast_assignment_statement $site, scalar_place $slot, type_definition $target,
		?scalar_place $carrier = null, ?carrier_type_definition $native_result = null): void
	{
		$old = match (true) {
			$native_result !== null => $this->result_numeric_payload($slot, $native_result),
			$carrier !== null => $this->checked_payload($carrier),
			default => $this->function->load($slot),
		};
		[$right_type, $right_conversion, $rhs] = $this->numeric_input($site->value, $site->conversion());
		$execution = $site->execution_type();
		$float = type_float64::instance();
		if (!type_registry::is_numeric_scalar($right_type) || !type_registry::is_numeric_scalar($execution)) Scalar_Lowering::unsupported($site);
		if ($target === $float) $old = new lowered_runtime_argument('float64_bits', $old);
		$packed = $carrier !== null || $native_result !== null;
		$lc = $packed ? $site->left_conversion() & ~value_conversion::EXTRACT : $site->left_conversion();
		$write_back = $packed ? $site->write_back() & ~value_conversion::WRAP : $site->write_back();
		$left = $lc === value_conversion::identity ? 'left'
			: $execution->lower_scalar_conversion($lc, 'left', source_type: $target);
		$right = $right_conversion === value_conversion::identity ? 'right'
			: $execution->lower_scalar_conversion($right_conversion, 'right', source_type: $right_type);
		$result = $execution->lower_prepared_compound($site, $left, $right);
		if ($write_back !== value_conversion::identity) $result = $target->lower_scalar_conversion($write_back, $result, source_type: $execution);
		$headers = [...$execution->binary_headers($site->operator), ...$target->scalar_conversion_headers($write_back),
			...$execution->scalar_conversion_headers($lc), ...$execution->scalar_conversion_headers($right_conversion)];
		$recipe = new cpp_inline_adapter('scalar_compound', [
			new cpp_adapter_parameter($target, 'left', cpp_adapter_mode::value),
			new cpp_adapter_parameter($right_type, 'right', cpp_adapter_mode::value),
		], $target, "return $result;", false, headers: $headers);
		if ($native_result !== null) {
			$value = $this->function->place();
			$this->numeric_recipe($recipe, [$old, $rhs], $value, $target === $float);
			$this->write_result_numeric_payload($slot, $native_result, $this->function->load($value));
		} elseif ($target === $float || in_array($slot->type, lowered_layout::NARROW_WORDS, true)) {
			$result_slot = $this->function->place();
			$this->numeric_recipe($recipe, [$old, $rhs], $result_slot, $target === $float);
			$this->function->store($slot, $this->function->load($result_slot));
		} else $this->numeric_recipe($recipe, [$old, $rhs], $slot);
	}

	/** Capture a successful numeric payload before subsequent operands can replace the Result. */
	private function result_numeric_payload(scalar_place $slot, carrier_type_definition $type): string
	{
		if ($type instanceof type_result_int64) return $this->function->define(scalar_opcode::result_payload, [$slot]);
		$recipe = new cpp_inline_adapter('result_numeric_payload', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
			$type->payload_type, 'return ' . $type->lower_cpp_extract('input') . ';', false, headers: $type->cpp_headers());
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [new lowered_runtime_argument($slot->type, $slot)], $out, true);
		return $this->function->load($out);
	}

	/** Construct and publish a new successful Result after the payload calculation succeeds. */
	private function write_result_numeric_payload(scalar_place $slot, carrier_type_definition $type, string $value): void
	{
		if ($type instanceof type_result_int64) {
			$this->function->define(scalar_opcode::result_success, [$slot, $value]);
			return;
		}
		$recipe = new cpp_inline_adapter('wrap_numeric_result', [new cpp_adapter_parameter($type->payload_type, 'value', cpp_adapter_mode::value)],
			$type, 'return ' . $type->cpp_type() . '(value);', false, headers: $type->cpp_headers());
		$this->numeric_recipe($recipe, [new lowered_runtime_argument('float64_bits', $value)], $slot);
	}

	/** Apply the generated unary operation after evaluating or extracting its operand once. */
	private function numeric_unary(ast_unary_expression $site): int|string
	{
		$type = $site->type_def();
		$conversion = $site->operand->type_def() instanceof carrier_type_definition
			? value_conversion::EXTRACT | value_conversion::identity : value_conversion::identity;
		$value = $this->word_operand($type, $site->operand, $conversion);
		if ($site->operator === unary_operator::positive) return $value;
		if ($type->integer_value_bits() === 63) {
			return match ($site->operator) {
				unary_operator::negative => $this->function->define(scalar_opcode::subtract, [0, $value]),
				unary_operator::bit_not => $this->function->define(scalar_opcode::bit_xor, [$value, -1]),
			};
		}
		$floating = $type->scalar_kind() === value_kind::floating;
		$body = $type->lower_cpp_unary($site->operator, 'value');
		$recipe = new cpp_inline_adapter('numeric_unary', [new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::value)],
			$type, "return $body;", false);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$floating ? new lowered_runtime_argument('float64_bits', $value) : $value], $out, $floating);
		return $this->function->load($out);
	}

	/** Calculate the new value while preserving its integer width or floating representation. */
	private function numeric_update(ast_update_statement $site, int|string $old, type_definition $type): string
	{
		if ($type->integer_value_bits() === 63) return $this->updated_word($site->operator, $old);
		$update = $type->lower_cpp_update($site->operator, 'value', $site->postfix);
		$recipe = new cpp_inline_adapter('scalar_update', [new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::value)],
			$type, "$update; return value;", false);
		$result = $this->function->place();
		$floating = $type->scalar_kind() === value_kind::floating;
		$this->numeric_recipe($recipe, [$floating ? new lowered_runtime_argument('float64_bits', $old) : $old], $result, $floating);
		return $this->function->load($result);
	}

	/**
	 * Extract a carrier before evaluating the next operand. Its payload supplies the native argument type.
	 * @return array{type_definition,int,int|string|lowered_runtime_argument}
	 */
	private function numeric_input(ast_expression $operand, int $conversion): array
	{
		$type = $operand->type_def();
		if ($conversion & value_conversion::EXTRACT) {
			if (self::error_type($type) === 'result_int64') $payload = $this->observe_result($operand, scalar_opcode::result_payload);
			elseif (self::carrier_name($type) !== null) $payload = $this->carrier_extract($operand);
			elseif (self::native_scalar_result($type) && $type->payload_type === type_float64::instance()) {
				$payload = $this->word_operand($type->payload_type, $operand, value_conversion::EXTRACT | value_conversion::identity);
			} else Scalar_Lowering::unsupported($operand);
			if ($type->payload_type === type_float64::instance()) $payload = new lowered_runtime_argument('float64_bits', $payload);
			return [$type->payload_type, $conversion & ~value_conversion::EXTRACT, $payload];
		}
		$value = $type === type_float64::instance() ? new lowered_runtime_argument('float64_bits', $this->float_operand($operand)) : $this->value($operand);
		return [$type, $conversion, $value];
	}

	/** Evaluate operands once in order and emit the prepared word instruction or numeric adapter. */
	private function numeric_binary(ast_binary_expression $site): string
	{
		if ($site->numeric_execution === numeric_execution::integer_word) {
			$left = $this->value($site->left);
			$right = $this->value($site->right);
			return $this->function->define(self::integer_word_opcode($site->operator), [$left, $right]);
		}
		$left = $this->numeric_input($site->left, $site->left_conversion);
		$right = $this->numeric_input($site->right, $site->right_conversion);
		return $this->numeric_binary_values($site, $left, $right);
	}

	/** Translate the operations selecting the integer-word strategy to private IR. */
	private static function integer_word_opcode(binary_operator $operator): scalar_opcode
	{
		return match ($operator) {
			binary_operator::add => scalar_opcode::add,
			binary_operator::subtract => scalar_opcode::subtract,
			binary_operator::multiply => scalar_opcode::multiply,
			binary_operator::bit_or => scalar_opcode::bit_or,
			binary_operator::bit_xor => scalar_opcode::bit_xor,
		};
	}

	/**
	 * Apply the prepared operation to evaluated operands. Operand conversions belong to this operation.
	 * @param array{type_definition, int, int|string|lowered_runtime_argument} $left_input
	 * @param array{type_definition, int, int|string|lowered_runtime_argument} $right_input
	 */
	private function numeric_binary_values(ast_binary_expression $site, array $left_input, array $right_input): string
	{
		$execution = $site->execution_type();
		[$left_type, $lc, $left] = $left_input;
		[$right_type, $rc, $right] = $right_input;
		$lhs = $lc === value_conversion::identity ? 'left' : $execution->lower_scalar_conversion($lc, 'left', source_type: $left_type);
		$rhs = $rc === value_conversion::identity ? 'right' : $execution->lower_scalar_conversion($rc, 'right', source_type: $right_type);
		$headers = [...$execution->binary_headers($site->operator), ...$execution->scalar_conversion_headers($lc),
			...$execution->scalar_conversion_headers($rc)];
		$body = $execution->lower_prepared_binary($site, $lhs, $rhs);
		$recipe = new cpp_inline_adapter('numeric_arithmetic', [
			new cpp_adapter_parameter($left_type, 'left', cpp_adapter_mode::value),
			new cpp_adapter_parameter($right_type, 'right', cpp_adapter_mode::value),
		], $site->type_def(), "return $body;", false, headers: $headers);
		$out = $this->function->place();
		$floating = $site->type_def()->scalar_kind() === value_kind::floating;
		$this->numeric_recipe($recipe, [$left, $right], $out, $floating);
		return $this->function->load($out);
	}
}
