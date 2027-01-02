<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/conversions.php';

/**
 * Numeric operand capture, arithmetic and native recipes selected by the numeric publication.
 * Stage 3: evaluate operands in order and restore the execution width before delivery.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
trait Lowered_Numeric
{
	use Lowered_Conversions;

	/** These by-value types use one normalized word at a private IR call boundary. */
	public static function word_scalar(type_definition $type): bool
	{
		return Lowered_Declarations::subword_integer($type) || in_array($type->scalar_kind(), [value_kind::boolean, value_kind::floating], true);
	}

	/** Fold validated text or evaluate it once before invoking the destination's checked parser. */
	private function from_string(type_definition $target, ast_expression $source, int $conversion /** uint16 */): int|string /** int64|string */
	{
		if ($conversion === value_conversion::decimal_literal) return $target->evaluate_constant($conversion, $source);
		$out = $this->function->place();
		$this->scoped(function () use ($source, $conversion, $target, $out) {
			if ($conversion & value_conversion::EXTRACT) {
				$slot = $this->materialize_string($source, value_conversion::EXTRACT | value_conversion::identity);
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

	/** Bind the actual execution parameter. Independent Integer parameters can use different widths. */
	private function integer_projection(type_definition $type): ?lowered_descriptor
	{
		return $type instanceof generic_parameter_type
			? new lowered_descriptor(descriptor_role::parameter, $this->element_descriptor($type)) : null;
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
		$recipe = new cpp_inline_adapter('string_enum_lookup', [new cpp_adapter_parameter($type->backing(), 'input', cpp_adapter_mode::const_reference)],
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
		if ($type->backing()->scalar_kind() === value_kind::string) return $this->lookup_string_enum($type, $site, false);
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
		if ($source instanceof prepared_mutation) return $this->mutation_word($source);
		if ($source instanceof ast_binary_expression && $source->numeric_execution === numeric_execution::native_floating) {
			return $this->value($source);
		}
		if ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce
			&& ($this->carrier_name($source->left->type_def()) !== null || self::native_scalar_result($source->left->type_def()))) return $this->coalesce_scalar($source);
		if ($source instanceof ast_ternary_expression && $source->when_true === null) return $this->short_word($source);
		if ($source instanceof ast_selection_expression) {
			$result = $this->function->place();
			$type = $source->type_def();
			$this->write_conditional($source, function (ast_expression $arm, int $conversion) use ($result, $type) {
				$this->function->store($result, $this->word_operand($type, $arm, $conversion));
			});
			return $this->function->load($result);
		}
		if (self::extracted_cast($source)) return $this->converted_carrier_word($source);
		$source = $this->awaited_operand($source);
		$type = $source->type_def();
		if ($source instanceof ast_call_expression && $type->scalar_kind() === value_kind::floating) {
			$fn = $this->runtime_binding($source, $type);
			if ($fn === null) return $this->read_call($source);
			$out = $this->function->place();
			$this->function->instructions[] = $this->runtime_call($fn, $source, $out);
			return $this->function->load($out);
		}
		if ($source instanceof ast_index_expression && $source->receiver->member_borrow !== null) return $this->value($source);
		if ($source instanceof ast_index_expression && vector_storage_kind::of($source->receiver->type_def()) === vector_storage_kind::floating) return $this->native_scalar_vector_read($source);
		if ($source instanceof ast_field_expression && $type->scalar_kind() === value_kind::floating) return $this->read_record_field($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof segment_type
			&& $type->scalar_kind() === value_kind::floating) return $this->function->load($this->reference($source));
		if ($source instanceof ast_name_expression && ($decl = $source->declaration()) instanceof ast_constant_declaration) {
			$key = $this->constant_key($source, $decl);
			return $this->function->constants[$key] = $this->declarations->constants[$key]->value;
		}
		if ($source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration) return $this->function->load($this->reference($source));
		if ($source instanceof ast_float_expression) return self::float_bits($source->floating());
		if ($source instanceof ast_unary_expression && $source->operand instanceof ast_float_expression && is_float($source->constant())) return self::float_bits($source->constant());
		if ($source instanceof ast_unary_expression && $type->scalar_kind() === value_kind::floating) return $this->numeric_unary($source);
		if ($source instanceof ast_cast_expression && $type->scalar_kind() === value_kind::floating
			&& ($source->operand->type_def()->signed_word_scalar() || self::word_scalar($source->operand->type_def())
				|| $source->conversion() === value_conversion::unbox_explicit)) {
			return $this->word_operand($type, $source->operand, $source->conversion());
		}
		if ($source instanceof ast_name_expression && ($binding = $source->local_binding()) !== null) {
			$local = $this->aliases[$source->name] ?? $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($source);
			return $this->read_word($local);
		}
		Scalar_Lowering::unsupported($source);
	}

	/** Apply the prepared conversion or compound operation to a selected local place. */
	private function write_scalar_local(ast_assignment_statement $site, scalar_place|int|string $slot, type_definition $type): void
	{
		if (!$slot instanceof scalar_place) {
			$id = spl_object_id($site->local_def());
			$slot = $this->locals[$id] = $this->materialize_word($slot, $type);
			unset($this->unplaced[$id]);
		}
		if ($site->operator === null) {
			$conversion = $site->conversion();
			$write = fn() => $this->function->store($slot, $this->word_operand($type, $site->value, $conversion));
			if ($conversion === value_conversion::identity) $write();
			else $this->scoped($write);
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
		$result = $this->compound_word($site, $target, $old);
		$this->function->store($slot, $this->convert_word($target, $execution, $write_back, $result));
		if ($carrier !== null) $this->function->store($this->function->field($carrier, 'present'), 1);
	}

	/** The destination has been selected and read. Evaluate the RHS once before the separate write-back. */
	private function compound_word(ast_assignment_statement $site, type_definition $target, int|string $old): string
	{
		$execution = $site->execution_type();
		[$left_type, $old] = $this->numeric_argument($execution, $target, $site->left_conversion(), $old);
		[$right_type, $rhs] = $this->numeric_input($execution, $site->value, $site->conversion());
		return $this->calculated_word($site, $execution, $left_type, $right_type, $old, $rhs);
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
		$binding = Physical_Resolver::integer($site->operator, $type, $this->integer_projection($type))
			?? throw new \LogicException('Missing integer unary primitive');
		return $site->operator === unary_operator::negative
			? $this->integer_calculation($binding, 0, $value)
			: $this->integer_calculation($binding, $value, -1);
	}

	/** A projected update can reuse the normalized result directly for field replacement. */
	private function numeric_update(ast_update_statement $site, int|string $old /** int64|string */, type_definition $type,
		?scalar_place &$normalized = null): string
	{
		if ($type->scalar_kind() !== value_kind::floating) {
			$binding = Physical_Resolver::integer($site->operator, $type, $this->integer_projection($type))
				?? throw new \LogicException('Missing integer update primitive');
			return $this->integer_calculation($binding, $old, 1, $normalized);
		}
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

	/**
	 * Evaluate operands once in order and emit the prepared word instruction or numeric adapter.
	 * Stage 3: bind concrete and projected arithmetic after operand conversion.
	 */
	#[Migrated('M06')]
	#[Action('numeric_binary')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	private function numeric_binary(ast_binary_expression $site): string
	{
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
		if (!$left instanceof lowered_runtime_argument && !$right instanceof lowered_runtime_argument) {
			$binding = Physical_Resolver::integer($op, $execution, $this->integer_projection($execution));
			if ($binding) return $this->integer_calculation($binding, $left, $right);
		}
		return $this->numeric_operation($op, $execution, $left, $right, $site, $left_type, $right_type);
	}

	/** Restore the prepared execution width before an enclosing conversion or arithmetic operation. */
	private function integer_calculation(physical_integer_binding $binding, int|string $left /** int64|string */,
		int|string $right /** int64|string */, ?scalar_place &$normalized = null): string
	{
		$op = $binding->primitive;
		if ($op === scalar_opcode::shift_left || $op === scalar_opcode::shift_right) {
			$this->requirements?->need('checked-shifts', $op->name);
			$value = $this->function->define($op, [$left, $right], width: lowered_integer_width::from_binding($binding));
		} else {
			$value = $op instanceof binary_operator ? $this->function->quotient($left, $right, $op === binary_operator::remainder)
				: $this->function->define($op, [$left, $right]);
		}
		if ($binding->restore === null) return $value;
		return $this->apply_integer_width($binding, $binding->restore, $value, $normalized);
	}

	/** Apply one resolved width to an already evaluated update or arithmetic result. */
	private function apply_integer_width(physical_integer_binding $binding, scalar_opcode|element_action $operation,
		int|string $value /** int64|string */, ?scalar_place &$slot = null): string
	{
		if ($operation instanceof scalar_opcode) {
			return $this->function->define($operation, [$value], width: lowered_integer_width::from_binding($binding));
		}
		$descriptor = $binding->descriptor ?? throw new \LogicException('Unbound integer width');
		$word = $this->function->place();
		$this->function->store($word, $value);
		$slot = $this->function->place('element');
		$this->function->instructions[] = new lowered_element($operation, $slot, $word, $descriptor);
		return $this->element_load($slot, $descriptor);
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
		$requirements = $this->requirements;
		if ($op === binary_operator::power && $requirements?->provides('checked-power')
			&& $execution->integer_fits_int64() && $result->integer_fits_int64()
			&& !$left instanceof lowered_runtime_argument && !$right instanceof lowered_runtime_argument) {
			$requirements->need('checked-power');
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
		if ($this->requirements?->provides('binary64-arithmetic')
			&& ($op === binary_operator::compare || $result->scalar_kind() === value_kind::floating)
			&& $left instanceof lowered_runtime_argument && $left->kind === 'float64_bits'
			&& $right instanceof lowered_runtime_argument && $right->kind === 'float64_bits') {
			$opcode = self::floating_primitive($op);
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

	/** Concrete and boxed binary64 operands use the same arithmetic primitive after promotion. */
	public static function floating_primitive(binary_operator $op): scalar_opcode
	{
		return match ($op) {
			binary_operator::add => scalar_opcode::float_add,
			binary_operator::subtract => scalar_opcode::float_subtract,
			binary_operator::multiply => scalar_opcode::float_multiply,
			binary_operator::divide, binary_operator::true_divide => scalar_opcode::float_divide,
			binary_operator::remainder => scalar_opcode::float_remainder,
			binary_operator::floor_remainder => scalar_opcode::float_floor_remainder,
			binary_operator::compare => scalar_opcode::float_compare,
			default => throw new \RuntimeException("Missing binary64 operation $op->name"),
		};
	}
}
