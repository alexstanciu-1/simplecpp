<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Boxed locals use the prepared value family for copy, mutation and checked reads. */
trait Lowered_Boxes
{
	private static function box_kind(type_definition $type): ?builtin_drop
	{
		return match ($type) {
			type_mixed::instance() => builtin_drop::mixed,
			type_dynamic::instance() => builtin_drop::dynamic,
			default => null,
		};
	}

	private function box_local(ast_local_declaration $local, builtin_drop $kind): void
	{
		$source = $local->initializer;
		$slot = $this->function->place($kind->value);
		if ($source instanceof ast_collection_expression && !$source->elements) $this->function->define(scalar_opcode::box_container, [$slot]);
		elseif ($source instanceof ast_name_expression && $source->type_def() === $local->type_def()) $this->function->define(scalar_opcode::box_copy, [$slot, $this->reference($source)]);
		elseif ($source->type_def() === type_null::instance()) $this->function->define(scalar_opcode::box_null, [$slot]);
		elseif ($source instanceof ast_float_expression) {
			// Preserve the prepared binary64 exactly through the integer-only immediate representation.
			$bits = unpack('q', pack('d', $source->floating()))[1];
			$this->function->define(scalar_opcode::box_floating, [$slot, $bits]);
		} elseif ($source->type_def() === type_bool::instance()) $this->function->define(scalar_opcode::box_boolean, [$slot, $this->value($source)]);
		elseif ($source->type_def() === type_string::instance()) $this->function->define(scalar_opcode::box_string, [$slot, $this->string_operand($source)]);
		elseif ($source->type_def() === type_int64::instance()) $this->function->define(scalar_opcode::box_integer, [$slot, $this->value($source)]);
		else Scalar_Lowering::unsupported($source);
		$this->locals[spl_object_id($local)] = $slot;
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
	}

	private function box_set(ast_index_assignment $statement): void
	{
		if ($statement->value->type_def() !== type_int64::instance() || !in_array($statement->index->type_def(), [type_string::instance(), type_int64::instance()], true)) Scalar_Lowering::unsupported($statement);
		$this->scoped(function () use ($statement) {
			$slot = $this->reference($statement->receiver);
			$key = $this->hash_key($statement->index);
			$this->function->define($key instanceof scalar_place ? scalar_opcode::box_set : scalar_opcode::box_set_index, [$slot, $key, $this->value($statement->value)]);
		});
	}

	private function box_to_integer(ast_expression $operand): string
	{
		if (!$operand instanceof ast_index_expression) return $this->function->define(scalar_opcode::box_extract, [$this->reference($operand)]);
		if ($operand->index->type_def() === type_int64::instance()) return $this->function->define(scalar_opcode::box_read_index, [$this->reference($operand->receiver), $this->value($operand->index)]);
		if ($operand->index->type_def() !== type_string::instance()) Scalar_Lowering::unsupported($operand);
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $this->function->define(scalar_opcode::box_read, [$this->reference($operand->receiver), $this->hash_key($operand->index)])));
		return $this->function->load($result);
	}
}
