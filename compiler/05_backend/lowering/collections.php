<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select and copy the current element before entering a by-value traversal body. */
trait Lowered_Collections
{
	private function vector_local(ast_local_declaration $local): void
	{
		$source = $local->initializer;
		$place = $this->function->place('vector');
		if ($source instanceof ast_collection_expression) $this->function->define(scalar_opcode::vector_init, [$place]);
		else {
			$from = $this->pack($source);
			if (!$from instanceof scalar_place) Scalar_Lowering::unsupported($source);
			$this->function->define(scalar_opcode::vector_copy, [$place, $from]);
		}
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::vector, $place->name);
		++$this->next_guard;
		if ($source instanceof ast_collection_expression) {
			foreach ($source->elements as $i => $element) {
				if ($source->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
				$this->function->define(scalar_opcode::vector_append, [$place, $this->value($element)]);
			}
		}
		$this->locals[spl_object_id($local)] = $place;
	}

	private function scalar_vector_loop(ast_foreach_statement $s): void
	{
		if ($s->key !== null || $s->keys_only || $s->value::class !== ast_produced_binding::class
			|| $s->destination !== $s->value || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->begin_flow();
		$source = $this->pack($s->source_value);
		$limit = $this->function->define($source instanceof scalar_place ? scalar_opcode::vector_size : scalar_opcode::pack_size, [$source]);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$out = $this->locals[spl_object_id($s->value)] = $this->function->place();
		if ($source instanceof scalar_place) {
			$ready = $this->function->define(scalar_opcode::vector_next, [$source, $position, $limit, $out]);
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		} else {
			$index = $this->function->load($position);
			$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $body, $end);
		}
		$this->function->instructions[] = $body;
		if (isset($index)) {
			$this->function->store($out, $this->function->define(scalar_opcode::pack_at, [$source, $index]));
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		}
		$this->scoped(fn() => $this->statements($s->body->statements));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
