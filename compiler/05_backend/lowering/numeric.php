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

	/** Fold validated text or evaluate it once before invoking the destination's checked parser. */
	private function from_string(type_definition $target, ast_expression $source, int $conversion /** uint16 */): int|string /** int64|string */
	{
		if ($conversion === value_conversion::decimal_literal) return $target->evaluate_constant($conversion, $source);
		$out = $this->function->place();
		$this->scoped(function () use ($source, $conversion, $target, $out) {
			if ($conversion & value_conversion::EXTRACT) {
				$slot = $this->function->place('string');
				$this->initialize_string($slot, $source, value_conversion::EXTRACT | value_conversion::identity);
			} else $slot = $this->string_operand($source);
			$this->write_decimal_slot($target, $slot, $conversion, $out);
		});
		return $this->function->load($out);
	}

	/** Consume a staged text slot through the same recipe as a source decimal conversion. */
	private function write_decimal_slot(type_definition $target, scalar_place $slot, int $conversion, scalar_place $out): void
	{
		$text = type_string::instance();
		$body = $target->lower_cpp_conversion(value_conversion::decimal_text, 'input', source_type: $text);
		$recipe = new cpp_inline_adapter('from_string', [new cpp_adapter_parameter($text, 'input', cpp_adapter_mode::const_reference)],
			$target, "return $body;", false, headers: $target->conversion_headers($conversion));
		$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $slot)], $out);
	}

	/** Apply scalar conversion before passing the operand to a word operation. */
	private function word_operand(type_definition $target, ast_expression $source, int $conversion): int|string
	{
		if ($conversion & value_conversion::EXTRACT) {
			$operation = $conversion & ~value_conversion::EXTRACT;
			if (in_array($operation, [value_conversion::identity, value_conversion::integer_widen, value_conversion::numeric_floating], true)) {
				return $this->convert_word($target, $source->value_type(), $operation, $this->payload_word($source));
			}
			$out = $this->function->place();
			$this->write_carrier_conversion($out, $target, $source, $conversion);
			return $this->function->load($out);
		}
		if (($input = $source->type_def()) instanceof boxed_type_definition
			&& in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment, value_conversion::unbox_explicit], true)) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->unbox_word($out, $target, $input, $this->box_operand($source), $conversion));
			return $this->function->load($out);
		}
		$input = $source->type_def();
		if (!in_array($conversion, [value_conversion::identity, value_conversion::integer_widen, value_conversion::integer_proven,
			value_conversion::boolean_integer, value_conversion::integer_checked, value_conversion::numeric_floating,
			value_conversion::integer_boolean, value_conversion::floating_boolean, value_conversion::floating_integer_proven,
			value_conversion::floating_integer_checked], true)) Scalar_Lowering::unsupported($source);
		return $this->convert_word($target, $input, $conversion, $this->numeric_operand_word($source, $conversion, $input));
	}

	/** Admitted integer words already fit signed i64. Preserve the normalized boolean domain at a cast boundary. */
	private function promote_word(int|string $word, int $conversion, ?type_definition $input = null): int|string
	{
		if (($conversion & ~value_conversion::EXTRACT) !== value_conversion::numeric_floating) return $word;
		if ($input?->scalar_kind() === value_kind::boolean) {
			$zero = $this->function->define(scalar_opcode::is_zero, [$word]);
			$word = $this->function->define(scalar_opcode::is_zero, [$zero]);
		}
		return $this->function->define(scalar_opcode::integer_to_float, [$word]);
	}

	/** Apply a prepared scalar conversion to one captured word, before adapting the result to any native parameter. */
	private function convert_word(type_definition $target, type_definition $input, int $conversion, int|string $value): int|string
	{
		if (in_array($conversion, [value_conversion::identity, value_conversion::integer_widen, value_conversion::integer_proven,
			value_conversion::boolean_integer, value_conversion::numeric_floating], true)) return $this->promote_word($value, $conversion, $input);
		if ($conversion === value_conversion::integer_boolean || $conversion === value_conversion::floating_boolean) {
			// Binary64 has two encodings for zero. All NaNs remain nonzero.
			if ($conversion === value_conversion::floating_boolean) $value = $this->function->define(scalar_opcode::bit_and, [$value, PHP_INT_MAX]);
			return $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::is_zero, [$value])]);
		}
		if ($conversion === value_conversion::integer_checked && Lowered_Declarations::subword_integer($target)
			&& $input->integer_fits_int64()) {
			return $this->integer_instruction(scalar_opcode::checked_integer, $target, $value);
		}
		if (in_array($conversion, [value_conversion::floating_integer_checked, value_conversion::floating_integer_proven], true)
			&& $target->integer_fits_int64()) {
			return $this->integer_instruction(scalar_opcode::float_to_integer, $target, $value);
		}
		if ($input->scalar_kind() === value_kind::floating) $value = new lowered_runtime_argument('float64_bits', $value);
		$body = $target->lower_scalar_conversion($conversion, 'input', source_type: $input);
		$recipe = new cpp_inline_adapter('scalar_conversion', [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::value)],
			$target, "return $body;", false, headers: [...$input->cpp_headers(), ...$target->scalar_conversion_headers($conversion)]);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$value], $out, $target->scalar_kind() === value_kind::floating);
		return $this->function->load($out);
	}

	/** Carry the prepared representation through conversion, truncation and bounded shifts. */
	private function integer_instruction(scalar_opcode $op, type_definition $type, int|string $word /** int64|string */,
		int|string|null $count /** int64|string|null */ = null): string
	{
		$signed = (int)$type->integer_is_signed();
		$args = [$word, $type->integer_value_bits() + $signed, $signed];
		if ($count !== null) $args[] = $count;
		return $this->function->define($op, $args);
	}

	private static function narrow_integer(type_definition $type): bool
	{
		return Lowered_Declarations::narrow_integer($type);
	}

	/**
	 * Publish the selected native recipe after its scalar operands have been evaluated.
	 * @param list<int|string|lowered_runtime_argument> $operands
	 */
	private function numeric_recipe(cpp_inline_adapter $recipe, array $operands, scalar_place $out, bool $float_result_bits = false,
		?binary_operator $arithmetic = null): void
	{
		$arguments = [];
		foreach ($operands as $value) $arguments[] = $value instanceof lowered_runtime_argument ? $value : new lowered_runtime_argument('int', $value);
		$header = $recipe->headers[0] ?? $recipe->parameters[0]->type->cpp_headers()[0];
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $header, $arguments, $out,
			adapter: new lowered_native_adapter($recipe), float_result_bits: $float_result_bits, arithmetic: $arithmetic);
	}

	/** Compare the input bytes once against the published cases. A nullable lookup uses -1 for a miss internally. */
	private function lookup_string_enum(enum_type_definition $type, ast_call_expression $site, bool $nullable): string
	{
		$clauses = $cases = [];
		$headers = ['scpp/string.hpp' => true];
		foreach ($type->declaration->cases as $case) {
			$key = 'case:' . $type->name . '::' . $case->short_name;
			$contract = $this->declarations->constants[$key];
			$this->function->constants[$key] = $contract->value;
			$cases[$case->short_name] = $contract;
			$test = Cpp_String_Literals::equal_bytes('input', $contract->backing_bytes, $headers);
			$clauses[] = "if ($test) return $contract->value;";
		}
		if (!$nullable) $headers['stdexcept'] = true;
		$clauses[] = $nullable ? 'return -1;' : 'throw std::runtime_error("Invalid value for enum helper");';
		$recipe = new cpp_inline_adapter('string_enum_lookup', [new cpp_adapter_parameter(type_string::instance(), 'input', cpp_adapter_mode::const_reference)],
			type_int64::instance(), implode(' ', $clauses), false, headers: array_keys($headers));
		$out = $this->function->place();
		$plan = new lowered_enum_cases($type->name, $nullable ? enum_case_use::try_lookup : enum_case_use::lookup, $cases);
		$this->scoped(function () use ($recipe, $site, $out, $plan) {
			$operand = $this->string_operand($site->runtime_operands()[0]);
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument('string', $operand)], $out, adapter: new lowered_native_adapter($recipe), enum_cases: $plan);
		});
		return $this->function->load($out);
	}

	/** An integer-backed enum accepts exactly the published case values, before any backing-width conversion. */
	private function checked_enum_value(enum_type_definition $type, ast_call_expression $site): string
	{
		if ($type->backing() === type_string::instance()) return $this->lookup_string_enum($type, $site, false);
		$input = $site->runtime_operands()[0];
		$word = $site->runtime_binding()->parameters[0];
		$lookup = $this->declarations->integer_enum_lookup($type) ?? throw new \LogicException('Unpublished integer enum lookup');
		$this->function->constants += $lookup->embeds;
		$out = $this->function->place();
		$argument = new lowered_runtime_argument('int', $this->word_operand($word, $input, $site->conversion(0)));
		$this->function->instructions[] = new lowered_runtime_call('checked_enum_value', 'stdexcept', [$argument], $out, adapter: $lookup->membership($word),
			enum_cases: new lowered_enum_cases($type->name, enum_case_use::membership, $lookup->cases));
		return $this->function->load($out);
	}

	/** Transport binary64 by its exact bits until a native parameter consumes it. */
	private function float_operand(ast_expression $source): int|string
	{
		if ($lookup = prepared_map_lookup::immediate_for($source)) return $this->map_word($source, $lookup);
		if (($moved = self::moved_source($source)) !== null)
			return $this->float_operand($moved);
		if (!$source->type_def() instanceof carrier_type_definition && ($slot = $this->selected_operand($source)) !== null) {
			return $this->function->load($slot);
		}
		if ($source instanceof ast_property_write_expression) return $this->numeric_field_write_value($source);
		if ($source instanceof ast_binary_expression && $source->numeric_execution === numeric_execution::native_floating) {
			return $this->value($source);
		}
		if ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce
			&& ($this->carrier_name($source->left->type_def()) !== null || self::native_scalar_result($source->left->type_def()))) return $this->coalesce_scalar($source);
		if ($source instanceof ast_ternary_expression) {
			if ($source->when_true === null) return $this->short_word($source);
			$result = $this->function->place();
			$this->write_conditional($source, function (ast_expression $arm, int $conversion) use ($result) {
				if ($arm instanceof ast_throw_expression) $this->write_selected_value($result, $arm);
				else $this->function->store($result, $this->word_operand(type_float64::instance(), $arm, $conversion));
			});
			return $this->function->load($result);
		}
		if (self::extracted_cast($source)) return $this->converted_carrier_word($source);
		$source = $this->awaited_operand($source);
		if ($source instanceof ast_call_expression && ($fn = $this->runtime_binding($source, type_float64::instance())) !== null) {
			$out = $this->function->place();
			$this->function->instructions[] = $this->runtime_call($fn, $source, $out);
			return $this->function->load($out);
		}
		if ($source instanceof ast_call_expression && $source->type_def() === type_float64::instance()) return $this->read_call($source);
		if ($source instanceof ast_index_expression && $source->receiver->member_borrow !== null) return $this->value($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof type_vector_float64) return $this->native_scalar_vector_read($source);
		if ($source instanceof ast_field_expression && $source->type_def() === type_float64::instance()) return $this->read_record_field($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof segment_type
			&& $source->type_def() === type_float64::instance()) return $this->function->load($this->reference($source));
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
		if ($source instanceof ast_name_expression && ($binding = $source->local_binding()) !== null) {
			$local = $this->aliases[$source->name] ?? $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($source);
			return $local instanceof scalar_place ? $this->function->load($local) : $local;
		}
		Scalar_Lowering::unsupported($source);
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
	private function scalar_compound(ast_assignment_statement $site, scalar_place $slot, type_definition $target): void
	{
		$carrier = null;
		if ($site->left_conversion() & value_conversion::EXTRACT) {
			if (!lowered_layout::carrier_layout_name($slot->type) || !($site->write_back() & value_conversion::WRAP)) {
				Scalar_Lowering::unsupported($site);
			}
			$carrier = $slot;
			$slot = $this->function->field($carrier, 'payload');
			$target = $target->payload_type;
		}
		$old = $carrier === null ? $this->function->load($slot) : $this->checked_payload($carrier);
		$execution = $site->execution_type();
		$write_back = $carrier === null ? $site->write_back() : $site->write_back() & ~value_conversion::WRAP;
		[$left_type, $old] = $this->numeric_argument($execution, $target, $site->left_conversion(), $old);
		[$right_type, $rhs] = $this->numeric_input($execution, $site->value, $site->conversion());
		$result = $this->calculated_word($site, $execution, $left_type, $right_type, $old, $rhs);
		$this->function->store($slot, $this->convert_word($target, $execution, $write_back, $result));
		if ($carrier !== null) $this->function->store($this->function->field($carrier, 'present'), 1);
	}

	/** Apply the generated unary operation after evaluating or extracting its operand once. */
	private function numeric_unary(ast_unary_expression $site): int|string
	{
		$type = $site->type_def();
		$value = $this->numeric_operand_word($site->operand, $site->conversion, $site->operand->value_type());
		if ($site->operator === unary_operator::positive) return $value;
		if ($type->scalar_kind() === value_kind::floating) {
			// Negation flips only the sign, preserving zero and the NaN payload.
			return $this->function->define(scalar_opcode::bit_xor, [$value, PHP_INT_MIN]);
		}
		$result = match ($site->operator) {
			unary_operator::negative => $this->function->define(scalar_opcode::subtract, [0, $value]),
			unary_operator::bit_not => $this->function->define(scalar_opcode::bit_xor, [$value, -1]),
		};
		return $this->preserve_width($type, $result);
	}

	/** Width-preserving updates wrap where compound write-back would check the range. */
	private function preserve_width(type_definition $type, string $word): string
	{
		return Lowered_Declarations::subword_integer($type) ? $this->integer_instruction(scalar_opcode::truncate_integer, $type, $word) : $word;
	}

	/** Calculate the new value while preserving its integer width or floating representation. */
	private function numeric_update(ast_update_statement $site, int|string $old, type_definition $type): string
	{
		if ($type->scalar_kind() !== value_kind::floating) return $this->preserve_width($type, $this->updated_word($site->operator, $old));
		$op = $site->operator === update_operator::increment ? binary_operator::add : binary_operator::subtract;
		return $this->numeric_operation($op, $type,
			new lowered_runtime_argument('float64_bits', $old), new lowered_runtime_argument('float64_bits', self::float_bits(1.0)));
	}

	/** Read one operand before a later sibling can change its source. */
	private function numeric_operand_word(ast_expression $operand, int $conversion, type_definition $payload): int|string
	{
		if ($conversion & value_conversion::EXTRACT) return $this->payload_word($operand);
		return $payload->scalar_kind() === value_kind::floating ? $this->float_operand($operand) : $this->value($operand);
	}

	/** @return array{type_definition,int|string|lowered_runtime_argument} */
	private function numeric_input(type_definition $execution, ast_expression $operand, int $conversion): array
	{
		$type = ($conversion & value_conversion::EXTRACT) ? $operand->value_type() : $operand->type_def();
		return $this->numeric_argument($execution, $type, $conversion, $this->numeric_operand_word($operand, $conversion, $type));
	}

	/** Keep the declared operand type for unconverted arguments such as shift counts.
	 * @return array{type_definition,int|string|lowered_runtime_argument} */
	private function numeric_argument(type_definition $execution, type_definition $type, int $conversion, int|string $word): array
	{
		$conversion &= ~value_conversion::EXTRACT;
		if ($conversion !== value_conversion::identity) {
			$word = $this->convert_word($execution, $type, $conversion, $word);
			$type = $execution;
		}
		return [$type, $type->scalar_kind() === value_kind::floating ? new lowered_runtime_argument('float64_bits', $word) : $word];
	}

	/** Evaluate operands once in order and emit the prepared word instruction or numeric adapter. */
	private function numeric_binary(ast_binary_expression $site): string
	{
		if ($site->numeric_execution === numeric_execution::integer_word) {
			$left = $this->value($site->left);
			$right = $this->value($site->right);
			return $this->function->define(self::integer_word_opcode($site->operator), [$left, $right]);
		}
		$execution = $site->execution_type();
		[$left_type, $left] = $this->numeric_input($execution, $site->left, $site->left_conversion);
		[$right_type, $right] = $this->numeric_input($execution, $site->right, $site->right_conversion);
		if ($site->numeric_execution === numeric_execution::integer_order) {
			return $this->function->define(scalar_opcode::sign, [$left, $right]);
		}
		return $this->calculated_word($site, $execution, $left_type, $right_type, $left, $right);
	}

	/** A compound uses the same calculation as a binary expression before its separate write-back. */
	private function calculated_word(ast_assignment_statement|ast_binary_expression $site, type_definition $execution,
		type_definition $left_type, type_definition $right_type, int|string|lowered_runtime_argument $left /** int64|string|lowered_runtime_argument */,
		int|string|lowered_runtime_argument $right /** int64|string|lowered_runtime_argument */): string
	{
		$op = $site->operator;
		if ($execution->numeric_execution_strategy($op) === numeric_execution::integer_word) {
			return $this->function->define(self::integer_word_opcode($op), [$left, $right]);
		}
		if ($execution->integer_fits_int64() && in_array($op, [binary_operator::shift_left, binary_operator::shift_right], true)) {
			// Qualify checked shifts as a family even when one emitter can inline the operation.
			$this->requirements?->need('checked-shifts', $op->name);
			$shift = $op === binary_operator::shift_left ? scalar_opcode::shift_left : scalar_opcode::shift_right;
			return $this->integer_instruction($shift, $execution, $left, $right);
		}
		if (Lowered_Declarations::subword_integer($execution)) {
			// A normalized subword fits signed i64, including its quotient. Multiplication
			// may exceed that range, so keep its low bits without signed overflow.
			$word = type_registry::integer();
			if ($word->numeric_execution_strategy($op) === numeric_execution::integer_word) {
				$opcode = $op === binary_operator::multiply ? scalar_opcode::wrapping_multiply : self::integer_word_opcode($op);
				return $this->preserve_width($execution, $this->function->define($opcode, [$left, $right]));
			}
			if ($op === binary_operator::divide || $op === binary_operator::remainder) {
				return $this->preserve_width($execution, $this->numeric_operation($op, $word, $left, $right));
			}
		}
		return $this->numeric_operation($op, $execution, $left, $right, $site, $left_type, $right_type);
	}

	/** One physical arithmetic service per calculation, independent of the destination.
	 * Synthesized steps use the execution type for both inputs and the result. */
	private function numeric_operation(binary_operator $op, type_definition $execution,
		int|string|lowered_runtime_argument $left /** int64|string|lowered_runtime_argument */,
		int|string|lowered_runtime_argument $right /** int64|string|lowered_runtime_argument */,
		ast_assignment_statement|ast_binary_expression|null $site = null, ?type_definition $left_type = null, ?type_definition $right_type = null): string
	{
		$left_type ??= $execution;
		$right_type ??= $execution;
		if ($op === binary_operator::power && $execution->scalar_kind() === value_kind::floating) {
			$integer_exponent = $right_type->integer_fits_int64();
			if ($this->requirements?->provides(Runtime_Requirements::BINARY64_POWER)) {
				$this->requirements->need(Runtime_Requirements::BINARY64_POWER);
				return $this->function->define(scalar_opcode::float_power,
					[$left->value, $integer_exponent ? $right : $right->value, (int)$integer_exponent]);
			}
			// Integral exponents already arrive as normalized words, irrespective of source width.
			if ($integer_exponent) $right_type = type_registry::integer();
		}
		$result = $site instanceof ast_binary_expression ? $site->type_def() : $execution;
		if ($op === binary_operator::power && $this->requirements?->provides('checked-power')
			&& $execution->integer_fits_int64() && $result->integer_fits_int64()
			&& !$left instanceof lowered_runtime_argument && !$right instanceof lowered_runtime_argument) {
			$this->requirements->need('checked-power');
			return $this->function->define(scalar_opcode::integer_power, [$left, $right]);
		}
		if ($this->requirements?->provides('checked-floor') && !$left instanceof lowered_runtime_argument
			&& !$right instanceof lowered_runtime_argument && $left_type->integer_fits_int64() && $right_type->integer_fits_int64()) {
			$opcode = match ($op) {
				binary_operator::true_divide => scalar_opcode::integer_true_divide,
				binary_operator::floor_divide => scalar_opcode::integer_floor_divide,
				binary_operator::floor_remainder => scalar_opcode::integer_floor_remainder,
				default => null,
			};
			if ($opcode !== null) {
				$this->requirements->need('checked-floor');
				return $this->function->define($opcode, [$left, $right]);
			}
		}
		// Prepared signed words share the checked quotient used by descriptor calculations.
		if (($op === binary_operator::divide || $op === binary_operator::remainder)
			&& $execution->integer_fits_int64() && $result->integer_fits_int64()
			&& !$left instanceof lowered_runtime_argument && !$right instanceof lowered_runtime_argument) {
			return $this->function->quotient($left, $right, $op === binary_operator::remainder);
		}
		if ($this->requirements?->provides('binary64-arithmetic')
			&& ($op === binary_operator::compare || $result->scalar_kind() === value_kind::floating)
			&& $left instanceof lowered_runtime_argument && $left->kind === 'float64_bits'
			&& $right instanceof lowered_runtime_argument && $right->kind === 'float64_bits') {
			$opcode = match ($op) {
				binary_operator::add => scalar_opcode::float_add,
				binary_operator::subtract => scalar_opcode::float_subtract,
				binary_operator::multiply => scalar_opcode::float_multiply,
				binary_operator::divide, binary_operator::true_divide => scalar_opcode::float_divide,
				binary_operator::remainder => scalar_opcode::float_remainder,
				binary_operator::floor_remainder => scalar_opcode::float_floor_remainder,
				binary_operator::compare => scalar_opcode::float_compare,
				default => throw new \RuntimeException("Missing binary64 operation $op->name"),
			};
			$this->requirements->need('binary64-arithmetic', $op->name);
			return $this->function->define($opcode, [$left->value, $right->value]);
		}
		$body = match (true) {
			$site instanceof ast_assignment_statement => $execution->lower_prepared_compound($site, 'left', 'right'),
			$site instanceof ast_binary_expression => $execution->lower_prepared_binary($site, 'left', 'right'),
			default => $execution->lower_cpp_binary($op, 'left', 'right', $execution),
		};
		$recipe = new cpp_inline_adapter('numeric_arithmetic', [
			new cpp_adapter_parameter($left_type, 'left', cpp_adapter_mode::value),
			new cpp_adapter_parameter($right_type, 'right', cpp_adapter_mode::value),
		], $result, "return $body;", false, headers: $execution->binary_headers($op), variant: $op->name);
		$out = $this->function->place();
		$floating = $result->scalar_kind() === value_kind::floating;
		$this->numeric_recipe($recipe, [$left, $right], $out, $floating, $floating ? $op : null);
		return $this->function->load($out);
	}

	/** Translate the operations selecting the integer-word strategy to private IR. */
	private static function integer_word_opcode(binary_operator $operator): scalar_opcode
	{
		return match ($operator) {
			binary_operator::add => scalar_opcode::add,
			binary_operator::subtract => scalar_opcode::subtract,
			binary_operator::multiply => scalar_opcode::multiply,
			binary_operator::bit_and => scalar_opcode::bit_and,
			binary_operator::bit_or => scalar_opcode::bit_or,
			binary_operator::bit_xor => scalar_opcode::bit_xor,
		};
	}
}
