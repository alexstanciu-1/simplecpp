<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline record and nested-vector storage operations. An indexed selection designates a checked slot. */
enum sequence_action: string
{
	case initialize = 'init';
	case copy = 'copy';
	case replace = 'replace';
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
		return !in_array($this->action, [sequence_action::initialize, sequence_action::replace], true);
	}
}

/** Lower checked selections and independent copies at application vector boundaries. */
trait Lowered_Sequences
{
	private function sequence_type(vector_type_definition $type): string
	{
		$element = $type->element_type;
		if ($element instanceof shared_record_type_definition) return 'shared';
		if ($element === type_vector_int64::instance()) return 'vector';
		if ($element instanceof vector_type_definition) return 'sequence';
		if (!$element instanceof record_type_definition) throw new \RuntimeException("Unsupported vector element: $element->name");
		$layout = $this->declarations->layout($element, $this->function, true);
		if (!$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($element->declaration);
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

	private function write_sequence_item(sequence_action $action, vector_type_definition $type, scalar_place $base,
		ast_expression $value, int|string $index = 0): void
	{
		if ($type->element_type instanceof shared_record_type_definition) {
			// A checked write or a reallocating append must keep its argument alive independently.
			$this->scoped(function () use ($action, $type, $base, $value, $index) {
				$item = $this->owner_snapshot(builtin_drop::shared, $value);
				$this->sequence_op($action, $type, $base, $item, $index);
			});
			return;
		}
		$this->sequence_op($action, $type, $base, $this->sequence_source($value), $index);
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
				$this->block_statements($s->body);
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
			$this->block_statements($s->body);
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

	/** Resolve the callback and its captured operands once before traversal. */
	private function record_callback(ast_expression $callback): array
	{
		$closure = $callback instanceof ast_lambda_expression ? $this->closure($callback)
			: ($callback instanceof ast_name_expression && $callback->type_def() instanceof lambda_type_definition ? $this->locals[spl_object_id($callback->local_binding())] : null);
		if ($closure === null && !$callback instanceof ast_callable_reference) Scalar_Lowering::unsupported($callback);
		$signature = $closure?->entry ?? $this->function->signatures[$this->callback_operand($callback)->name];
		$captures = $closure?->captures ?? [];
		return [$signature, $captures];
	}

	/** Select the live vector and evaluate captures in written argument order. */
	private function record_transform_operands(ast_call_expression $site, int $source_index): array
	{
		foreach ($site->arguments as $i => $argument) {
			if (($site->named->slots[$i] ?? $i) !== $source_index) {
				[$signature, $captures] = $this->record_callback($argument);
			} elseif ($argument instanceof ast_field_expression && $argument->receiver->type_def() instanceof shared_record_type_definition) {
				$type = $argument->receiver->type_def();
				$owner = $this->owner_snapshot(builtin_drop::shared, $argument->receiver);
				$base = $this->function->require_owner($owner, $this->declarations->layout($type->payload, $this->function, true));
				$source = $this->function->field($base, $argument->field);
			} elseif ($argument->type_def() !== type_vector_int64::instance()) {
				$source = $this->sequence_source($argument);
			} elseif ($argument instanceof ast_name_expression) {
				$source = $this->pack($argument);
				if (!$source instanceof scalar_place) Scalar_Lowering::unsupported($argument);
			} else {
				$source = $this->function->place('vector');
				$this->initialize_vector($source, $argument);
			}
		}
		return [$source, $signature, $captures];
	}

	/** Map each visited integer into fresh application-record storage. */
	private function map_record_vector(ast_call_expression $site, collection_transform_function $fn, vector_type_definition $type, scalar_place $result): void
	{
		$source_index = $fn->name() === 'array_map' ? 1 : 0;
		if ($fn->parameters[$source_index] !== type_vector_int64::instance() || !$type->element_type instanceof record_type_definition) Scalar_Lowering::unsupported($site);
		[$input, $signature, $captures] = $this->record_transform_operands($site, $source_index);
		$limit = $this->function->define(scalar_opcode::vector_size, [$input]);
		$position = $this->function->place();
		$item = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('map_next');
		$body = $this->label('map_record');
		$done = $this->label('map_done');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::vector_next, [$input, $position, $limit, $item]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $done);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($signature, $captures, $item, $type, $result) {
			$record = $this->function->place($this->sequence_type($type));
			$this->function->store($record, $this->function->define(scalar_opcode::call, [$this->function->load($item), ...$captures], $signature));
			$drop = $this->declarations->destructors[$type->element_type->declaration->name()] ?? null;
			if ($drop !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $record);
				++$this->next_guard;
			}
			$this->sequence_op(sequence_action::append, $type, $result, $record);
		});
		$this->jump($test);
		$this->function->instructions[] = $done;
	}

