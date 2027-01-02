<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Execute the conversion selected for a cast, argument, initializer or write-back.
 * Stage 3: capture the source once and use its original type until the conversion completes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
trait Lowered_Conversions
{
	/** Apply scalar conversion before passing the operand to a word operation. */
	private function word_operand(type_definition $target, ast_expression $source, int $conversion /** uint16 */): int|string /** int64|string */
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
		if (!in_array($conversion, [value_conversion::identity, value_conversion::integer_widen, value_conversion::integer_proven,
			value_conversion::boolean_integer, value_conversion::integer_checked, value_conversion::numeric_floating,
			value_conversion::integer_boolean, value_conversion::floating_boolean, value_conversion::floating_integer_proven,
			value_conversion::floating_integer_checked], true)) Scalar_Lowering::unsupported($source);
		return $this->convert_word($target, $input, $conversion, $this->numeric_operand_word($source, $conversion, $input));
	}

	/** Admitted integer words already fit signed i64. Preserve the normalized boolean domain at a cast boundary. */
	private function promote_word(int|string $word /** int64|string */, int $conversion /** uint16 */, ?type_definition $input = null): int|string /** int64|string */
	{
		if (($conversion & ~value_conversion::EXTRACT) !== value_conversion::numeric_floating) return $word;
		if ($input?->scalar_kind() === value_kind::boolean) $word = $this->boolean_word($word);
		return $this->function->define(scalar_opcode::integer_to_float, [$word]);
	}

	/** Normalize a captured truth value before an integer or floating consumer observes it. */
	private function boolean_word(int|string $word /** int64|string */): string
	{
		$zero = $this->function->define(scalar_opcode::is_zero, [$word]);
		return $this->function->define(scalar_opcode::is_zero, [$zero]);
	}

	/**
	 * Apply a prepared scalar conversion to one captured word, before adapting the result to any native parameter.
	 * Stage 3: reuse an admitted widened word for both direct and projected operands.
	 */
	#[Migrated('M06')]
	#[Action('integer_widen')]
	#[Consumes(Contract::SEMANTIC_CONVERSION)]
	#[Produces(Contract::PHYSICAL_CONVERSION)]
	private function convert_word(type_definition $target, type_definition $input, int $conversion /** uint16 */,
		int|string $value /** int64|string */): int|string /** int64|string */
	{
		if (in_array($conversion, [value_conversion::identity, value_conversion::integer_widen, value_conversion::integer_proven,
			value_conversion::boolean_integer, value_conversion::numeric_floating], true)) return $this->promote_word($value, $conversion, $input);
		if ($conversion === value_conversion::integer_boolean || $conversion === value_conversion::floating_boolean) {
			// Binary64 has two encodings for zero. All NaNs remain nonzero.
			if ($conversion === value_conversion::floating_boolean) $value = $this->function->define(scalar_opcode::bit_and, [$value, PHP_INT_MAX]);
			return $this->boolean_word($value);
		}
		$descriptor = $conversion === value_conversion::integer_checked && $this->integer_element($target)
			? $this->integer_projection($target) : null;
		$binding = Physical_Resolver::integer_conversion($conversion, $input, $target, $descriptor);
		if ($binding) return $this->apply_integer_conversion($binding, $value);
		if ($input->scalar_kind() === value_kind::floating) $value = new lowered_runtime_argument('float64_bits', $value);
		$body = $target->lower_scalar_conversion($conversion, 'input', source_type: $input);
		$recipe = new cpp_inline_adapter('scalar_conversion', [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::value)],
			$target, "return $body;", false, headers: [...$input->cpp_headers(), ...$target->scalar_conversion_headers($conversion)]);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$value], $out, $target->scalar_kind() === value_kind::floating);
		return $this->function->load($out);
	}

	/** Emit a conversion of an already captured word without evaluating the operand again. */
	private function integer_instruction(scalar_opcode $op, type_definition $type, int|string $word /** int64|string */): string
	{
		$binding = Physical_Resolver::integer_cast($op, $type);
		return $this->apply_integer_conversion($binding, $word);
	}

	/** Check the declared domain before storing at the possibly wider caller stride. */
	private function checked_integer_store(type_definition $target, scalar_place $to, int|string $value /** int64|string */,
		?string $storage = null, bool $destination = false): void
	{
		$binding = Physical_Resolver::integer_cast(scalar_opcode::checked_integer, $target, $this->integer_projection($target),
			$this->integer_element($target));
		$this->apply_integer_conversion($binding, $value, $to, $storage, $destination);
	}

	/** A projected check preserves the word. Deliver it directly when the caller supplied a destination. */
	private function apply_integer_conversion(physical_integer_binding $binding, int|string $value /** int64|string */,
		?scalar_place $to = null, ?string $storage = null, bool $destination = false): int|string /** int64|string */
	{
		if (!$binding->descriptor) {
			if ($to !== null) throw new \LogicException('Expected a projected integer destination');
			return $this->apply_integer_width($binding, $binding->primitive, $value);
		}
		$to ??= $this->function->place('element');
		$word = $this->function->place();
		$this->function->store($word, $value);
		$this->function->instructions[] = new lowered_element($binding->primitive, $to, $word, $binding->descriptor, $destination, storage: $storage);
		return $value;
	}
}
