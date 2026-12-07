<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline record and nested-vector storage operations. An indexed selection designates a checked slot. */
enum sequence_action: string
{
	case initialize = 'init';
	case copy = 'copy';
	case select = 'slot';
	case append = 'append';
	case set = 'set';
}

/** The item layout determines the lifetime operation for each typed slot. */
final readonly class lowered_sequence_op implements lowered_operation
{
	public function __construct(public sequence_action $action, public string $element, public ?lowered_destructor $drop,
		public scalar_place $container, public ?scalar_place $item = null, public int|string $index = 0)
	{
	}

	public function may_throw(): bool
	{
		return $this->action !== sequence_action::initialize;
	}
}

/** Lower checked selections and independent copies at application vector boundaries. */
trait Lowered_Sequences
{
	private function sequence_type(vector_type_definition $type): string
	{
		$element = $type->element_type;
		if ($element === type_vector_int64::instance()) return 'vector';
		if ($element instanceof vector_type_definition) return 'sequence';
		if (!$element instanceof record_type_definition) throw new \RuntimeException("Unsupported vector element: $element->name");
		$layout = $this->declarations->layout($element, $this->function, true);
		if (in_array('shared', $layout->fields, true) || !$layout->fields) Scalar_Lowering::unsupported($element->declaration);
		return $layout->name;
	}

	private function sequence_op(sequence_action $action, vector_type_definition $type, scalar_place $container,
		?scalar_place $item = null, int|string $index = 0): void
	{
		$element = $this->sequence_type($type);
		$drop = $type->element_type instanceof record_type_definition ? ($this->declarations->destructors[$type->element_type->declaration->name()] ?? null) : null;
		if ($drop !== null) $this->function->destructors[$element] = $drop;
		if ($drop !== null && in_array($action, [sequence_action::append, sequence_action::set], true)) {
			$argument = $this->function->place($element);
			$this->function->store($argument, $this->function->load($item));
			$item = $argument;
		}
		$this->function->instructions[] = new lowered_sequence_op($action, $element, $drop, $container, $item, $index);
	}

	private function sequence_source(ast_expression $e): scalar_place
	{
		if (!$e instanceof ast_index_expression) return $this->reference($e);
		$type = $e->receiver->type_def();
		if (!$type instanceof vector_type_definition || $type === type_vector_int64::instance()) Scalar_Lowering::unsupported($e);
		$base = $this->sequence_source($e->receiver);
		$result = $this->function->temporary_place($this->sequence_type($type));
		$this->sequence_op(sequence_action::select, $type, $base, $result, $this->value($e->index));
		return $result;
	}

	/** The published record survives successive advances and is destroyed once, even on break or throw. */
	private function record_vector_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$record = $type->element_type;
		if (!$record instanceof record_type_definition
			|| $s->keys_only || $s->destination !== $s->value || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->begin_flow();
		$table = $this->sequence_source($s->source_value);
		$limit = $this->function->define(scalar_opcode::sequence_size, [$table]);
		$position = $this->function->place();
		$this->function->store($position, 0);
		if ($s->value instanceof ast_writable_element) {
			$this->writable_record_loop($s, $type, $table, $position, $limit);
			return;
		}
		$enter = $this->label('nonempty');
		$end = $this->label('exhausted');
		$this->function->instructions[] = new lowered_branch('ne', $limit, 0, $enter, $end);
		$this->function->instructions[] = $enter;
		$this->scoped(function () use ($s, $type, $record, $table, $limit, $position) {
			$id = spl_object_id($s);
			$next = $this->continues[$id] = $this->label('advance');
			$done = $this->breaks[$id] = $this->label('done');
			$body = $this->label('item');
			$output = $this->function->place($this->sequence_type($type));
			$drop = $this->declarations->destructors[$record->declaration->name()] ?? null;
			// The first checked selection precedes activation of the output lifetime.
			$this->publish_record_element($type, $table, 0, $output);
			if ($drop !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $output);
				++$this->next_guard;
			}
			$this->jump($body);
			$this->function->instructions[] = $next;
			$this->scoped(function () use ($position, $limit, $table, $done, $type, $output) {
				$index = $this->function->load($position);
				$check = $this->label('check_size');
				$select = $this->label('select');
				$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
				$this->function->instructions[] = $check;
				$size = $this->function->define(scalar_opcode::sequence_size, [$table]);
				$this->function->instructions[] = new lowered_branch('slt', $index, $size, $select, $done);
				$this->function->instructions[] = $select;
				$this->publish_record_element($type, $table, $index, $output);
			});
			$this->jump($body);
			$this->function->instructions[] = $body;
			$this->scoped(function () use ($s, $position, $output) {
				$index = $this->function->load($position);
				if ($s->key !== null) $this->initialize($s->key, $index);
				$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
				$this->locals[spl_object_id($s->value)] = $output;
				$this->statements($s->body->statements);
			});
			$this->jump($next);
			$this->function->instructions[] = $done;
			unset($this->breaks[$id], $this->continues[$id]);
		});
		$this->jump($end);
		$this->function->instructions[] = $end;
	}

	/** Preparation protects the wrapper against relocation for the lifetime of this binding. */
	private function writable_record_loop(ast_foreach_statement $s, vector_type_definition $type, scalar_place $table,
		scalar_place $position, string $limit): void
	{
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('advance');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $type, $table, $position, $index) {
			if ($s->key !== null) $this->initialize($s->key, $index);
			$slot = $this->function->temporary_place($this->sequence_type($type));
			$this->sequence_op(sequence_action::select, $type, $table, $slot, $index);
			$this->locals[spl_object_id($s->value)] = $slot;
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			$this->statements($s->body->statements);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	private function publish_record_element(vector_type_definition $type, scalar_place $table, int|string $index,
		scalar_place $output): void
	{
		$slot = $this->function->temporary_place($output->type);
		$this->sequence_op(sequence_action::select, $type, $table, $slot, $index);
		$value = $this->function->load($slot);
		$this->function->store($output, $value);
	}

	private function sequence_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$src = $local->initializer;
		$slot = $this->function->place('sequence');
		if ($src instanceof ast_collection_expression) $this->sequence_op(sequence_action::initialize, $type, $slot);
		else $this->sequence_op(sequence_action::copy, $type, $slot, $this->sequence_source($src));
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
		++$this->next_guard;
		if ($src instanceof ast_collection_expression) {
			foreach ($src->elements as $i => $element) {
				if ($src->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
				$this->sequence_op(sequence_action::append, $type, $slot, $this->sequence_source($element));
			}
		}
		$this->locals[spl_object_id($local)] = $slot;
	}
}
