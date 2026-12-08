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
		$type = $source->type_def();
		$this->begin_flow();
		$borrowed = $source instanceof ast_name_expression && ($type === type_vector_int64::instance()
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
		if ($type instanceof generator_type_definition) $this->cursor_loop($s);
		elseif (($next = $type->iteration()?->iteration_method()) !== null) $this->iterator_method_loop($s, $next);
		elseif ($type instanceof segment_type && $type->key !== null) $this->hash_segment_loop($s, $type);
		elseif (self::box_kind($type) !== null) $this->box_loop($s);
		elseif ($type instanceof fixed_array_type) $this->fixed_loop($s);
		elseif ($type === type_vector_int64::instance()) {
			$table = $source instanceof ast_await_expression || $source instanceof ast_call_expression || $source instanceof ast_collection_expression
				? $this->scalar_collection_operand($source) : $this->pack($source);
			$this->scalar_vector_loop($s, $table);
		} elseif ($type === type_vector_string::instance()) $this->string_vector_loop($s);
		elseif ($type instanceof vector_type_definition) $this->record_vector_loop($s);
		elseif ($type instanceof hash_type_definition) $this->hash_loop($s);
		else Scalar_Lowering::unsupported($s);
	}
}
