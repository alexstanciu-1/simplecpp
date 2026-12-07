<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A synchronous writable traversal holds a checked borrow of the selected physical slot. */
final readonly class lowered_hash_binding implements lowered_operation
{
	public function __construct(public scalar_place $table, public scalar_place $position, public scalar_place $slot) {}
	public function may_throw(): bool { return true; }
}

/** Concrete scalar hash operations. A writable traversal binding retains its key and reloads the value on access. */
trait Lowered_Hashes
{
	private function hash_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$value = $type->value_type;
		$key = $type->key_type;
		$kind = match (true) {
			$key instanceof shared_record_type_definition && $value === type_int64::instance() => builtin_drop::hash_owner,
			$key === type_int64::instance() && $value instanceof record_type_definition => builtin_drop::hash_record,
			$key === type_int64::instance() && $value instanceof hash_type_definition
				&& $value->key_type === type_int64::instance() && $value->value_type === type_int64::instance() => builtin_drop::hash_nested,
			$key === type_int64::instance() && $value === type_vector_int64::instance() => builtin_drop::hash_vector,
			$key === type_int64::instance() && $value === type_int64::instance() => builtin_drop::hash_int64,
			$key === type_string::instance() && $value === type_int64::instance() => builtin_drop::hash_string,
			default => Scalar_Lowering::unsupported($local),
		};
		if ($kind === builtin_drop::hash_record) {
			$layout = $this->declarations->layout($value, $this->function, true);
			$drop = $this->declarations->destructors[$value->declaration->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$layout->name] = $drop;
			if ($value->declaration->kind !== record_kind::structure
				|| !$layout->fields || array_diff($layout->fields, ['i64'])) Scalar_Lowering::unsupported($local);
		}
		$slot = $this->function->place($kind->value);
		$this->initialize_hash($slot, $kind, $local->initializer);
		$this->locals[spl_object_id($local)] = $slot;
	}

	private function initialize_hash(scalar_place $slot, builtin_drop $kind, ast_expression $src): void
	{
		$read = $src instanceof ast_index_expression && $src->receiver->type_def() instanceof hash_type_definition;
		if ($read || $src instanceof ast_keyed_collection_expression || ($src instanceof ast_collection_expression && !$src->elements)) $this->function->define(scalar_opcode::hash_init, [$slot]);
		elseif ($src instanceof ast_name_expression) $this->function->define(scalar_opcode::hash_copy, [$slot, $this->reference($src)]);
		else Scalar_Lowering::unsupported($src);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($read) $this->hash_read_into($src, $slot);
		if ($src instanceof ast_keyed_collection_expression) $this->scoped(function () use ($src, $slot, $kind) {
			$entries = [];
			foreach ($src->entries as $entry) {
				if ($entry->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($entry);
				$key = $this->hash_key($entry->key);
				$expr = $entry->value;
				if ($kind === builtin_drop::hash_vector) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $expr);
				} elseif ($kind === builtin_drop::hash_nested) {
					$value = $this->function->place('hash_int64');
					$this->initialize_hash($value, builtin_drop::hash_int64, $expr);
				} elseif ($kind === builtin_drop::hash_record) {
					$value = $this->function->place($this->declarations->layout($expr->type_def(), $this->function, true)->name);
					$this->initialize_record($value, $expr);
					if (isset($this->function->destructors[$value->type])) {
						$this->function->instructions[] = new lowered_cleanup_local($this->function->destructors[$value->type], $value);
						++$this->next_guard;
					}
				} else $value = $this->value($expr);
				$entries[] = [$slot, $key, $value];
			}
			if ($kind === builtin_drop::hash_record && isset($this->function->destructors[$entries[0][2]->type])) {
				// Build after staging so partial destination entries unwind before the input.
				$building = $this->function->place($kind->value);
				$this->function->define(scalar_opcode::hash_init, [$building]);
				$this->function->instructions[] = new lowered_cleanup_local($kind, $building);
				++$this->next_guard;
				$this->function->define(scalar_opcode::hash_reserve, [$building, count($entries)]);
				foreach ($entries as [, $key, $value]) {
					$this->function->define(scalar_opcode::hash_absent, [$building, $key]);
					$this->function->define(scalar_opcode::hash_insert_record, [$building, $key, $value]);
				}
				$this->function->define(scalar_opcode::hash_take, [$slot, $building]);
				return;
			}
			foreach ($entries as $args) {
				$this->function->define(scalar_opcode::hash_absent, [$slot, $args[1]]);
				$this->function->define(scalar_opcode::hash_set, $args);
			}
		});
	}

	private function hash_key(ast_expression $e): scalar_place|int|string
	{
		if ($e->type_def() instanceof shared_record_type_definition) return $this->owner_snapshot(builtin_drop::shared, $e);
		if ($e->type_def() === type_int64::instance()) return $this->value($e);
		if ($e->type_def() !== type_string::instance()) Scalar_Lowering::unsupported($e);
		$slot = $this->function->place('string');
		$this->initialize_string($slot, $e);
		return $slot;
	}

	private function hash_read(ast_index_expression $e): string
	{
		if ($e->type_def() instanceof record_type_definition) {
			$out = $this->function->place($this->declarations->layout($e->type_def(), $this->function, true)->name);
			$this->hash_read_into($e, $out);
			return $this->function->load($out);
		}
		if ($e->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($e);
		$out = $this->function->place();
		$this->scoped(function () use ($e, $out) {
			$table = $this->reference($e->receiver);
			$this->function->store($out, $this->function->define(scalar_opcode::hash_at, [$table, $this->hash_key($e->index)]));
		});
		return $this->function->load($out);
	}

	/** Copy a checked aggregate value into the caller's initialized destination. */
	private function hash_read_into(ast_index_expression $e, scalar_place $out): void
	{
		$this->scoped(function () use ($e, $out) {
			$this->function->define(scalar_opcode::hash_read, [$this->reference($e->receiver), $this->hash_key($e->index), $out]);
		});
	}

	private function hash_store(ast_index_assignment $s): void
	{
		if ($s->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->scoped(function () use ($s) {
			$table = $this->reference($s->receiver);
			$key = $this->hash_key($s->index);
			if (in_array($table->type, ['hash_vector', 'hash_nested'], true)) $value = $this->reference($s->value);
			elseif ($table->type === 'hash_record') {
				$value = $this->function->place($this->declarations->layout($s->value->type_def(), $this->function, true)->name);
				$this->initialize_record($value, $s->value);
			} else $value = $this->value($s->value);
			$this->function->define(scalar_opcode::hash_set, [$table, $key, $value]);
		});
	}

	private function hash_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$application = $type->value_type !== type_int64::instance() || $type->key_type instanceof shared_record_type_definition;
		$borrow = $application && $s->value instanceof ast_writable_element;
		if ($s->keys_only || $s->destination !== $s->value || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->begin_flow();
		$this->scoped(function () use ($s, $type, $application, $borrow) {
			$table = $this->reference($s->source_value);
			$position = $this->function->place();
			$this->function->store($position, 0);
			$limit = $this->function->define(scalar_opcode::hash_limit, [$table]);
			$key = $this->function->place(match ($table->type) { 'hash_string' => 'string', 'hash_owner' => 'shared', default => 'i64' });
			if ($key->type === 'shared' && $s->key !== null) {
				$this->function->instructions[] = new lowered_owner_write($key, owner_opcode::empty, null, null, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $key);
				++$this->next_guard;
			}
			if ($key->type === 'string') {
				$this->function->instructions[] = new lowered_string_init($key, '', null);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $key);
				++$this->next_guard;
			}
			$element_type = match ($table->type) {
				'hash_record' => $this->declarations->layout($type->value_type, $this->function, true)->name,
				'hash_vector' => 'vector', 'hash_nested' => 'hash_int64', default => 'i64',
			};
			$out = $borrow ? $this->function->temporary_place($element_type) : $this->function->place($element_type);
			if (!$borrow && ($out->type === 'vector' || $out->type === 'hash_int64')) {
				$this->function->define($out->type === 'vector' ? scalar_opcode::vector_init : scalar_opcode::hash_init, [$out]);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($out->type), $out);
				++$this->next_guard;
			}
			$id = spl_object_id($s);
			$advance = function ($hit, $miss) use ($borrow, $application, $s, $table, $position, $limit, $out, $key) {
				if ($borrow) {
					$args = [$table, $position, $limit];
					if ($s->key !== null) $args[] = $key;
					$ready = $this->function->define(scalar_opcode::hash_select, $args);
				} elseif ($application && $s->key === null) {
					$ready = $this->function->define(scalar_opcode::hash_next_value, [$table, $position, $limit, $out]);
				} else $ready = $this->function->define(scalar_opcode::hash_next, [$table, $position, $limit, $key, $out]);
				$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $hit, $miss);
			};
			$drop = !$borrow ? ($this->function->destructors[$element_type] ?? null) : null;
			if ($drop !== null) {
				$first = $this->label('first');
				$empty = $this->label('empty');
				$this->scoped(fn() => $advance($first, $empty));
				$this->function->instructions[] = $first;
			}
			$this->scoped(function () use ($drop, $out, $advance, $id, $s, $table, $key, $borrow, $position) {
				$test = $this->continues[$id] = $this->label('next');
				$body = $this->label('item');
				$end = $this->breaks[$id] = $this->label('exhausted');
				if ($drop !== null) {
					$this->function->instructions[] = new lowered_cleanup_local($drop, $out);
					++$this->next_guard;
					$this->jump($body);
				}
				$this->function->instructions[] = $test;
				$this->scoped(fn() => $advance($body, $end));
				$this->function->instructions[] = $body;
				$this->scoped(function () use ($s, $table, $key, $out, $borrow, $position) {
					if ($s->key !== null) {
						if ($key->type === 'string') {
							$copy = $this->function->place('string');
							$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $copy, $key);
							$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $copy);
							++$this->next_guard;
							$this->locals[spl_object_id($s->key)] = $copy;
						} elseif ($key->type === 'shared') $this->locals[spl_object_id($s->key)] = $key;
						else $this->initialize($s->key, $this->function->load($key));
					}
					$id = spl_object_id($s->value);
					$this->locals[$id] = $out;
					if ($borrow) $this->function->instructions[] = new lowered_hash_binding($table, $position, $out);
					elseif ($s->value instanceof ast_writable_element) {
						$slot = $this->function->temporary_place('i64');
						$this->function->instructions[] = new lowered_hash_binding($table, $position, $slot);
						$this->locals[$id] = $slot;
					}
					$this->statements($s->body->statements);
				});
				$this->jump($test);
				$this->function->instructions[] = $end;
			});
			if (isset($empty)) {
				$this->jump($empty);
				$this->function->instructions[] = $empty;
			}
			unset($this->breaks[$id], $this->continues[$id]);
		});
	}
}
