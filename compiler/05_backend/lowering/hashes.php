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
	/** Use the published collection method and its receiver passing mode. */
	private function native_collection_call(ast_expression $receiver, string $method, ?ast_expression $key, ?scalar_place $out): lowered_runtime_call
	{
		if ($receiver instanceof ast_index_expression && self::native_collection($receiver->receiver->type_def())) {
			$place = $this->opaque_slot($receiver->type_def());
			$this->function->instructions[] = $this->native_collection_call($receiver->receiver, 'at', $receiver->index, $place);
		} elseif ($receiver instanceof ast_call_expression && $receiver->implementation() instanceof ast_function_declaration && $receiver->reference_origin() === null) {
			$place = $this->call($receiver);
			if (!$place instanceof scalar_place) Scalar_Lowering::unsupported($receiver);
		} elseif ($receiver instanceof ast_name_expression && $receiver->type_def() === type_vector_int64::instance()) {
			$place = $this->pack($receiver);
			if (!$place instanceof scalar_place) Scalar_Lowering::unsupported($receiver);
		} else $place = $this->collection_place($receiver);
		$kind = match ($place->type) {
			'vector' => 'vector_int64', 'hash_int64' => 'hash_int64_int64', 'hash_string' => 'hash_int64_string', 'hash_byte' => 'hash_uint8_int64',
			default => $place->type,
		};
		$args = [new lowered_runtime_argument(in_array($method, ['remove', 'clear', 'reserve'], true) ? $kind . '_ref' : $kind, $place)];
		if ($key !== null) {
			$operand = $this->hash_key($key);
			$args[] = new lowered_runtime_argument($operand instanceof scalar_place ? 'string' : 'exact_int', $operand);
		}
		return new lowered_runtime_call($method, $receiver->type_def()->cpp_headers()[0], $args, $out, native_access::method);
	}

	/** These scalar tables have a concrete runtime ABI shared with native function parameters. */
	public static function native_integer_hash(type_definition $type): ?builtin_drop
	{
		if (!$type instanceof hash_type_definition) return null;
		if ($type->key_type === type_int64::instance()) {
			if ($type->value_type === type_uint8::instance()) return builtin_drop::hash_byte;
			if ($type->value_type === type_int64::instance()) return builtin_drop::hash_int64;
		}
		if ($type->key_type === type_string::instance() && $type->value_type === type_int64::instance()) return builtin_drop::hash_string;
		return null;
	}

	public static function record_hash(type_definition $type): ?builtin_drop
	{
		if (!$type instanceof hash_type_definition || !$type->value_type instanceof record_type_definition
			|| $type->value_type->declaration->kind !== record_kind::structure) return null;
		return match ($type->key_type) {
			type_string::instance() => builtin_drop::hash_record_string,
			type_int64::instance() => builtin_drop::hash_record,
			default => null,
		};
	}

	private function hash_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$value = $type->value_type;
		$key = $type->key_type;
		$kind = match (true) {
			$key === type_string::instance() && ($value instanceof owned_callable_type || $value instanceof shared_record_type_definition) => builtin_drop::hash_callable,
			$key instanceof shared_record_type_definition && $value === type_int64::instance() => builtin_drop::hash_owner,
			self::record_hash($type) !== null => self::record_hash($type),
			$key === type_int64::instance() && $value instanceof hash_type_definition
				&& $value->key_type === type_int64::instance() && $value->value_type === type_int64::instance() => builtin_drop::hash_nested,
			$key === type_int64::instance() && $value === type_vector_int64::instance() => builtin_drop::hash_vector,
			default => self::native_integer_hash($type) ?? Scalar_Lowering::unsupported($local),
		};
		if (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
			$layout = $this->declarations->layout($value, $this->function, true);
			$drop = $this->declarations->destructors[$value->declaration->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$layout->name] = $drop;
			if ($value->declaration->kind !== record_kind::structure
				|| !$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($local);
		}
		$slot = $this->function->place($kind->value);
		$this->initialize_hash($slot, $kind, $local->initializer);
		$this->locals[spl_object_id($local)] = $slot;
	}

	private function initialize_hash(scalar_place $slot, builtin_drop $kind, ast_expression $src): void
	{
		$read = $src instanceof ast_index_expression && $src->receiver->type_def() instanceof hash_type_definition;
		$transform = $src instanceof ast_call_expression && $src->runtime_binding() instanceof collection_transform_function
			? $this->runtime_binding($src, $src->type_def()) : null;
		$direct = $src instanceof ast_call_expression && $src->implementation() instanceof ast_function_declaration;
		if ($direct || $transform !== null || $read || $src instanceof ast_keyed_collection_expression || ($src instanceof ast_collection_expression && !$src->elements)) $this->function->define(scalar_opcode::hash_init, [$slot]);
		elseif ($src instanceof ast_name_expression || $src instanceof ast_field_expression) $this->function->define(scalar_opcode::hash_copy, [$slot, $this->collection_place($src)]);
		else Scalar_Lowering::unsupported($src);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($transform !== null) $this->scoped(function () use ($transform, $src, $slot) {
			$this->function->instructions[] = $this->runtime_call($transform, $src, $slot);
		});
		if ($direct) $this->scoped(fn() => $this->call($src, $slot));
		if ($read) $this->hash_read_into($src, $slot);
		if ($src instanceof ast_keyed_collection_expression) $this->scoped(function () use ($src, $slot, $kind) {
			$entries = [];
			foreach ($src->entries as $entry) {
				if (!in_array($kind, [builtin_drop::hash_byte, builtin_drop::hash_int64, builtin_drop::hash_string], true) && $entry->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($entry);
				$key = $this->hash_key($entry->key);
				$expr = $entry->value;
				if ($kind === builtin_drop::hash_callable) {
					$value = $this->owner_snapshot(builtin_drop::shared, $expr);
				} elseif ($kind === builtin_drop::hash_vector) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $expr);
				} elseif ($kind === builtin_drop::hash_nested) {
					$value = $this->function->place('hash_int64');
					$this->initialize_hash($value, builtin_drop::hash_int64, $expr);
				} elseif (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
					$value = $this->function->place($this->declarations->layout($expr->type_def(), $this->function, true)->name);
					$this->initialize_record($value, $expr);
					if (isset($this->function->destructors[$value->type])) {
						$this->function->instructions[] = new lowered_cleanup_local($this->function->destructors[$value->type], $value);
						++$this->next_guard;
					}
				} elseif ($kind === builtin_drop::hash_byte) $value = $this->word_operand(type_uint8::instance(), $expr, $entry->conversion);
				else $value = $this->word_operand(type_int64::instance(), $expr, $entry->conversion);
				$entries[] = [$slot, $key, $value];
			}
			if (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true) && isset($this->function->destructors[$entries[0][2]->type])) {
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
		if (!in_array($e->type_def(), [type_int64::instance(), type_uint8::instance()], true)) Scalar_Lowering::unsupported($e);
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
		if (!in_array($s->receiver->type_def()->value_type, [type_uint8::instance(), type_int64::instance()], true) && $s->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->scoped(function () use ($s) {
			$table = $this->collection_place($s->receiver);
			$key = $this->hash_key($s->index);
			if (self::string_hash($s->receiver->type_def())) {
				$this->function->instructions[] = new lowered_runtime_call('set', $s->receiver->type_def()->cpp_headers()[0],
					[new lowered_runtime_argument($table->type . '_ref', $table), new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
						new lowered_runtime_argument('string', $this->string_operand($s->value))], null, native_access::method);
				return;
			}
			if ($table->type === 'hash_byte') $value = $this->word_operand(type_uint8::instance(), $s->value, $s->conversion());
			elseif ($table->type === 'hash_callable') $value = $this->owner_snapshot(builtin_drop::shared, $s->value);
			elseif (in_array($table->type, ['hash_vector', 'hash_nested'], true)) $value = $this->reference($s->value);
			elseif (in_array($table->type, ['hash_record', 'hash_record_string'], true)) {
				$value = $this->function->place($this->declarations->layout($s->value->type_def(), $this->function, true)->name);
				$this->initialize_record($value, $s->value);
			} else $value = $this->word_operand(type_int64::instance(), $s->value, $s->conversion());
			$this->function->define(scalar_opcode::hash_set, [$table, $key, $value]);
		});
	}

	private function hash_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$application = !in_array($type->value_type, [type_int64::instance(), type_uint8::instance()], true) || $type->key_type instanceof shared_record_type_definition;
		$borrow = $application && $s->value instanceof ast_writable_element;
		if ($s->keys_only || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->begin_flow();
		$this->scoped(function () use ($s, $type, $application, $borrow) {
			$table = $this->scalar_collection_operand($s->source_value);
			$position = $this->function->place();
			$this->function->store($position, 0);
			$limit = $this->function->define(scalar_opcode::hash_limit, [$table]);
			$key = $this->function->place(match ($table->type) { 'hash_string', 'hash_record_string' => 'string', 'hash_owner' => 'shared', default => 'i64' });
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
				'hash_record', 'hash_record_string' => $this->declarations->layout($type->value_type, $this->function, true)->name,
				'hash_byte' => 'u8', 'hash_vector' => 'vector', 'hash_nested' => 'hash_int64', default => 'i64',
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
					$this->publish_iteration_value($s, $out);
					$id = spl_object_id($s->value);
					$this->locals[$id] = $out;
					if ($borrow) $this->function->instructions[] = new lowered_hash_binding($table, $position, $out);
					elseif ($s->value instanceof ast_writable_element) {
						$slot = $this->function->temporary_place($out->type);
						$this->function->instructions[] = new lowered_hash_binding($table, $position, $slot);
						$this->locals[$id] = $slot;
					}
					$this->block_statements($s->body);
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
