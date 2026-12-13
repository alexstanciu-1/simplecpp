<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the prepared traversal and enclose its source and loop-wide temporaries in one lifetime. */
trait Lowered_Foreach
{
	/** Borrow a named source directly when neither source selection nor iteration needs a loop-wide guard. */
	private function foreach_statement(ast_foreach_statement $s): void
	{
		$source = $s->source_value;
		$type = $s->result_payload_type ?? $source->member_type();
		$this->begin_flow();
		$borrowed = $source->member_borrow === null && $source instanceof ast_name_expression && ($type === type_vector_int64::instance()
			|| ($type instanceof segment_type && $type->key !== null)
			|| ($type instanceof generator_type_definition && $type->iteration_key_type() !== type_string::instance()
				&& $type->iteration_value_type() === type_int64::instance()));
		if ($borrowed) $this->traverse($s, $type);
		else $this->scoped(fn() => $this->traverse($s, $type));
	}

	/** The chosen traversal owns its cursor, element bindings and per-iteration cleanup. */
	private function traverse(ast_foreach_statement $s, type_definition $type): void
	{
		$source = $s->source_value;
		if ($source->member_borrow !== null && self::nullable_native_vector($source->type_def())) {
			$select = $this->nullable_vector_selector($source);
			$table = $select();
			if ($type === type_vector_int64::instance()) $this->scalar_vector_loop($s, $table, $select);
			else $this->string_vector_loop($s, $table, $select);
		} elseif ($source->member_borrow !== null && self::nullable_hash($source->type_def())) {
			$this->nullable_hash_loop($s);
		} elseif ($source->member_borrow !== null && ($kind = self::owner_optional($source->type_def())) !== null) {
			$slot = $this->optional_operand($source, $kind, value_conversion::identity);
			$select = fn() => $this->optional_collection_payload($slot);
			if ($type instanceof vector_type_definition) $this->sequence_loop($s, $select);
			else $this->hash_loop($s, $select);
		} elseif ($type instanceof generator_type_definition) $this->cursor_loop($s);
		elseif (($next = $type->iteration()?->iteration_method()) !== null) $this->iterator_method_loop($s, $next);
		elseif ($type instanceof segment_type && $type->key !== null) $this->hash_segment_loop($s, $type);
		elseif (self::box_kind($type) !== null) $this->box_loop($s);
		elseif ($type instanceof fixed_array_type || $type instanceof constant_table_type) $this->fixed_loop($s);
		elseif ($type === type_vector_int64::instance()) {
			$table = $source instanceof ast_await_expression || $source instanceof ast_call_expression || $source instanceof ast_collection_expression
				? $this->scalar_collection_operand($source) : $this->pack($source);
			$this->scalar_vector_loop($s, $table);
		} elseif ($type === type_vector_string::instance()) $this->string_vector_loop($s);
		elseif ($type instanceof vector_type_definition) $this->sequence_loop($s);
		elseif ($type instanceof weak_key_map_type) $this->weak_identity_loop($s, $type);
		elseif ($type instanceof hash_type_definition) $this->hash_loop($s);
		else Scalar_Lowering::unsupported($s);
	}

	/** Snapshot weak identities once. Each visited owner lives only for the current loop body. */
	private function weak_identity_loop(ast_foreach_statement $s, weak_key_map_type $type): void
	{
		if ($s->keys_only || $s->value instanceof ast_writable_element || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$table = $this->collection_place($s->source_value);
		$cursor = $this->function->place('hash_identity_cursor');
		$this->function->define(scalar_opcode::hash_begin_live, [$table, $cursor]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::hash_identity_cursor, $cursor);
		++$this->next_guard;
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$this->scoped(function () use ($s, $type, $table, $cursor, $end) {
			$value = $this->function->place($type->iteration_value_type() instanceof shared_record_type_definition ? 'shared' : 'i64');
			$args = [$table, $cursor, $value];
			if ($s->key !== null) $args[] = $this->locals[spl_object_id($s->key)] = $this->function->place('shared');
			foreach (array_slice($args, 2) as $slot) if ($slot->type === 'shared') {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $slot);
				++$this->next_guard;
			}
			$ready = $this->function->define(scalar_opcode::hash_next_live, $args);
			$body = $this->label('item');
			$miss = $this->label('miss');
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $miss);
			$this->function->instructions[] = $miss;
			$this->jump($end);
			$this->function->instructions[] = $body;
			$this->locals[spl_object_id($s->value)] = $value;
			$this->publish_iteration_value($s, $value);
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

}
