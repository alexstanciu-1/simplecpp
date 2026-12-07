<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Evaluate written operands before binding their results to positional ABI slots. */
trait Scalar_Calls
{
	private function pack(ast_expression $source): string
	{
		if (!$source instanceof ast_name_expression || $source->type_def() !== type_vector_int64::instance()) Scalar_Lowering::unsupported($source);
		$slot = $this->locals[spl_object_id($source->local_def())] ?? null;
		if (!is_string($slot)) Scalar_Lowering::unsupported($source);
		return $slot;
	}

	/** Construct a pack from a typed literal or snapshot existing vector storage. */
	private function pack_snapshot(ast_expression $source): string
	{
		if ($source::class !== ast_collection_expression::class) {
			return $this->function->define(scalar_opcode::pack_copy, [$this->pack($source)]);
		}
		$elements = [];
		foreach ($source->elements as $i => $element) {
			if ($source->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
			$elements[] = $this->value($element);
		}
		return $this->function->define(scalar_opcode::pack, $elements);
	}

	/** Consume prepared labels and defaults. Unpacking takes a private snapshot at its written position. */
	private function call(ast_call_expression $site): string|scalar_place
	{
		if ($site->receiver !== null || $site->callable_binding() !== null) Scalar_Lowering::unsupported($site);
		if ($site->cardinality === collection_cardinality::count) {
			return $this->function->define(scalar_opcode::pack_size, [$this->pack($site->arguments[0])]);
		}
		$callee = $site->implementation();
		if ($callee instanceof runtime_function && $callee->name() === 'cli_argc' && !$site->arguments) {
			return $this->function->define(scalar_opcode::argument_count, []);
		}
		if (!$callee instanceof ast_function_declaration || ($callee->parent instanceof ast_method_owner && !$callee->is_static)) Scalar_Lowering::unsupported($site);
		$signature = $this->signatures[spl_object_id($callee)] ?? Scalar_Lowering::unsupported($site);
		foreach ($signature->records as $type) $this->function->layouts += $this->declarations->required_layouts[$type] ?? Scalar_Lowering::unsupported($site);
		if ($signature->output !== 'i64') $this->function->layouts += $this->declarations->required_layouts[$signature->output] ?? Scalar_Lowering::unsupported($site);
		$tail = $signature->variadic;
		$args = [];
		$elements = [];
		foreach ($site->arguments as $i => $operand) {
			if ($site->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($operand);
			$slot = $site->named->slots[$i] ?? $i;
			if (($site->unpacked ?? false) && $i === count($site->arguments) - 1) {
				$args[$tail] = $this->pack_snapshot($operand);
			} elseif ($tail !== null && $slot >= $tail) {
				$elements[] = $this->value($operand);
			} else {
				$args[$slot] = $signature->inputs[$slot] === 'value' ? $this->value($operand) : $this->reference($operand);
			}
		}
		if ($tail !== null && !isset($args[$tail])) $args[$tail] = $this->function->define(scalar_opcode::pack, $elements);
		$ordered = [];
		foreach ($signature->inputs as $i => $_) {
			if (isset($args[$i])) $ordered[] = $args[$i];
			elseif (isset($signature->defaults[$i])) $ordered[] = $signature->defaults[$i];
			else Scalar_Lowering::unsupported($site);
		}
		$result = $this->function->define(scalar_opcode::call, $ordered, $signature);
		return $signature->return_origin !== null ? new scalar_place($result, $signature->output) : $result;
	}
}
