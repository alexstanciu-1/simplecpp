<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Borrow the selected integer in a protected vector or an owned variadic pack. */
final readonly class lowered_vector_binding implements lowered_operation
{
	public function __construct(public scalar_place|string $source, public string $index, public scalar_place $slot) {}
	public function may_throw(): bool { return true; }
}

/** Select and copy the current element before entering a by-value traversal body. */
trait Lowered_Collections
{
	private function vector_local(ast_local_declaration $local): void
	{
		$place = $this->function->place('vector');
		$this->initialize_vector($place, $local->initializer);
		$this->locals[spl_object_id($local)] = $place;
	}

	private function initialize_vector(scalar_place $place, ast_expression $source): void
	{
		$hash_read = $source instanceof ast_index_expression && $source->receiver->type_def() instanceof hash_type_definition;
		if ($hash_read || $source instanceof ast_collection_expression) $this->function->define(scalar_opcode::vector_init, [$place]);
		else {
			$from = $source instanceof ast_index_expression ? $this->sequence_source($source) : $this->pack($source);
			if (!$from instanceof scalar_place) Scalar_Lowering::unsupported($source);
			$this->function->define(scalar_opcode::vector_copy, [$place, $from]);
		}
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::vector, $place);
		++$this->next_guard;
		if ($hash_read) $this->hash_read_into($source, $place);
		if ($source instanceof ast_collection_expression) {
			foreach ($source->elements as $i => $element) {
				if ($source->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
				$this->function->define(scalar_opcode::vector_append, [$place, $this->value($element)]);
			}
		}
	}

	private function scalar_vector_loop(ast_foreach_statement $s): void
	{
		if ($s->keys_only || $s->destination !== $s->value || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->begin_flow();
		$source = $this->pack($s->source_value);
		$writable = $s->value instanceof ast_writable_element;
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
		$index ??= null;
		$this->scoped(function () use ($s, $source, $position, $writable, $out, $index) {
			if ($index !== null) {
				if (!$writable) $this->function->store($out, $this->function->define(scalar_opcode::pack_at, [$source, $index]));
				$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			}
			if ($s->key !== null || $writable) {
				$current = $this->function->define(scalar_opcode::subtract, [$this->function->load($position), 1]);
				if ($s->key !== null) $this->initialize($s->key, $current);
				if ($writable) {
					$slot = $this->function->temporary_place('i64');
					$this->function->instructions[] = new lowered_vector_binding($source, $current, $slot);
					$this->locals[spl_object_id($s->value)] = $slot;
				}
			}
			$this->statements($s->body->statements);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