	/** Visit a live record vector, keeping one iteration output across predicate calls. */
	private function record_transform(ast_call_expression $site, collection_transform_function $fn, vector_type_definition $type, scalar_place $result): void
	{
		if (!$fn->filter) {
			$this->map_record_vector($site, $fn, $type, $result);
			return;
		}
		if ($fn->parameters[0] !== $type || count($fn->parameters) !== 2) Scalar_Lowering::unsupported($site);
		[$source, $signature, $captures] = $this->record_transform_operands($site, 0);
		$limit = $this->function->define(scalar_opcode::sequence_size, [$source]);
		$start = $this->label('filter_first');
		$end = $this->label('filter_done');
		$this->function->instructions[] = new lowered_branch('ne', $limit, 0, $start, $end);
		$this->function->instructions[] = $start;
		$this->scoped(function () use ($type, $source, $signature, $captures, $limit, $result) {
			$item = $this->function->place($this->sequence_type($type));
			$this->publish_record_element($type, $source, 0, $item);
			if (($drop = $this->function->destructors[$item->type] ?? null) !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $item);
				++$this->next_guard;
			}
			$position = $this->function->place();
			$this->function->store($position, 0);
			$visit = $this->label('predicate');
			$keep = $this->label('keep');
			$next = $this->label('advance');
			$check = $this->label('check_size');
			$read = $this->label('read');
			$done = $this->label('exhausted');
			$this->function->instructions[] = $visit;
			$accepted = $this->function->define(scalar_opcode::call, [$this->function->load($item), ...$captures], $signature);
			$this->function->instructions[] = new lowered_branch('ne', $accepted, 0, $keep, $next);
			$this->function->instructions[] = $keep;
			$this->scoped(fn() => $this->sequence_op(sequence_action::append, $type, $result, $item));
			$this->jump($next);
			$this->function->instructions[] = $next;
			$index = $this->function->define(scalar_opcode::add, [$this->function->load($position), 1]);
			$this->function->store($position, $index);
			$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
			$this->function->instructions[] = $check;
			$this->scoped(function () use ($source, $index, $read, $done) {
				$size = $this->function->define(scalar_opcode::sequence_size, [$source]);
				$this->function->instructions[] = new lowered_branch('slt', $index, $size, $read, $done);
			});
			$this->function->instructions[] = $read;
			$this->scoped(fn() => $this->publish_record_element($type, $source, $index, $item));
			$this->jump($visit);
			$this->function->instructions[] = $done;
		});
		$this->jump($end);
		$this->function->instructions[] = $end;
	}

	private function sequence_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$src = $local->initializer;
		$slot = $this->function->place('sequence');
		$transform = $src instanceof ast_call_expression ? $src->runtime_binding() : null;
		if ($src instanceof ast_collection_expression || $transform instanceof collection_transform_function) $this->sequence_op(sequence_action::initialize, $type, $slot);
		else $this->sequence_op(sequence_action::copy, $type, $slot, $this->sequence_source($src));
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
		++$this->next_guard;
		if ($transform instanceof collection_transform_function) {
			$this->scoped(fn() => $this->record_transform($src, $transform, $type, $slot));
		} elseif ($src instanceof ast_collection_expression) {
			foreach ($src->elements as $i => $element) {
				if ($src->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
				$this->write_sequence_item(sequence_action::append, $type, $slot, $element);
			}
		}
		$this->locals[spl_object_id($local)] = $slot;
	}
}
