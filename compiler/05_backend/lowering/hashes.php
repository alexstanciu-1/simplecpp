<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/weak_hashes.php';

/** Concrete key and value layout used when each hash entry owns a record with managed fields. */
final readonly class lowered_record_table
{
	/** PROPERTIES */
	public builtin_drop $kind;
	public string $element;
	public string $name;
	public bool $authored_drop;

	/** CONSTRUCTOR */
	/** @param list<list<string>> $shared_fields Paths in declaration order.
	 * @param list<lowered_subobject_drop> $drops Authored callbacks in destruction order. */
	private function __construct(builtin_drop $kind, string $element, public array $shared_fields, public array $drops)
	{
		$this->kind = $kind;
		$this->element = $element;
		$this->name = $kind->value . '_' . $element;
		$this->authored_drop = (bool)$drops;
	}

	/** STATIC METHODS */
	/** Derive the table entry contract from the prepared hash type. */
	public static function from(type_definition $type): ?self
	{
		$kind = Scalar_Function_Lowering::record_hash($type);
		if ($kind === null || !Lowered_Declarations::managed_record($type->value_type)) return null;
		$owners = [];
		$drops = [];
		if (!self::members($type->value_type, [], $owners, $drops)) return null;
		return new self($kind, 'r_' . Lowered_Declarations::symbol($type->value_type->name), $owners, array_reverse($drops));
	}

	/**
	 * Collect owner paths and authored destructors for embedded record members.
	 * @param string[] $path
	 * @param list<list<string>> $owners
	 * @param lowered_subobject_drop[] $drops
	 */
	private static function members(record_type_definition $type, array $path, array &$owners, array &$drops): bool
	{
		if ($type->base() !== null || !$type->declaration->fields) return false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			$next = [...$path, $field->short_name];
			if ($member instanceof shared_record_type_definition) $owners[] = $next;
			elseif ($member instanceof record_type_definition) {
				if ($member->declaration->kind !== record_kind::structure || !self::members($member, $next, $owners, $drops)) return false;
			} elseif ($member !== type_string::instance() && $member !== type_vector_int64::instance()
				&& !Lowered_Declarations::integer($member) && !Scalar_Function_Lowering::word_scalar($member)) return false;
		}
		if ($type->declaration->method('__destruct') !== null)
			$drops[] = new lowered_subobject_drop($path, $type->name, 'r_' . Lowered_Declarations::symbol($type->name));
		return true;
	}
}


/** Owning application tables whose whole field can take a fully constructed replacement. */
enum lowered_hash_storage: string
{
	case integer_vectors = 'hash_vector';
	case string_integer_tables = 'hash_nested_integer';
	case string_string_tables = 'hash_nested_string';
	case string_vectors = 'hash_string_vector';
	case string_text_vectors = 'hash_string_vector_string';
	case string_vector_tables = 'hash_string_vector_table';
	case string_owners = 'hash_callable';
	case integer_owners = 'hash_integer_owner';

	/** Copying a table copies these values. A shared slot retains its original pointee. */
	public function entry_lifetime(): builtin_drop
	{
		return match ($this) {
			self::integer_vectors, self::string_vectors => builtin_drop::vector,
			self::string_text_vectors => builtin_drop::vector_string,
			self::string_integer_tables => builtin_drop::hash_int64,
			self::string_string_tables => builtin_drop::hash_string,
			self::string_vector_tables => builtin_drop::hash_string_vector,
			self::string_owners, self::integer_owners => builtin_drop::shared,
		};
	}
}

