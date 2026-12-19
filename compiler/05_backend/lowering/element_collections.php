<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fixed scalar results use the normalized call word even for narrow elements. */
final class collection_word_result implements lowered_operation
{
	public function __construct(public private(set) int|string $word)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** A single native entry point per physical table keeps key comparison inside the provider. */
final class table_provider
{
	public const array OPS = ['count', 'empty', 'has', 'read', 'put', 'remove', 'limit', 'next', 'snapshot'];

	public function __construct(public private(set) string $kind)
	{
	}
}

/** Prepared physical leaf. A selected address never survives a structural mutation. */
final class collection_leaf implements lowered_operation
{
	public function __construct(public private(set) string $op, public private(set) scalar_place $receiver,
		public private(set) int|string $index = 0, public private(set) ?scalar_place $key = null,
		public private(set) ?scalar_place $input = null, public private(set) ?scalar_place $output = null,
		public private(set) ?scalar_place $slot = null)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Keep all algorithm control flow and temporary lifetimes in the ordinary function. */
trait Element_Collections
{
	/** Select each checked address before reading the final element. */
	private function collection_access(ast_index_expression $e, scalar_place $out): void
	{
		if ($e->receiver instanceof ast_index_expression) {
			$row = $e->receiver;
			$base = $this->function->temporary_place('element');
			$this->function->instructions[] = new collection_leaf('row', $this->reference($row->receiver), $this->value($row->index), slot: $base);
		} else $base = $this->reference($e->receiver);
		if ($e->receiver->type_def() instanceof hash_type_definition) {
			$this->function->instructions[] = new collection_leaf('read', $base, key: $this->reference($e->index), output: $out);
			return;
		}
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf('slot', $base, $this->value($e->index), slot: $slot);
		$this->function->instructions[] = new lowered_element(element_action::copy, $out, $slot);
	}

	/** Capture a key or index before evaluating the input. Acquire any aliased source before growth. */
	private function collection_statement(ast_statement $s): bool
	{
		if ($s instanceof ast_foreach_statement) {
			$this->element_loop($s);
			return true;
		}
		if ($s instanceof ast_call_statement) {
			$this->scoped(fn() => $this->collection_operation($s->value));
			return true;
		}
		if (!$s instanceof ast_index_assignment && !$s instanceof ast_append_statement) return false;
		$this->scoped(function () use ($s) {
			$base = $this->reference($s->receiver);
			$hash = $s->receiver->type_def() instanceof hash_type_definition;
			$key = $hash ? $this->reference($s->index) : null;
			$index = !$hash && $s instanceof ast_index_assignment ? $this->value($s->index) : 0;
			$input = $s->value instanceof ast_name_expression ? $this->reference($s->value) : $this->element_acquire($s->value);
			if ($hash || $s instanceof ast_append_statement) {
				$this->function->instructions[] = new collection_leaf($hash ? 'put' : 'append', $base, $index, $key, $input);
				return;
			}
			$slot = $this->function->temporary_place('element');
			$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot);
			$this->function->instructions[] = new lowered_element(element_action::replace, $slot, $input);
		});
		return true;
	}

	/** Count and presence do not acquire a copy of the value. */
	private function collection_operation(ast_call_expression $call): int|string
	{
		$base = $call->receiver ?? $call->arguments[0];
		$args = $call->receiver ? $call->arguments : [];
		$receiver = $this->reference($base);
		$key = $args && $base->type_def() instanceof hash_type_definition ? $this->reference($args[0]) : null;
		$index = $args && !$key ? $this->value($args[0]) : 0;
		$input = isset($args[1]) ? $this->element_acquire($args[1]) : null;
		$out = $call->type_def() === type_void::instance() ? null : $this->function->place();
		$this->function->instructions[] = new collection_leaf($call->name, $receiver, $index, $key, $input, $out);
		return $out ? $this->function->load($out) : 0;
	}

	/** Advance against a fixed limit. A value binding snapshots its slot before the body runs. */
	private function element_loop(ast_foreach_statement $s): void
	{
		$this->begin_flow();
		$base = $this->reference($s->source_value);
		$hash = $s->source_value->type_def() instanceof hash_type_definition;
		$position = $this->function->place();
		$limit = $this->function->place();
		$this->function->store($position, 0);
		$this->function->instructions[] = new collection_leaf($hash ? 'limit' : 'count', $base, output: $limit);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('advance');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$bound = $this->function->load($limit);
		$slot = $this->function->temporary_place('element');
		$ready = $this->function->place();
		$key = $hash && $s->key && $this->function->signature->shared->key_snapshot ? $this->function->place('element') : null;
		$snapshot = $hash && !$key && !$s->value instanceof ast_writable_element ? $this->function->place('element') : null;
		$this->function->instructions[] = new collection_leaf($snapshot ? 'snapshot' : 'next', $base, $bound, $position, $key,
			output: $ready, slot: $snapshot ?? $slot);
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $slot, $index, $hash, $snapshot, $key) {
			if ($key) {
				$this->locals[spl_object_id($s->key)] = $key;
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('d1'), $key);
				++$this->next_guard;
			}
			if (!$hash && $s->key !== null) $this->initialize($s->key, $index);
			$item = $slot;
			if (!$s->value instanceof ast_writable_element) {
				$item = $snapshot ?? $this->function->place('element');
				if (!$snapshot) $this->function->instructions[] = new lowered_element(element_action::copy, $item, $slot);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('d0'), $item);
				++$this->next_guard;
			}
			$this->locals[spl_object_id($s->value)] = $item;
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
