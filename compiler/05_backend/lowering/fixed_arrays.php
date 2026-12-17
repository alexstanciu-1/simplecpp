<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline byte arrays have a logical bound per dimension and a physical stride per element. */
trait Lowered_Fixed_Arrays
{
	/** One checked reader is shared by direct indexing and ordered traversal. */
	private function constant_table_source(ast_expression $receiver): lowered_constant_table
	{
		if ($receiver instanceof ast_qualified_data) $this->discard_static_qualifier($receiver->receiver);
		$key = $receiver->declaration()->symbol_key();
		$table = $this->declarations->constant_tables[$key];
		$this->function->constants[$key] = $table->dump();
		return $table;
	}

	private function constant_table_read(lowered_constant_table $table, int|string $index, scalar_place $out): lowered_runtime_call
	{
		$recipe = $table->reader;
		return new lowered_runtime_call($recipe->pattern, $recipe->headers[0], [new lowered_runtime_argument('int', $index)], $out, adapter: new lowered_native_adapter($recipe));
	}

	private function fixed_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$place = $this->function->place('bytes_' . $type->bytes);
		$this->fixed_initialize($place, $type, $local->initializer);
		$this->locals[spl_object_id($local)] = $place;
	}

	/** Populate fixed storage from the resolved initializer. */
	private function fixed_initialize(scalar_place $place, fixed_array_type $type, ast_expression $source): void
	{
		if ($source instanceof ast_struct_default) {
			$this->function->define(scalar_opcode::bytes_zero, [$place, $type->bytes]);
			return;
		}
		if (!$source instanceof ast_collection_expression) {
			$this->function->define(scalar_opcode::bytes_copy, [$place, $this->fixed_source($source), $type->bytes]);
			return;
		}
		foreach ($source->elements as $i => $element) {
			$slot = $this->fixed_element($place, $type, $i);
			if ($type->element instanceof fixed_array_type) $this->fixed_initialize($slot, $type->element, $element);
			else $this->function->define(scalar_opcode::byte_store, [$slot, $this->word_operand($type->element, $element, $source->element_conversion($i))]);
		}
		if (!$source->elements) $this->function->define(scalar_opcode::bytes_zero, [$place, $type->bytes]);
	}

	/** Select addressable storage for a fixed-array operand. */
	private function fixed_source(ast_expression $e): scalar_place
	{
		if ($e instanceof ast_field_expression && $e->receiver->type_def() instanceof shared_record_type_definition) {
			$owner = $this->owner_snapshot(builtin_drop::shared, $e->receiver);
			$base = $this->function->require_owner($owner, $this->declarations->layout($e->receiver->type_def()->payload, $this->function, true));
			return $this->function->field($base, $e->field);
		}
		if (!$e instanceof ast_index_expression) return $this->reference($e);
		return $this->fixed_element($this->fixed_source($e->receiver), $e->receiver->type_def(), $this->value($e->index));
	}

	/** Select the receiver once, then publish an independent byte or row before entering the body. */
	private function fixed_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$table = $type instanceof constant_table_type ? $this->constant_table_source($s->source_value) : null;
		$base = $table === null ? $this->fixed_source($s->source_value) : null;
		$element = $type->element;
		$binding = spl_object_id($s->destination);
		$out = $this->locals[$binding] ??= $this->function->place($element instanceof fixed_array_type ? 'bytes_' . $element->bytes : ($element === type_string::instance() ? 'string' : 'i64'));
		if (!$out instanceof scalar_place || !in_array($s->conversion, [value_conversion::identity, value_conversion::integer_widen], true)) Scalar_Lowering::unsupported($s);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $type->extent, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($base, $table, $type, $index, $element, $out, $s, $position) {
			if ($table !== null) {
				$this->function->instructions[] = $this->constant_table_read($table, $index, $out);
				if ($element === type_string::instance()) {
					$this->function->instructions[] = lowered_cleanup_local::owned_storage($out);
					++$this->next_guard;
				}
			} else {
				$slot = $this->fixed_element($base, $type, $index);
				if ($element instanceof fixed_array_type) $this->function->define(scalar_opcode::bytes_copy, [$out, $slot, $element->bytes]);
				else $this->function->store($out, $this->function->define(scalar_opcode::byte_load, [$slot]));
			}
			if ($s->key !== null) $this->initialize($s->key, $index);
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	private function fixed_element(scalar_place $base, fixed_array_type $type, int|string $index): scalar_place
	{
		$stride = $type->element instanceof fixed_array_type ? $type->element->bytes : 1;
		$id = $this->function->define(scalar_opcode::bytes_index, [$base, $index, $type->extent, $stride]);
		return new scalar_place($id, 'bytes_' . $stride);
	}
}