/** Short-lived reference to an existing value, selected after operand effects. */
final readonly class lowered_hash_slot implements lowered_operation
{
	public function __construct(public scalar_place $table, public int|string|scalar_place $key, public scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** A synchronous writable traversal holds a checked borrow of the selected physical slot. */
final readonly class lowered_hash_binding implements lowered_operation
{
	public function __construct(public scalar_place $table, public scalar_place $position, public scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Concrete scalar hash operations. A writable traversal binding retains its key and reloads the value on access. */
trait Lowered_Hashes
{
	/** Append under the integer-keyed table's existing next-key and overflow rules. */
	private function hash_append(ast_append_statement $statement): void
	{
		$type = $statement->receiver->type_def();
		if ($type->key_type !== type_int64::instance()) Scalar_Lowering::unsupported($statement);
		$table = $this->collection_place($statement->receiver);
		if (self::native_integer_hash($type) !== null) {
			$value = $this->word_operand($type->value_type, $statement->value, $statement->conversion());
		} elseif (self::string_hash($type) && $statement->conversion() === value_conversion::identity) {
			$value = $this->string_operand($statement->value);
		} elseif ($table->type === 'hash_record' && $statement->conversion() === value_conversion::identity
			&& !Lowered_Declarations::managed_record($type->value_type) && $type->value_type->declaration->method('__destruct') === null) {
			$value = $this->record_source($statement->value);
		} else Scalar_Lowering::unsupported($statement);
		$this->function->define(scalar_opcode::hash_append, [$table, $value]);
	}

	/** Use the prepared copied lookup once. An absent key leaves the returned carrier empty. */
	private function copied_hash_binding(ast_call_expression $call): ?runtime_function
	{
		$fn = $call->runtime_binding();
		$type = $fn->parameters[0] ?? null;
		if (!$type instanceof key_lookup_type || $type->lookup_function() !== $fn) return null;
		return self::native_integer_hash($type) !== null || self::string_hash($type) ? $fn : null;
	}

	/** Evaluate actual operands in written order before placing them in the lookup's parameter slots. */
	private function copied_hash_lookup(ast_call_expression $call, scalar_place $out): bool
	{
		$fn = $this->copied_hash_binding($call);
		if ($fn === null) return false;
		$operands = $call->runtime_operands($fn);
		$args = [];
		foreach ($operands as $i => $operand) {
			$parameter = $call->named->slots[$i] ?? $i;
			if ($parameter === 0) {
				$table = $operand instanceof ast_call_expression && $operand->reference_origin() === null
					? $this->call($operand) : $this->collection_place($operand);
				if (!$table instanceof scalar_place) Scalar_Lowering::unsupported($operand);
				$args[0] = new lowered_runtime_argument(substr($fn->parameters[0]->cpp_type(), strlen('scpp::')), $table);
			} else {
				$key = $this->hash_key($operand);
				$args[1] = new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'exact_int', $key);
			}
		}
		$this->function->instructions[] = new lowered_runtime_call($fn->symbol, $fn->header, [$args[0], $args[1]], $out, native_access::method);
		return true;
	}

	/** Snapshot a coalescing lookup before lowering either branch of its consumer. */
	private function coalescing_hash_lookup(ast_index_expression $index): scalar_place
	{
		$type = $index->receiver->type_def();
		if ($index->coalescing_lookup === null || (self::native_integer_hash($type) === null && self::bool_hash_kind($type) === null && !self::string_hash($type))) Scalar_Lowering::unsupported($index);
		if (self::string_hash($type)) $out = $this->native_value_slot('nullable_string');
		else {
			$this->carrier_layout('ir_nullable_int64');
			$out = $this->function->place('ir_nullable_int64');
		}
		$this->function->instructions[] = $this->native_collection_call($index->receiver, 'find', $index->index, $out);
		return $out;
	}

	/** Select a copied scalar hit or evaluate the prepared fallback in the absent branch. */
	private function coalesce_hash_word(ast_binary_expression $source): string
	{
		$out = $this->function->place();
		$this->scoped(function () use ($source, $out) {
			$slot = $this->coalescing_hash_lookup($source->left);
			$this->function->store($out, $this->function->load($this->function->field($slot, 'payload')));
			$this->write_absent_carrier($slot, function () use ($source, $out) {
				if ($source->right instanceof ast_throw_expression) $this->function->define(scalar_opcode::error_throw, [$this->error_value($source->right->operand, 'exception')]);
				else $this->function->store($out, $this->word_operand($source->type_def(), $source->right, $source->right_conversion));
			});
		});
		return $this->function->load($out);
	}

	/** Probe an application table once and snapshot the selected value before control branches. */
	private function probe_application_hash(ast_index_expression $index, scalar_place $out): string
	{
		$source = $index->receiver;
		$table = $source instanceof ast_call_expression && $source->reference_origin() === null
			? $this->call($source) : $this->collection_place($source);
		if (!$table instanceof scalar_place || !in_array($table->type, ['hash_record', 'hash_record_string', 'hash_callable', 'hash_integer_owner'], true)) Scalar_Lowering::unsupported($index);
		return $this->function->define(scalar_opcode::hash_probe, [$table, $this->hash_key($index->index), $out]);
	}

	/** Select one owned result from an optional table hit or the lazy fallback. */
	private function coalesce_hash_owner(scalar_place $slot, ast_binary_expression $source, bool $initialize): void
	{
		if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		$this->scoped(function () use ($slot, $source) {
			$selected = $this->function->place('shared');
			$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
			++$this->next_guard;
			$this->probe_application_hash($source->left, $selected);
			$fallback = $this->label('absent');
			$done = $this->label('selected');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->define(scalar_opcode::owner_present, [$selected]), 0, $done, $fallback);
			$this->function->instructions[] = $fallback;
			$this->scoped(function () use ($source, $selected) {
				if ($source->right instanceof ast_throw_expression) $this->function->define(scalar_opcode::error_throw, [$this->error_value($source->right->operand, 'exception')]);
				else $this->write_owner($selected, $source->right, false);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, false);
		});
	}

	/** Use the published collection method and its receiver passing mode. */
	private function native_collection_call(ast_expression $receiver, string $method, ?ast_expression $key, ?scalar_place $out, int $conversion = value_conversion::identity, bool $float_result_bits = false): lowered_runtime_call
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
			if ($conversion === value_conversion::identity) $operand = $this->hash_key($key);
			elseif ($receiver->type_def() instanceof vector_type_definition) $operand = $this->word_operand(type_int64::instance(), $key, $conversion);
			else Scalar_Lowering::unsupported($key);
			$args[] = new lowered_runtime_argument($operand instanceof scalar_place ? 'string' : 'exact_int', $operand);
		}
		return new lowered_runtime_call($method, $receiver->type_def()->cpp_headers()[0], $args, $out, native_access::method, float_result_bits: $float_result_bits);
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

	/** Select the builtin storage kind for an admitted record hash. */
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

	private function register_record_table(lowered_record_table $table, hash_type_definition $type): void
	{
		$this->function->record_tables[$table->name] = $table;
		$this->declarations->layout($type->value_type, $this->function, true);
		foreach ($table->drops as $step) $this->function->destructors[$step->layout] = $this->declarations->destructors[$step->record];
	}

	private function hash_slot(type_definition $type, builtin_drop $kind): scalar_place
	{
		$table = lowered_record_table::from($type);
		if ($table === null) return $this->function->place($kind->value);
		$this->register_record_table($table, $type);
		return $this->function->place($table->name);
	}

	private function hash_snapshot(type_definition $type, builtin_drop $kind, ast_expression $source): scalar_place
	{
		$slot = $this->hash_slot($type, $kind);
		$this->initialize_hash($slot, $kind, $source);
		return $slot;
	}

	/** Boolean locals use normalized word values in the existing private table operations. */
	private static function bool_hash_kind(type_definition $type): ?builtin_drop
	{
		if (!$type instanceof hash_type_definition || $type->value_type !== type_bool::instance()) return null;
		return match ($type->key_type) {
			type_string::instance() => builtin_drop::hash_string,
			type_int64::instance() => builtin_drop::hash_int64,
			default => null,
		};
	}

	/** Select the owner table supported by the prepared key and value types. */
	public static function owner_hash_kind(type_definition $type): ?builtin_drop
	{
		if (!$type instanceof hash_type_definition || !Lowered_Declarations::shared_slot($type->value_type)) return null;
		return match ($type->key_type) {
			type_int64::instance() => builtin_drop::hash_integer_owner,
			type_string::instance() => builtin_drop::hash_callable,
			default => null,
		};
	}

	/** Select the concrete table representation stored directly in a class field. */
	public static function application_hash_field(type_definition $type): ?string
	{
		if (self::integer_vector_hash($type)) return lowered_hash_storage::integer_vectors->value;
		if ($type instanceof hash_type_definition && $type->key_type === type_string::instance()) {
			$inner = self::native_integer_hash($type->value_type);
			if ($inner === builtin_drop::hash_string) return 'hash_nested_string';
			if ($inner === builtin_drop::hash_int64) return 'hash_nested_integer';
		}
		if ($type instanceof hash_type_definition && $type->key_type === type_string::instance()
			&& $type->value_type instanceof hash_type_definition && $type->value_type->key_type === type_string::instance()
			&& $type->value_type->value_type === type_vector_int64::instance()) return 'hash_string_vector_table';
		if ($type instanceof hash_type_definition && $type->key_type === type_string::instance() && $type->value_type instanceof vector_type_definition) {
			$vector = $type->value_type;
			if ($vector === type_vector_int64::instance()) return 'hash_string_vector';
			if ($type instanceof application_collection_type && $vector === type_vector_string::instance()) return lowered_hash_storage::string_text_vectors->value;
			if (self::nested_sequence($vector) || Lowered_Declarations::shared_slot($vector->element_type) || self::native_integer_hash($vector->element_type) === builtin_drop::hash_string) return 'hash_string_sequence';
		}
		return lowered_weak_hash::from_type($type)?->value ?? self::owner_hash_kind($type)?->value;
	}

	private static function integer_vector_hash(type_definition $type): bool
	{
		return $type instanceof hash_type_definition && $type->key_type === type_int64::instance() && $type->value_type === type_vector_int64::instance();
	}

	/** Initialize a hash local and arm its table cleanup. */
	private function hash_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$value = $type->value_type;
		$key = $type->key_type;
		$kind = match (true) {
			($application = self::application_hash_field($type)) !== null => builtin_drop::from($application),
			($boolean = self::bool_hash_kind($type)) !== null => $boolean,
			$key instanceof shared_record_type_definition && $value === type_int64::instance() => builtin_drop::hash_owner,
			self::record_hash($type) !== null => self::record_hash($type),
			$key === type_int64::instance() && $value instanceof hash_type_definition
				&& $value->key_type === type_int64::instance() && $value->value_type === type_int64::instance() => builtin_drop::hash_nested,
			default => self::native_integer_hash($type) ?? Scalar_Lowering::unsupported($local),
		};
		if (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
			$layout = $this->declarations->layout($value, $this->function, true);
			$drop = $this->declarations->destructors[$value->declaration->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$layout->name] = $drop;
			$empty_value = $layout->fields === [] && $drop === null;
			if ($value->declaration->kind !== record_kind::structure
				|| (!$empty_value && !$layout->scalar_fields_only($this->function->layouts) && lowered_record_table::from($type) === null)) Scalar_Lowering::unsupported($local);
		}
		$this->locals[spl_object_id($local)] = $this->hash_snapshot($type, $kind, $local->initializer);
	}

	/** Populate the destination using the resolved key and value operations. */
	private function initialize_hash(scalar_place $slot, builtin_drop $kind, ast_expression $src): void
	{
		$src = $this->awaited_operand($src);
		$read = $src instanceof ast_index_expression && $src->receiver->type_def() instanceof hash_type_definition;
		$record_transform = $src instanceof ast_call_expression && ($recipe = $src->runtime_binding()) instanceof collection_transform_function
			&& self::record_hash_transform($recipe) ? $recipe : null;
		$transform = $src instanceof ast_call_expression && $src->runtime_binding() instanceof collection_transform_function
			? $this->runtime_binding($src, $src->type_def()) : null;
		$direct = $src instanceof ast_call_expression && $src->implementation() instanceof ast_function_declaration;
		if ($direct || $transform !== null || $record_transform !== null || $read || $src instanceof ast_keyed_collection_expression || ($src instanceof ast_collection_expression && !$src->elements)) $this->function->define(scalar_opcode::hash_init, [$slot]);
		elseif ($src instanceof ast_name_expression || $src instanceof ast_field_expression
			|| ($src instanceof ast_index_expression && $src->receiver->type_def() instanceof vector_type_definition
				&& in_array($kind, [builtin_drop::hash_callable, builtin_drop::hash_nested_string, builtin_drop::hash_nested_integer], true)))
			$this->function->define(scalar_opcode::hash_copy, [$slot, $this->collection_place($src)]);
		else Scalar_Lowering::unsupported($src);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($transform !== null) $this->scoped(function () use ($transform, $src, $slot) {
			$this->function->instructions[] = $this->runtime_call($transform, $src, $slot);
		});
		if ($record_transform !== null) {
			$this->begin_flow();
			$this->scoped(fn() => $this->transform_record_hash($src, $record_transform, $slot));
		}
		if ($direct) $this->scoped(fn() => $this->call($src, $slot));
		if ($read) $this->hash_read_into($src, $slot);
		if ($src instanceof ast_keyed_collection_expression) $this->scoped(function () use ($src, $slot, $kind) {
			$weak = lowered_weak_hash::tryFrom($kind->value);
			$entry_lifetime = lowered_hash_storage::tryFrom($kind->value)?->entry_lifetime();
			$entries = [];
			foreach ($src->entries as $entry) {
				$owner_view = $entry_lifetime === builtin_drop::shared && in_array($entry->conversion, [
					value_conversion::empty_owner, value_conversion::require_owner, value_conversion::owner_view, value_conversion::require_owner_view,
				], true);
				if (!$owner_view && !in_array($kind, [builtin_drop::hash_byte, builtin_drop::hash_int64, builtin_drop::hash_string], true) && $entry->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($entry);
				$key = $this->hash_key($entry->key);
				$expr = $entry->value;
				if ($entry_lifetime === builtin_drop::shared) {
					$value = $this->shared_argument($expr, $entry->conversion);
				} elseif ($weak !== null) {
					$value = $this->owner_snapshot(builtin_drop::weak, $expr);
				} elseif ($entry_lifetime === builtin_drop::vector_string) {
					$value = $this->string_vector_operand($expr, true);
				} elseif ($entry_lifetime === builtin_drop::vector) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $expr);
				} elseif ($kind === builtin_drop::hash_string_sequence) {
					$value = $this->sequence_snapshot($src->type_def()->value_type, $expr);
				} elseif ($entry_lifetime !== null) {
					$value = $this->function->place($entry_lifetime->value);
					$this->initialize_hash($value, $entry_lifetime, $expr);
				} elseif ($kind === builtin_drop::hash_nested) {
					$value = $this->function->place('hash_int64');
					$this->initialize_hash($value, builtin_drop::hash_int64, $expr);
				} elseif (isset($this->function->record_tables[$slot->type])) {
					$value = $this->record_slot($expr->type_def());
					$this->initialize_record_value($value, $expr);
					$this->complete_record($expr->type_def(), $value, $expr instanceof ast_struct_default);
				} elseif (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
					$value = $this->function->place($this->declarations->layout($expr->type_def(), $this->function, true)->name);
					$this->initialize_record($value, $expr);
					if (isset($this->function->destructors[$value->type])) {
						$this->function->instructions[] = new lowered_cleanup_local($this->function->destructors[$value->type], $value);
						++$this->next_guard;
					}
				} elseif ($src->type_def()->value_type === type_bool::instance()) $value = $this->word_operand(type_bool::instance(), $expr, $entry->conversion);
				elseif ($kind === builtin_drop::hash_byte) $value = $this->word_operand(type_uint8::instance(), $expr, $entry->conversion);
				else $value = $this->word_operand(type_int64::instance(), $expr, $entry->conversion);
				$entries[] = [$slot, $key, $value];
			}
			$owner_entries = $entry_lifetime === builtin_drop::shared;
			if ($owner_entries || ($this->function->record_tables[$slot->type] ?? null)?->authored_drop || (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true) && isset($this->function->destructors[$entries[0][2]->type]))) {
				// Build after staging so partial destination entries unwind before the input.
				$building = $this->function->place($slot->type);
				$this->function->define(scalar_opcode::hash_init, [$building]);
				$this->function->instructions[] = new lowered_cleanup_local($kind, $building);
				++$this->next_guard;
				$this->function->define(scalar_opcode::hash_reserve, [$building, count($entries)]);
				foreach ($entries as [, $key, $value]) {
					$this->function->define(scalar_opcode::hash_absent, [$building, $key]);
					$this->function->define($owner_entries ? scalar_opcode::hash_set : scalar_opcode::hash_insert_record, [$building, $key, $value]);
					if ($owner_entries) $this->function->instructions[] = new lowered_owner_write($value, owner_opcode::empty, null, null, false);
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

	/** Evaluate the key once in the representation required by lookup. */
	private function hash_key(ast_expression $e): scalar_place|int|string
	{
		if ($e->type_def() instanceof shared_record_type_definition) return $this->owner_snapshot(builtin_drop::shared, $e);
		if ($e->type_def() === type_int64::instance()) return $this->value($e);
		if ($e->type_def() !== type_string::instance()) Scalar_Lowering::unsupported($e);
		$slot = $this->function->place('string');
		$this->initialize_string($slot, $e);
		return $slot;
	}

	/** Read the selected entry using the table's checked access operation. */
	private function hash_read(ast_index_expression $e): string
	{
		if ($e->type_def() instanceof record_type_definition) {
			$out = $this->function->place($this->declarations->layout($e->type_def(), $this->function, true)->name);
			$this->hash_read_into($e, $out);
			return $this->function->load($out);
		}
		if (self::bool_hash_kind($e->receiver->type_def()) === null && !in_array($e->type_def(), [type_int64::instance(), type_uint8::instance()], true)) Scalar_Lowering::unsupported($e);
		$out = $this->function->place();
		$this->scoped(function () use ($e, $out) {
			$table = $e->receiver instanceof ast_call_expression && $e->receiver->reference_origin() === null
				? $this->scalar_collection_operand($e->receiver) : $this->collection_place($e->receiver);
			if ($e->receiver instanceof ast_index_expression && $e->receiver->receiver->type_def() instanceof vector_type_definition && $table->type === 'hash_string') {
				$selected = $this->function->place('hash_string');
				$this->function->define(scalar_opcode::hash_copy, [$selected, $table]);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::hash_string, $selected);
				++$this->next_guard;
				$table = $selected;
			}
			$this->function->store($out, $this->function->define(scalar_opcode::hash_at, [$table, $this->hash_key($e->index)]));
		});
		return $this->function->load($out);
	}

	/** Copy a checked aggregate value into the caller's initialized destination. */
	private function hash_read_into(ast_index_expression $e, scalar_place $out): void
	{
		$this->scoped(function () use ($e, $out) {
			$row = $e->receiver;
			if (!$e->index instanceof ast_string_expression && $row instanceof ast_index_expression
				&& self::owner_hash_kind($row->type_def()) === builtin_drop::hash_callable
				&& ($sequence = $row->receiver->type_def()) instanceof vector_type_definition) {
				$base = $this->sequence_source($row->receiver);
				$index = $this->value($row->index);
				// Check the outer access before evaluating the key. Borrow only after the key can no longer grow the vector.
				$this->sequence_op(sequence_action::select, $sequence, $base, index: $index);
				$key = $this->hash_key($e->index);
				$table = $this->function->temporary_place(builtin_drop::hash_callable->value);
				$this->sequence_op(sequence_action::select, $sequence, $base, $table, $index);
			} else {
				$table = $this->collection_place($row);
				$key = $this->hash_key($e->index);
			}
			$this->function->define(scalar_opcode::hash_read, [$table, $key, $out]);
		});
	}

	/** An indexed presence test never inserts and distinguishes an empty owner from a live one. */
	private function hash_entry_presence(ast_index_expression $entry): string
	{
		$type = $entry->receiver->type_def();
		$owner = self::owner_hash_kind($type);
		if (self::native_integer_hash($type) === null && $owner === null) Scalar_Lowering::unsupported($entry);
		$out = $this->function->place();
		$this->function->store($out, 0);
		$this->scoped(function () use ($entry, $owner, $out) {
			$row = $entry->receiver;
			if ($owner === builtin_drop::hash_callable && $row instanceof ast_index_expression
				&& ($sequence = $row->receiver->type_def()) instanceof vector_type_definition) {
				$done = $this->label('row_tested');
				$base = $this->sequence_source($row->receiver);
				$index = $this->value($row->index);
				$this->sequence_present($base, $index, $done);
				$this->scoped(function () use ($entry, $sequence, $base, $index, $out) {
					$key = $this->hash_key($entry->index);
					// Acquire the row after evaluating the key, which can mutate or grow the vector.
					$probe_done = $this->label('row_probed');
					$this->sequence_present($base, $index, $probe_done);
					$this->scoped(function () use ($sequence, $base, $index, $key, $out) {
						$table = $this->function->temporary_place(builtin_drop::hash_callable->value);
						$this->sequence_op(sequence_action::select, $sequence, $base, $table, $index);
						$this->probe_hash_entry($table, $key, $out, true);
					});
					$this->function->instructions[] = $probe_done;
				});
				$this->function->instructions[] = $done;
				return;
			}
			$table = $this->collection_place($row);
			$key = $this->hash_key($entry->index);
			$this->probe_hash_entry($table, $key, $out, $owner !== null);
		});
		return $this->function->load($out);
	}

	/** Check membership or probe an owned value once without inserting a missing key. */
	private function probe_hash_entry(scalar_place $table, scalar_place|int|string $key, scalar_place $out, bool $owner): void
	{
		if (!$owner) {
			$this->function->store($out, $this->function->define(scalar_opcode::hash_has, [$table, $key]));
			return;
		}
		$slot = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $slot);
		++$this->next_guard;
		$this->function->define(scalar_opcode::hash_probe, [$table, $key, $slot]);
		$this->function->store($out, $this->function->define(scalar_opcode::owner_present, [$slot]));
	}

	/** Evaluate the indexed assignment and publish the replacement value. */
	private function hash_store(ast_index_assignment $s): void
	{
		$type = $s->receiver->type_def();
		$conversion = $s->conversion();
		$owner_conversion = self::owner_hash_kind($type) !== null && in_array($conversion, [value_conversion::require_owner, value_conversion::empty_owner], true);
		$text_conversion = self::string_hash($type) && $conversion === (value_conversion::EXTRACT | value_conversion::identity);
		if (!$owner_conversion && !$text_conversion && !in_array($type->value_type, [type_uint8::instance(), type_int64::instance(), type_bool::instance()], true) && $conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->scoped(function () use ($s) {
			$table = $this->collection_place($s->receiver);
			$key = $this->hash_key($s->index);
			if (self::published_text_collection($type = $s->receiver->type_def())) {
				$value = $this->string_vector_operand($s->value, true);
				$this->function->instructions[] = new lowered_runtime_call('set', $type->cpp_headers()[0], [
					new lowered_runtime_argument($table->type . '_ref', $table), new lowered_runtime_argument('string', $key),
					new lowered_runtime_argument('vector_string', $value),
				], null, native_access::method);
				return;
			}
			if (self::string_hash($s->receiver->type_def())) {
				$this->function->instructions[] = new lowered_runtime_call('set', $s->receiver->type_def()->cpp_headers()[0],
					[new lowered_runtime_argument($table->type . '_ref', $table), new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
						new lowered_runtime_argument('string', $this->string_operand($s->value, $s->conversion()))], null, native_access::method);
				return;
			}
			$entry_lifetime = lowered_hash_storage::tryFrom($table->type)?->entry_lifetime();
			if (self::bool_hash_kind($s->receiver->type_def()) !== null) $value = $this->word_operand(type_bool::instance(), $s->value, $s->conversion());
			elseif ($table->type === 'hash_byte') $value = $this->word_operand(type_uint8::instance(), $s->value, $s->conversion());
			elseif ($entry_lifetime === builtin_drop::shared) {
				$value = $this->shared_argument($s->value, $s->conversion());
			} elseif (lowered_weak_hash::tryFrom($table->type) !== null) $value = $this->owner_snapshot(builtin_drop::weak, $s->value);
			elseif ($table->type === 'hash_string_sequence') $value = $this->sequence_snapshot($s->value->type_def(), $s->value);
			elseif ($entry_lifetime === builtin_drop::vector_string) $value = $this->string_vector_operand($s->value, true);
			elseif ($entry_lifetime === builtin_drop::vector) $value = $this->scalar_collection_operand($s->value);
			elseif ($entry_lifetime !== null) {
				$value = $this->function->place($entry_lifetime->value);
				$this->initialize_hash($value, $entry_lifetime, $s->value);
			}
			elseif ($table->type === 'hash_nested') $value = $this->reference($s->value);
			elseif (($this->function->record_tables[$table->type] ?? null)?->authored_drop) {
				$value = $this->record_slot($s->value->type_def());
				$this->initialize_record_value($value, $s->value);
				$this->complete_record($s->value->type_def(), $value, $s->value instanceof ast_struct_default);
			} elseif (isset($this->function->record_tables[$table->type])) $value = $this->record_source($s->value);
			elseif (in_array($table->type, ['hash_record', 'hash_record_string'], true)) {
				$value = $this->function->place($this->declarations->layout($s->value->type_def(), $this->function, true)->name);
				$this->initialize_record($value, $s->value);
			} else $value = $this->word_operand(type_int64::instance(), $s->value, $s->conversion());
			$this->function->define(scalar_opcode::hash_set, [$table, $key, $value]);
		});
	}

	/** Bind each selected entry in the source traversal order. */
	private function hash_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$application = !in_array($type->value_type, [type_int64::instance(), type_uint8::instance(), type_bool::instance()], true) || $type->key_type instanceof shared_record_type_definition;
		$weak = lowered_weak_hash::from_type($type);
		$borrow = $application && $s->value instanceof ast_writable_element;
		if (($weak !== null && $borrow) || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$table = $this->scalar_collection_operand($s->source_value);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$limit = $this->function->define(scalar_opcode::hash_limit, [$table]);
		$contract = $this->function->record_tables[$table->type] ?? null;
		$key = $this->function->place($weak?->key_slot() ?? match ($contract?->kind->value ?? $table->type) {
			'hash_string', 'hash_string_string', 'hash_callable', 'hash_record_string' => 'string', 'hash_owner' => 'shared', default => 'i64'
		});
		if ($key->type === 'shared' && ($s->key !== null || $s->keys_only)) {
			$this->function->instructions[] = new lowered_owner_write($key, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $key);
			++$this->next_guard;
		}
		if ($key->type === 'string') {
			$this->function->instructions[] = new lowered_string_init($key, '', null);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $key);
			++$this->next_guard;
		}
		if ($s->keys_only) {
			$this->hash_key_loop($s, $table, $position, $limit, $key);
			return;
		}
		$element_type = $weak?->iteration_slot()->value ?? match ($contract?->kind->value ?? $table->type) {
			'hash_record', 'hash_record_string' => $this->declarations->layout($type->value_type, $this->function, true)->name,
			'hash_string_string', 'hash_string_int64' => 'string', 'hash_callable', 'hash_integer_owner' => 'shared', 'hash_byte' => 'u8', 'hash_vector' => 'vector', 'hash_nested' => 'hash_int64', default => 'i64',
		};
		$out = $borrow ? $this->function->temporary_place($element_type) : ($contract === null ? $this->function->place($element_type) : $this->record_slot($type->value_type));
		if ($out->type === 'string' && !$borrow) {
			$this->function->instructions[] = new lowered_string_init($out, '', null);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $out);
			++$this->next_guard;
		}
		if (in_array($out->type, ['shared', 'weak'], true) && !$borrow) {
			$this->function->instructions[] = new lowered_owner_write($out, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($out->type), $out);
			++$this->next_guard;
		}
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
	}

	/** Visit only the keys, without reading or copying the associated values. */
	private function hash_key_loop(ast_foreach_statement $s, scalar_place $table, scalar_place $position, string $limit, scalar_place $key): void
	{
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::hash_select, [$table, $position, $limit, $key]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $key) {
			if ($s->destination === $s->value && $key->type === 'string') {
				$copy = $this->function->place('string');
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $copy, $key);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $copy);
				++$this->next_guard;
				$this->locals[spl_object_id($s->value)] = $copy;
			} elseif ($s->destination === $s->value && $key->type === 'i64') {
				$this->initialize($s->value, $this->function->load($key));
			} elseif ($key->type === 'string' && ($dest = $this->locals[spl_object_id($s->destination)] ?? null) instanceof scalar_place && $dest->type === 'string') {
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $dest, $key);
			} else {
				$this->publish_iteration_value($s, $key);
				$this->locals[spl_object_id($s->value)] = $key;
			}
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
