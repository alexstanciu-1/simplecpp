<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/weak_hashes.php';

/**
 * Concrete key and value layout used when each hash entry owns a record with managed fields.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
final readonly class lowered_record_table
{
	/** PROPERTIES */
	public builtin_drop $kind;
	public string $element;
	public string $name;
	public bool $authored_drop;
	public bool $optional;

	/** CONSTRUCTOR */
	/** @param list<list<string>> $shared_fields Paths in declaration order.
	 * @param list<lowered_subobject_drop> $drops Authored callbacks in destruction order. */
	private function __construct(builtin_drop $kind, string $element, public array $shared_fields, public array $drops, bool $optional = false)
	{
		$this->kind = $kind;
		$this->element = $element;
		$this->name = $kind->value . '_' . $element;
		$this->authored_drop = (bool)$drops;
		$this->optional = $optional;
	}

	/** STATIC METHODS */
	/** Derive the table entry contract from the prepared hash type. */
	public static function from(type_definition $type): ?self
	{
		$kind = Scalar_Function_Lowering::record_hash($type);
		if ($kind === null) return null;
		$value = $type->collection_element();
		if ($value instanceof nullable_record_type_definition) {
			$optional = $value;
			$payload = $optional->payload_type;
			$drop = $payload->declaration->method('__destruct') === null ? [] : [
				new lowered_subobject_drop(['payload'], $payload->name, 'r_' . Lowered_Declarations::symbol($payload->name)),
			];
			return new self($kind, Lowered_Declarations::optional_record_name($optional), [], $drop, true);
		}
		if (!Lowered_Declarations::managed_record($value)) return null;
		$owners = [];
		$drops = [];
		if (!self::members($value, [], $owners, $drops)) return null;
		return new self($kind, 'r_' . Lowered_Declarations::symbol($value->name), $owners, array_reverse($drops));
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
			if (Resolved_Value::shared_payload($member) !== null) $owners[] = $next;
			elseif ($member instanceof record_type_definition) {
				if ($member->declaration->kind !== record_kind::structure || !self::members($member, $next, $owners, $drops)) return false;
			} elseif ($member->scalar_kind() !== value_kind::string && vector_storage_kind::of($member) !== vector_storage_kind::integers
				&& !Lowered_Declarations::integer($member) && !Scalar_Function_Lowering::word_scalar($member)) return false;
		}
		if ($type->declaration->method('__destruct') !== null)
			$drops[] = new lowered_subobject_drop($path, $type->name, 'r_' . Lowered_Declarations::symbol($type->name));
		return true;
	}
}


/**
 * Key transports shared by nullable scalar and managed entries.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
enum lowered_nullable_hash_key: string
{
	case integer = 'i64';
	case text = 'string';

	/** Select a supported key transport for a native hash with optional values. */
	public static function for_type(type_definition $key): ?self
	{
		if (!$key->hash_key_supported()) return null;
		return match (true) {
			$key->signed_word_scalar() => self::integer,
			$key->scalar_kind() === value_kind::string => self::text,
			default => null,
		};
	}

	public function native_type(): string
	{
		return $this === self::text ? 'scpp::string' : 'int64_t';
	}

	public function native_policy(): string
	{
		return $this === self::text ? 'scpp_ir::string_identity' : 'scpp_ir::integer_identity';
	}
}

/**
 * Owning application tables whose whole field can take a fully constructed replacement.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
enum lowered_hash_storage: string
{
	case integer_vectors = 'hash_vector';
	case string_integer_tables = 'hash_nested_integer';
	case string_string_tables = 'hash_nested_string';
	case string_vectors = 'hash_string_vector';
	case word_sequences = 'hash_integer_sequence';
	case string_sequences = 'hash_string_sequence';
	case string_text_vectors = 'hash_string_vector_string';
	case string_integer_table_maps = 'hash_string_integer_table_map';
	case string_text_tables = 'hash_string_text_table';
	case optional_text = 'hash_optional_text';
	case integer_optional_text = 'hash_integer_optional_text';
	case integer_optional_vector = 'hash_integer_optional_vector';
	case string_optional_vector = 'hash_string_optional_vector';
	case optional_text_tables = 'hash_optional_text_table';
	case string_observer_tables = 'hash_string_observer_table';
	case integer_owner_tables = 'hash_string_integer_owner_table';
	case word_observer_tables = 'hash_integer_observer_table';
	case grouped_owner_tables = 'hash_integer_grouped_owner_table';
	case word_owner_tables = 'hash_integer_name_owner_table';
	case word_flag_tables = 'hash_integer_flag_table';
	case string_owner_tables = 'hash_string_owner_table';
	case string_vector_tables = 'hash_string_vector_table';
	case string_owners = 'hash_callable';
	case identity_owners = 'hash_identity_owner';
	case integer_owners = 'hash_integer_owner';

	/** Independent inner snapshots preserve the prepared outer key representation. */
	public function nested_key(): ?string
	{
		return match ($this) {
			self::word_sequences, self::grouped_owner_tables, self::word_observer_tables, self::word_owner_tables, self::word_flag_tables => 'i64',
			self::string_vectors, self::string_text_vectors, self::string_vector_tables,
			self::string_sequences, self::string_integer_tables, self::string_string_tables, self::string_owner_tables, self::integer_owner_tables,
			self::string_observer_tables, self::string_integer_table_maps, self::string_text_tables, self::optional_text_tables => 'string',
			default => null,
		};
	}

	public function nested_table(): bool
	{
		return $this->nested_key() !== null;
	}

	/** A cursor and its nested snapshot must agree on the key transport. */
	public function key_slot(): string
	{
		return $this->nested_key() ?? $this->native_optional_key()?->value ?? match ($this) {
			self::optional_text, self::string_owners => 'string',
			self::identity_owners => 'shared',
			default => 'i64',
		};
	}

	/** Copying a table copies these values. A shared slot retains its original pointee. */
	public function entry_lifetime(): ?builtin_drop
	{
		return match ($this) {
			self::integer_vectors, self::string_vectors => builtin_drop::vector,
			self::string_text_vectors => builtin_drop::vector_string,
			self::string_sequences, self::word_sequences => builtin_drop::sequence,
			self::string_integer_tables => builtin_drop::hash_int64,
			self::string_string_tables => builtin_drop::hash_string,
			self::string_vector_tables => builtin_drop::hash_string_vector,
			self::string_integer_table_maps => builtin_drop::hash_nested_integer,
			self::string_text_tables => builtin_drop::hash_string_string,
			self::optional_text, self::integer_optional_text => builtin_drop::nullable_string,
			self::integer_optional_vector, self::string_optional_vector => null,
			self::optional_text_tables => builtin_drop::hash_optional_text,
			self::string_observer_tables => builtin_drop::hash_weak_string,
			self::integer_owner_tables => builtin_drop::hash_integer_owner,
			self::word_observer_tables => builtin_drop::hash_weak_string,
			self::word_owner_tables => builtin_drop::hash_callable,
			self::grouped_owner_tables => builtin_drop::hash_string_integer_owner_table,
			self::word_flag_tables => builtin_drop::hash_string,
			self::string_owner_tables => builtin_drop::hash_callable,
			self::identity_owners, self::string_owners, self::integer_owners => builtin_drop::shared,
		};
	}

	/** A native optional value can use the table's ordinary typed copy, move and destruction. */
	public function native_optional_value(): ?string
	{
		return $this->native_optional_key() === null ? null : type_registry::OPTIONAL_TABLE_VALUE;
	}

	public function native_optional_key(): ?lowered_nullable_hash_key
	{
		return match ($this) {
			self::integer_optional_vector => lowered_nullable_hash_key::integer,
			self::string_optional_vector => lowered_nullable_hash_key::text,
			default => null,
		};
	}

	public function native_optional_table(): ?string
	{
		$type = $this->native_optional_value();
		$key = $this->native_optional_key();
		return $type === null || $key === null ? null
			: "scpp_ir::application_hash<{$key->native_type()}, scpp::$type, {$key->native_policy()}>";
	}
}

/**
 * Key transports available for the shared nullable-word value layout.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
enum lowered_optional_word_table: string
{
	case integer = 'hash_optional_word';
	case text = 'hash_string_optional_word';

	public static function for_key(type_definition $key): ?self
	{
		return match (lowered_nullable_hash_key::for_type($key)) {
			lowered_nullable_hash_key::integer => self::integer,
			lowered_nullable_hash_key::text => self::text,
			default => null,
		};
	}

	public function key_slot(): string
	{
		return ($this === self::text ? lowered_nullable_hash_key::text : lowered_nullable_hash_key::integer)->value;
	}

	public function native_type(): string
	{
		return $this === self::text ? 'scpp_ir::string_optional_word_hash' : 'scpp_ir::optional_word_hash';
	}
}

/**
 * Short-lived reference to an existing value, selected after operand effects.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
final readonly class lowered_hash_slot implements lowered_operation
{
	public function __construct(public scalar_place $table, public int|string|scalar_place $key, public scalar_place $slot, public bool $record_payload = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * A synchronous writable traversal holds a checked borrow of the selected physical slot.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
final class lowered_hash_binding implements lowered_operation
{
	public function __construct(
		public private(set) scalar_place $table,
		public private(set) scalar_place $position,
		public private(set) scalar_place $slot,
		public private(set) bool $native_cursor,
	)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Concrete scalar hash operations. A writable traversal binding retains its key and reloads the value on access.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
trait Lowered_Hashes
{
	/** Append under the integer-keyed table's existing next-key and overflow rules. */
	private function hash_append(ast_append_statement $statement): void
	{
		$type = $statement->receiver->type_def();
		if (!$type->key_type->signed_word_scalar()) Scalar_Lowering::unsupported($statement);
		$table = $this->collection_place($statement->receiver);
		if (self::optional_hash_entry($type)) {
			$value = $this->optional_hash_value($type->value_type, $statement->value, $statement->conversion());
		} elseif (self::native_integer_hash($type) !== null) {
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
	private function map_read(prepared_map_lookup $lookup, scalar_place $out, bool $presence = false, ?\Closure $fallback = null): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($lookup, $out, $presence, $fallback) {
			$receiver = $lookup->probe->receiver;
			$checked = $lookup->probe->receiver_access === record_access::checked_inline;
			$this->declarations->require_generic_layout($receiver->member_type());
			if ($presence && $checked) {
				$slot = $this->optional_collection_receiver($receiver);
				$owner = $slot->payload;
				$position = $this->optional_provider_probe($lookup->probe, $slot);
			} else {
				$owner = $checked ? $this->checked_record_payload($receiver) : $this->inline_receiver($receiver);
				$position = $this->bound_call($lookup->probe, $this->published_direct_signature($lookup->probe), null, $owner);
			}
			$hit = $this->label('found');
			$miss = $this->label('missing');
			$done = $this->label('lookup_done');
			$this->function->instructions[] = new lowered_branch('eq', $position, 0, $miss, $hit);
			$this->function->instructions[] = $miss;
			if ($fallback) $this->scoped($fallback);
			elseif ($presence) $this->function->store($out, 0);
			elseif (self::record_carrier($lookup->return_type_def())) {
				$this->scoped(fn() => $this->function->store($this->function->field($out, 'present'), 0));
			}
			elseif ($out->type === 'shared') $this->function->instructions[] = new lowered_owner_write($out, owner_opcode::empty, null, null, false);
			else $this->scoped(fn() => $this->clear_direct_carrier($out));
			$this->jump($done);
			$this->function->instructions[] = $hit;
			$this->scoped(function () use ($lookup, $position, $owner, $out, $presence) {
				$read = $lookup->read;
				$index = $this->function->define(scalar_opcode::add, [$position, -1]);
				if ($lookup->erase_expired !== null) {
					$this->lock_cache_entry($lookup, $owner, $index, $out);
					return;
				}
				if ($presence) {
					// The provider returned a live ordinal. No user operation intervenes before this observation.
					$type = $lookup->values->type_def();
					$values = $this->function->field($owner, $lookup->values->short_name);
					$slot = $this->function->temporary_place($this->sequence_type($type));
					$this->sequence_op(sequence_action::select, $type, $values, $slot, $index);
					$this->function->store($out, $this->slot_presence(
						self::record_carrier($read->type_def()) ? $this->optional_record_parts($slot) : $slot,
						carrier_storage::of($read->type_def())));
					return;
				}
				$id = spl_object_id($read->arguments[0]);
				$this->locals[$id] = $index;
				$signature = $this->published_direct_signature($read);
				if ($out->type === 'shared') {
					$this->bound_call($read, $signature, $out, $owner);
				} elseif ($lookup->immediate) {
					if ($read->type_def() instanceof record_type_definition || $out->type === 'string') {
						$this->bound_call($read, $signature, $out, $owner);
					} else $this->function->store($out, $this->bound_call($read, $signature, null, $owner));
				} elseif (value_projection::resolve($read->type_def()) === value_projection::nullable) {
					$this->bound_call($read, $signature, $out, $owner);
				} elseif ($read->type_def() instanceof record_type_definition) {
					$this->bound_call($read, $signature, $this->function->field($out, 'payload'), $owner);
					$this->function->store($this->function->field($out, 'present'), 1);
				} elseif ($out->type === 'nullable_string') {
					$text = $this->string_literal_slot('');
					$this->bound_call($read, $signature, $text, $owner);
					if (carrier_storage::reserved_layout($out->type) !== null) {
						$this->function->define(scalar_opcode::nullable_take, [$out, $text]);
					} else $this->function->instructions[] = new lowered_nullable_string_write($out, $text);
				} else {
					$word = $this->bound_call($read, $signature, null, $owner);
					$this->function->store($this->function->field($out, 'payload'), $word);
					$this->function->store($this->function->field($out, 'present'), 1);
				}
				unset($this->locals[$id]);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
		});
	}

	/** Consume one prepared position. Expiry removes that slot without searching or copying its key again. */
	private function lock_cache_entry(prepared_map_lookup $lookup, scalar_place $owner, int|string $index, scalar_place $out): void
	{
		$type = $lookup->values->type_def();
		$values = $this->function->field($owner, $lookup->values->short_name);
		$weak = $this->function->temporary_place($this->sequence_type($type));
		$this->sequence_op(sequence_action::select, $type, $values, $weak, $index);
		$selected = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::lock, $weak, null, true);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
		++$this->next_guard;
		$expired = $this->label('expired');
		$deliver = $this->label('deliver_lock');
		$this->function->instructions[] = new lowered_branch('eq', $this->function->define(scalar_opcode::owner_present, [$selected]), 0, $expired, $deliver);
		$this->function->instructions[] = $expired;
		$remove = $lookup->erase_expired;
		$id = spl_object_id($remove->arguments[0]);
		$this->locals[$id] = $index;
		$this->bound_call($remove, $this->published_direct_signature($remove), null, $owner);
		unset($this->locals[$id]);
		$this->jump($deliver);
		$this->function->instructions[] = $deliver;
		$this->function->instructions[] = new lowered_owner_write($out, owner_opcode::take, $selected, null, false);
	}

	/** Deliver one scalar word from the selected entry or its lazy fallback. */
	private function map_word(ast_binary_expression $source, prepared_map_lookup $lookup): string
	{
		$out = $this->function->place();
		$this->map_read($lookup, $out, fallback: function () use ($source, $out) {
			if ($source->right->completion() === return_behavior::no_continuation) $this->write_selected_value($out, $source->right);
			else $this->function->store($out, $this->word_operand($source->type_def(), $source->right, $source->right_conversion));
		});
		return $this->function->load($out);
	}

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
				$table = $this->hash_lookup_receiver($operand);
				$args[0] = new lowered_runtime_argument(substr($fn->parameters[0]->cpp_type(), strlen('scpp::')), $table);
			} else {
				$key = $this->hash_key($operand);
				$args[1] = new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'exact_int', $key);
			}
		}
		$this->function->instructions[] = new lowered_runtime_call($fn->symbol, $fn->header, [$args[0], $args[1]], $out, native_access::method);
		return true;
	}

	/** A missing key and a present empty carrier both take the absent branch. Ordinary reads stay checked. */
	private function published_optional_lookup(ast_index_expression $entry, scalar_place $table, scalar_place $key, scalar_place $out): void
	{
		$type = $entry->receiver->type_def();
		$probe = $type->lower_cpp_coalescing_lookup($entry->index, 'table', 'key');
		$recipe = new cpp_inline_adapter('optional_lookup', [
			new cpp_adapter_parameter($type, 'table', cpp_adapter_mode::const_reference),
			new cpp_adapter_parameter($type->key_type, 'key', cpp_adapter_mode::const_reference),
		], $type->value_type, "const auto snapshot = $probe; if (snapshot.found) return snapshot.value; return {};", false, headers: $type->cpp_headers());
		$this->numeric_recipe($recipe, [new lowered_runtime_argument($table->type, $table), new lowered_runtime_argument('string', $key)], $out);
	}

	/** Snapshot a coalescing lookup before lowering either branch of its consumer. */
	private function coalescing_hash_lookup(ast_index_expression $index): scalar_place
	{
		$type = $index->receiver->type_def();
		if (self::optional_word_hash($type) !== null) {
			$out = $this->optional_word_slot($type->value_type);
			$table = $this->collection_place($index->receiver);
			$transport = $this->optional_hash_transport($out);
			$this->function->define(scalar_opcode::hash_probe, [$table, $this->hash_key($index->index), $transport]);
			$this->copy_optional_hash_fields($out, $transport);
			return $out;
		}
		if ($index->coalescing_lookup !== null && self::word_hash_storage($type) === builtin_drop::hash_owner) {
			$this->carrier_layout('ir_nullable_int64');
			$out = $this->function->place('ir_nullable_int64');
			$payload = $this->function->field($out, 'payload');
			$this->function->store($payload, 0);
			$table = $this->collection_place($index->receiver);
			$key = $this->hash_key($index->index);
			$present = $this->function->define(scalar_opcode::hash_probe, [$table, $key, $payload]);
			$this->function->store($this->function->field($out, 'present'), $present);
			return $out;
		}
		if ($index->coalescing_lookup === null || (self::word_hash_storage($type) === null && !self::string_hash($type))) Scalar_Lowering::unsupported($index);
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
				if ($source->right->completion() === return_behavior::no_continuation) $this->discard_expression($source->right);
				elseif ($source->left->type_def() === $source->right->type_def() && self::optional_word_hash($source->left->receiver->type_def()))
					$this->function->store($out, $this->checked_payload($this->carrier_operand($source->right), scalar_opcode::coalesce_checked));
				else $this->function->store($out, $this->word_operand($source->type_def(), $source->right, $source->right_conversion));
			});
		});
		return $this->function->load($out);
	}

	/** Probe an application table once and snapshot the selected value before control branches. */
	private function probe_application_hash(ast_index_expression $index, scalar_place $out): string
	{
		$table = $this->hash_lookup_receiver($index->receiver);
		$lifetime = lowered_hash_storage::tryFrom($table->type)?->entry_lifetime();
		if (!in_array($lifetime, [builtin_drop::nullable_string, builtin_drop::shared], true)
			&& !in_array($table->type, ['hash_record', 'hash_record_string'], true)) Scalar_Lowering::unsupported($index);
		return $this->function->define(scalar_opcode::hash_probe, [$table, $this->hash_key($index->index), $out]);
	}

	/** Select one owned result from an optional table hit or the lazy fallback. */
	private function coalesce_hash_owner(scalar_place $slot, ast_binary_expression $source, bool $initialize): void
	{
		if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		$this->scoped(function () use ($slot, $source) {
			$selected = $this->empty_shared_slot();
			$this->probe_application_hash($source->left, $selected);
			$fallback = $this->label('absent');
			$done = $this->label('selected');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->define(scalar_opcode::owner_present, [$selected]), 0, $done, $fallback);
			$this->function->instructions[] = $fallback;
			$this->scoped(function () use ($source, $selected) {
				if ($source->right->completion() === return_behavior::no_continuation) $this->discard_expression($source->right);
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
		} elseif ($receiver instanceof ast_call_expression && ($receiver->implementation() instanceof ast_function_declaration || $receiver->implementation() instanceof generic_call_binding) && $receiver->reference_origin() === null) {
			$place = $this->call($receiver);
			if (!$place instanceof scalar_place) Scalar_Lowering::unsupported($receiver);
		} elseif ($receiver instanceof ast_name_expression && vector_storage_kind::of($receiver->type_def()) === vector_storage_kind::integers) {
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
			elseif (native_index_layout::of($receiver->type_def()) === native_index_layout::dense) $operand = $this->word_operand(type_registry::integer(), $key, $conversion);
			else Scalar_Lowering::unsupported($key);
			$args[] = new lowered_runtime_argument($operand instanceof scalar_place ? 'string' : 'exact_int', $operand);
		}
		if ($method === 'isset' && ($map = $receiver->type_def()) instanceof hash_type_definition) {
			$header = $map->indexed_presence_header() ?? Scalar_Lowering::unsupported($receiver);
			return new lowered_runtime_call('scpp::php::isset', $header, $args, $out);
		}
		return new lowered_runtime_call($method, self::native_storage_type($receiver->type_def())->cpp_headers()[0], $args, $out, native_access::method, float_result_bits: $float_result_bits);
	}

	/** These scalar tables have a concrete runtime ABI shared with native function parameters. */
	public static function native_integer_hash(type_definition $type): ?builtin_drop
	{
		if (native_index_layout::of($type) !== native_index_layout::table) return null;
		$key = $type->collection_key();
		$value = $type->collection_element();
		if ($key->signed_word_scalar()) {
			if (self::byte_hash_value($value)) return builtin_drop::hash_byte;
			if ($value->signed_word_scalar()) return builtin_drop::hash_int64;
		}
		if ($key->scalar_kind() === value_kind::string && $value->signed_word_scalar()) return builtin_drop::hash_string;
		return null;
	}

	/** Byte tables retain the unsigned eight-bit scalar representation. */
	private static function byte_hash_value(type_definition $value): bool
	{
		return $value->scalar_kind() === value_kind::integer && Lowered_Declarations::integer_layout_kind($value) === 'u8'
			&& type_registry::is_numeric_scalar($value);
	}

	/** Reuse the ordinary table slot for a by-value descriptor. */
	public static function table_drop(type_definition $type): ?builtin_drop
	{
		return self::word_hash_storage($type) ?? self::record_hash($type) ?? self::application_hash_result($type);
	}

	/** Use the table's published slot or its owned application layout. */
	public static function collection_slot(type_definition $type): ?string
	{
		if (native_index_layout::of($type) === native_index_layout::table) {
			if (self::published_text_collection($type)) return self::native_value_name($type);
			return lowered_record_table::from($type)?->name ?? self::table_drop($type)?->value;
		}
		if (self::nullable_native_vector($type) || self::nullable_hash($type) || vector_storage_kind::of($type) === vector_storage_kind::floating) return self::native_value_name($type);
		return null;
	}

	/** Select the builtin storage kind for an admitted record hash. */
	public static function record_hash(type_definition $type): ?builtin_drop
	{
		if (native_index_layout::of($type) !== native_index_layout::table) return null;
		$value = $type->collection_element();
		if ($value instanceof nullable_record_type_definition && $value->supports_collection_copy()) $value = $value->payload_type;
		if (!$value instanceof record_type_definition || $value->declaration->kind !== record_kind::structure) return null;
		return match (lowered_nullable_hash_key::for_type($type->collection_key())) {
			lowered_nullable_hash_key::text => builtin_drop::hash_record_string,
			lowered_nullable_hash_key::integer => builtin_drop::hash_record,
			default => null,
		};
	}

	private function register_record_table(lowered_record_table $table, hash_type_definition $type): void
	{
		$this->function->record_tables[$table->name] = $table;
		if ($type->value_type instanceof nullable_record_type_definition) $this->optional_record_layout($type->value_type, $type->value_type->payload_type->declaration);
		elseif ($this->declarations->layout($type->value_type, $this->function, true)->ordered_inline_cleanup) Scalar_Lowering::unsupported($type->value_type->declaration);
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

	/** Prepared enum tags, booleans and exact integers fit the same internal word slots. */
	public static function word_hash_storage(type_definition $type): ?builtin_drop
	{
		if (($native = self::native_integer_hash($type)) !== null) return $native;
		if (native_index_layout::of($type) !== native_index_layout::table) return null;
		$value = $type->collection_element();
		if ($value->scalar_kind() !== value_kind::boolean && !$value->integer_fits_int64()
			&& !Lowered_Declarations::integer($value)) return null;
		if (Lowered_Declarations::owner_kind($type->collection_key()) === builtin_drop::shared) return builtin_drop::hash_owner;
		if ($type->collection_key()->scalar_kind() === value_kind::string) return builtin_drop::hash_string;
		return Lowered_Declarations::word_hash_key($type->collection_key()) ? builtin_drop::hash_int64 : null;
	}

	/** Select the owner table supported by the prepared key and value types. */
	public static function owner_hash_kind(type_definition $type): ?builtin_drop
	{
		if (native_index_layout::of($type) !== native_index_layout::table || !Lowered_Declarations::shared_slot($type->collection_element())) return null;
		return match (true) {
			Lowered_Declarations::owner_kind($type->collection_key()) === builtin_drop::shared => builtin_drop::hash_identity_owner,
			Lowered_Declarations::word_hash_key($type->collection_key()) => builtin_drop::hash_integer_owner,
			$type->collection_key()->scalar_kind() === value_kind::string => builtin_drop::hash_callable,
			default => null,
		};
	}

	/** Owning table results cross the call boundary through caller-provided storage. */
	public static function application_hash_result(type_definition $type): ?builtin_drop
	{
		$kind = self::application_hash_field($type);
		return $kind !== null && (lowered_hash_storage::tryFrom($kind) !== null || lowered_optional_word_table::tryFrom($kind) !== null)
			? builtin_drop::from($kind) : null;
	}

	/** The value layout and key transport qualify independently. */
	public static function optional_word_hash(type_definition $type): ?lowered_optional_word_table
	{
		if (native_index_layout::of($type) !== native_index_layout::table || self::optional_word_layout($type->collection_element()) === null) return null;
		return lowered_optional_word_table::for_key($type->collection_key());
	}

	/** Scalar carriers can transfer their presence and payload through the table's word ABI. */
	private static function optional_word_layout(type_definition $type): ?string
	{
		$kind = self::optional_collection_element($type);
		return $kind !== null && lowered_layout::carrier_layout_name($kind) ? $kind : null;
	}

	/** Packed carriers keep their source layout outside the native hash boundary. */
	private function optional_hash_transport(scalar_place $value): scalar_place
	{
		if (!isset(lowered_layout::NARROW_NULLABLE_PAYLOADS[$value->type])) return $value;
		$this->carrier_layout('ir_nullable_int64');
		return $this->function->place('ir_nullable_int64');
	}

	private function copy_optional_hash_fields(scalar_place $destination, scalar_place $source): void
	{
		if ($destination === $source) return;
		foreach (['present', 'payload'] as $field) {
			$value = $this->function->load($this->function->field($source, $field));
			$this->function->store($this->function->field($destination, $field), $value);
		}
	}

	private function optional_hash_value(type_definition $type, ast_expression $value, int $conversion): scalar_place
	{
		$item = $this->optional_collection_value($type, $value, $conversion);
		$transport = $this->optional_hash_transport($item);
		$this->copy_optional_hash_fields($transport, $item);
		return $transport;
	}

	/** Project nullable presence separately from membership on any admitted optional table. */
	private static function optional_hash_entry(type_definition $type): bool
	{
		if (self::optional_word_hash($type) !== null || (native_index_layout::of($type) === native_index_layout::table && self::published_optional_collection($type))) return true;
		$kind = lowered_hash_storage::tryFrom(self::application_hash_field($type) ?? '');
		return $kind?->entry_lifetime() === builtin_drop::nullable_string || $kind?->native_optional_value() !== null;
	}

	private static function native_optional_hash_read(ast_index_expression $source): bool
	{
		$table = lowered_hash_storage::tryFrom(self::application_hash_field($source->receiver->type_def()) ?? '');
		return $table?->native_optional_value() !== null;
	}

	private function optional_word_slot(type_definition $type): scalar_place
	{
		$kind = self::optional_word_layout($type);
		$this->carrier_layout($kind);
		return $this->function->place($kind);
	}

	/** A writable path needs a nested table recipe or one of the dedicated outer adapters. */
	private static function nested_hash_mutation(type_definition $root): bool
	{
		$kind = self::application_hash_field($root);
		return $kind !== null && (lowered_hash_storage::tryFrom($kind)?->nested_table()
			|| in_array($kind, ['hash_vector', 'hash_optional_text', 'weak_identity_flags', 'weak_identity_owners'], true));
	}

	/** Select the concrete table representation stored directly in a class field. */
	public static function application_hash_field(type_definition $type): ?string
	{
		if ($type instanceof weak_identity_provider) {
			return $type->value_binding() === weak_value_binding::word ? 'weak_identity_flags' : 'weak_identity_owners';
		}
		if (native_index_layout::of($type) !== native_index_layout::table) return null;
		if (($optional_word = self::optional_word_hash($type)) !== null) return $optional_word->value;
		$key = $type->collection_key();
		$value = $type->collection_element();
		$application = $type instanceof application_collection_type;
		$word = Lowered_Declarations::word_hash_key($key);
		if ($application && self::nullable_native_vector($value) && $value->supports_collection_copy()
			&& $value->storage === type_registry::OPTIONAL_TABLE_VALUE) {
			if (lowered_nullable_hash_key::for_type($key) === lowered_nullable_hash_key::text) return lowered_hash_storage::string_optional_vector->value;
			if ($word) return lowered_hash_storage::integer_optional_vector->value;
		}
		if (self::integer_vector_hash($type)) return lowered_hash_storage::integer_vectors->value;
		$row = match (true) {
			$word => self::word_key_row($value, $application),
			$key->scalar_kind() === value_kind::string => self::text_key_row($value, $application),
			default => null,
		};
		return $row?->value ?? lowered_weak_hash::from_type($type)?->value ?? self::owner_hash_kind($type)?->value;
	}

	/** Select nested sequence and table entries supported by normalized word keys. */
	private static function word_key_row(type_definition $value, bool $application): ?lowered_hash_storage
	{
		if ($application && carrier_storage::of($value) === carrier_storage::nullable_text) return lowered_hash_storage::integer_optional_text;
		if (native_index_layout::of($value) === native_index_layout::dense) {
			if (Lowered_Declarations::sequence_handle($value->collection_element()) !== null) return lowered_hash_storage::word_sequences;
			return null;
		}
		if (lowered_weak_hash::from_type($value) === lowered_weak_hash::string_observers) return lowered_hash_storage::word_observer_tables;
		if (native_index_layout::of($value) === native_index_layout::table && $value->collection_key()->scalar_kind() === value_kind::string
			&& self::owner_hash_kind($value->collection_element()) === builtin_drop::hash_integer_owner) return lowered_hash_storage::grouped_owner_tables;
		if (self::owner_hash_kind($value) === builtin_drop::hash_callable) return lowered_hash_storage::word_owner_tables;
		return self::word_hash_storage($value) === builtin_drop::hash_string ? lowered_hash_storage::word_flag_tables : null;
	}

	/** Keep text-key entry recipes separate from the key and lifetime policy of the inner table. */
	private static function text_key_row(type_definition $value, bool $application): ?lowered_hash_storage
	{
		if ($application && carrier_storage::of($value) === carrier_storage::nullable_text) return lowered_hash_storage::optional_text;
		$layout = native_index_layout::of($value);
		if ($layout === native_index_layout::dense) {
			if (vector_storage_kind::of($value) === vector_storage_kind::integers) return lowered_hash_storage::string_vectors;
			if ($application && vector_storage_kind::of($value) === vector_storage_kind::strings) return lowered_hash_storage::string_text_vectors;
			$element = $value->collection_element();
			return self::nested_sequence($value) || Lowered_Declarations::vector_value_record($element)
				|| Lowered_Declarations::sequence_handle($element) !== null || self::native_integer_hash($element) === builtin_drop::hash_string
				? lowered_hash_storage::string_sequences : null;
		}
		if ($layout !== native_index_layout::table) return null;
		if ($value->collection_key()->scalar_kind() === value_kind::string) {
			$inner = $value->collection_element();
			if ($value instanceof application_collection_type && carrier_storage::of($inner) === carrier_storage::nullable_text) return lowered_hash_storage::optional_text_tables;
			if (self::word_hash_storage($inner) === builtin_drop::hash_int64) return lowered_hash_storage::string_integer_table_maps;
			if (self::string_hash($value)) return lowered_hash_storage::string_text_tables;
			if (vector_storage_kind::of($inner) === vector_storage_kind::integers) return lowered_hash_storage::string_vector_tables;
		}
		if (lowered_weak_hash::from_type($value) === lowered_weak_hash::string_observers) return lowered_hash_storage::string_observer_tables;
		return match (self::owner_hash_kind($value) ?? self::word_hash_storage($value)) {
			builtin_drop::hash_integer_owner => lowered_hash_storage::integer_owner_tables,
			builtin_drop::hash_callable => lowered_hash_storage::string_owner_tables,
			builtin_drop::hash_string => lowered_hash_storage::string_string_tables,
			builtin_drop::hash_int64 => lowered_hash_storage::string_integer_tables,
			default => null,
		};
	}

	private static function integer_vector_hash(type_definition $type): bool
	{
		return native_index_layout::of($type) === native_index_layout::table && $type->collection_key()->signed_word_scalar()
			&& vector_storage_kind::of($type->collection_element()) === vector_storage_kind::integers;
	}

	/** Initialize a hash local and arm its table cleanup. */
	private function hash_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$value = $type->value_type;
		$kind = match (true) {
			($application = self::application_hash_field($type)) !== null => builtin_drop::from($application),
			($record = self::record_hash($type)) !== null => $record,
			$type->key_type->signed_word_scalar() && self::native_integer_hash($value) === builtin_drop::hash_int64 => builtin_drop::hash_nested,
			default => self::word_hash_storage($type) ?? Scalar_Lowering::unsupported($local),
		};
		if (!$value instanceof nullable_record_type_definition && in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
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
		if ($src instanceof prepared_mutation) {
			$source = $this->collection_mutation_result($src,
				fn(scalar_place $target, $write) => $this->hash_snapshot($src->type_def(), $kind, $write->value));
			$this->function->define(scalar_opcode::hash_copy, [$slot, $source]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			return;
		}
		if (self::explicit_selection($src)) {
			$this->function->define(scalar_opcode::hash_init, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			$this->write_collection_conditional($src, function (ast_expression $arm) use ($slot, $kind) {
				$selected = $this->hash_snapshot($arm->type_def(), $kind, $arm);
				$this->function->define(scalar_opcode::collection_assign, [$slot, $selected]);
			});
			return;
		}
		if ($this->construct_shared_result($src, $slot, $kind)) return;
		if (($moved = self::moved_source($src)) !== null)
			$src = $moved;
		$src = $this->awaited_operand($src);
		if ($kind === builtin_drop::hash_callable && self::owner_optional($src->type_def()) === 'optional_owner_hash') {
			$this->function->define(scalar_opcode::hash_init, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			$this->scoped(fn() => $this->function->define(scalar_opcode::result_copy_payload, [$slot, $this->optional_operand($src, 'optional_owner_hash', value_conversion::identity)]));
			return;
		}
		if ($kind === builtin_drop::hash_string && self::nullable_hash($carrier = $src->type_def())) {
			$this->function->define(scalar_opcode::hash_init, [$slot]);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
			++$this->next_guard;
			$this->scoped(function () use ($slot, $carrier, $src) {
				$source = $this->runtime_carrier_operand($src);
				$bits = type_hash_int64_string::instance();
				$payload = $carrier->payload_type;
				$body = $payload === $bits ? 'out = carrier.value();' : 'const auto& rows = carrier.checked_ref(); '
					. 'scpp::int64 pos = 0; scpp::string key; ' . $payload->value_type->cpp_type() . ' value; '
					. 'const auto limit = rows.iteration_limit(); while (rows.iteration_next(pos,limit,key,value)) { out.set(key,static_cast<scpp::int64>(value)); }';
				$recipe = new cpp_inline_adapter('extract_word_hash', [new cpp_adapter_parameter($bits, 'out', cpp_adapter_mode::reference),
					new cpp_adapter_parameter($carrier, 'carrier', cpp_adapter_mode::const_reference)], type_void::instance(), $body, false, headers: $carrier->cpp_headers());
				$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
					[new lowered_runtime_argument('hash_int64_string_ref', $slot), new lowered_runtime_argument($source->type, $source)], null, adapter: new lowered_native_adapter($recipe));
			});
			return;
		}
		$read = $src instanceof ast_index_expression && native_index_layout::of($src->receiver->type_def()) === native_index_layout::table;
		$cursor_transform = $src instanceof ast_call_expression && ($recipe = $src->runtime_binding()) instanceof collection_transform_function
			&& self::uses_lowered_hash_cursor($recipe) ? $recipe : null;
		$transform = $src instanceof ast_call_expression && $src->runtime_binding() instanceof collection_transform_function
			? $this->runtime_binding($src, $src->type_def()) : null;
		$direct = $src instanceof ast_call_expression && ($src->implementation() instanceof ast_function_declaration || $src->implementation() instanceof generic_call_binding);
		if ($direct || $transform !== null || $cursor_transform !== null || $read || $src instanceof ast_keyed_collection_expression || ($src instanceof ast_collection_expression && !$src->elements)) $this->function->define(scalar_opcode::hash_init, [$slot]);
		elseif ($src instanceof ast_name_expression || $src instanceof ast_field_expression
			|| ($src instanceof ast_index_expression && native_index_layout::of($src->receiver->type_def()) === native_index_layout::dense
				&& self::sequence_collection_element($src->type_def()) === $kind->value))
			$this->function->define(scalar_opcode::hash_copy, [$slot, $this->collection_place($src)]);
		else Scalar_Lowering::unsupported($src);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($transform !== null) $this->scoped(function () use ($transform, $src, $slot) {
			$this->function->instructions[] = $this->runtime_call($transform, $src, $slot);
		});
		if ($cursor_transform !== null) {
			$this->begin_flow();
			$this->scoped(fn() => $this->transform_hash_entries($src, $cursor_transform, $slot));
		}
		if ($direct) $this->scoped(fn() => $this->call($src, $slot));
		if ($read) $this->hash_read_into($src, $slot);
		if ($src instanceof ast_keyed_collection_expression) $this->scoped(function () use ($src, $slot, $kind) {
			$weak = lowered_weak_hash::tryFrom($kind->value);
			$entry_lifetime = lowered_hash_storage::tryFrom($kind->value)?->entry_lifetime();
			$owner_kind = $weak !== null ? builtin_drop::weak : ($entry_lifetime === builtin_drop::shared ? $entry_lifetime : null);
			$optional_entry = self::optional_hash_entry($src->type_def());
			$element = $src->type_def()->collection_element();
			$optional_record = $element instanceof nullable_record_type_definition;
			$entries = [];
			foreach ($src->entries as $entry) {
				$owner_view = self::owner_slot_conversion($owner_kind, $entry->conversion);
				if (!$owner_view && !$optional_entry && !$optional_record && !in_array($kind, [builtin_drop::hash_byte, builtin_drop::hash_int64, builtin_drop::hash_string], true) && $entry->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($entry);
				$key = $this->hash_key($entry->key);
				$expr = $entry->value;
				if ($optional_record) {
					$value = $this->stage_optional_hash_record($element, $expr, $entry->conversion);
				} elseif ($optional_entry) {
					$value = $this->optional_hash_value($element, $expr, $entry->conversion);
				} elseif ($owner_kind !== null) {
					$value = $this->owner_snapshot($owner_kind, $expr, $entry->conversion);
				} elseif ($entry_lifetime === builtin_drop::vector_string) {
					$value = $this->string_vector_operand($expr, true);
				} elseif ($entry_lifetime === builtin_drop::vector) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $expr);
				} elseif ($entry_lifetime === builtin_drop::sequence) {
					$value = $this->sequence_snapshot($element, $expr);
				} elseif ($entry_lifetime === builtin_drop::hash_string_string) {
					$value = $this->opaque_slot($expr->type_def());
					$this->write_native_value($value, $expr->type_def(), $expr, $entry->conversion);
				} elseif ($entry_lifetime !== null) {
					$value = $this->function->place($entry_lifetime->value);
					$this->initialize_hash($value, $entry_lifetime, $expr);
				} elseif ($kind === builtin_drop::hash_nested) {
					$value = $this->function->place('hash_int64');
					$this->initialize_hash($value, builtin_drop::hash_int64, $expr);
				} elseif (isset($this->function->record_tables[$slot->type])
					|| in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true)) {
					$value = $this->stage_hash_record($expr);
				} else $value = $this->word_operand($element, $expr, $entry->conversion);
				$entries[] = [$slot, $key, $value];
			}
			$owner_entries = $entry_lifetime === builtin_drop::shared;
			if (!$optional_record && ($owner_entries || ($this->function->record_tables[$slot->type] ?? null)?->authored_drop || (in_array($kind, [builtin_drop::hash_record, builtin_drop::hash_record_string], true) && isset($this->function->destructors[$entries[0][2]->type])))) {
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

	private function set_text_entry(hash_type_definition $type, scalar_place $table, scalar_place|int|string $key, scalar_place $text): void
	{
		$this->function->instructions[] = new lowered_runtime_call('set', self::native_storage_type($type)->cpp_headers()[0],
			[new lowered_runtime_argument($table->type . '_ref', $table), new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'int', $key),
				new lowered_runtime_argument('string', $text)], null, native_access::method);
	}

	/** Borrow a text key only for a synchronous lookup with no intervening operand effects. */
	private function hash_key(ast_expression $e, bool $borrow_text = false): scalar_place|int|string
	{
		$type = $e->operand_type();
		if (Lowered_Declarations::owner_kind($type) === builtin_drop::shared) return $this->owner_snapshot(builtin_drop::shared, $e);
		$word = Lowered_Declarations::integer_word_storage($type);
		if ($word === 'u64') {
			// The native signed key and the source unsigned key have identical width and equality.
			$key = $this->function->place();
			$this->function->store($key, $this->value($e));
			return $this->function->load($key);
		}
		if ($word !== null) return $this->value($e);
		if ($type->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($e);
		if ($borrow_text) return $this->string_operand($e, $e->operand_conversion());
		$slot = $this->materialize_string($e, $e->operand_conversion());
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
		if (self::word_hash_storage($e->receiver->type_def()) === null) Scalar_Lowering::unsupported($e);
		$out = $this->function->place();
		$this->scoped(function () use ($e, $out) {
			$table = $e->receiver instanceof ast_call_expression && $e->receiver->reference_origin() === null
				? $this->scalar_collection_operand($e->receiver) : $this->collection_place($e->receiver);
			if ($e->receiver instanceof ast_index_expression && native_index_layout::of($e->receiver->receiver->type_def()) === native_index_layout::dense && $table->type === 'hash_string') {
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
				&& native_index_layout::of($sequence = $row->receiver->type_def()) === native_index_layout::dense) {
				$base = $this->sequence_source($row->receiver);
				$index = $this->value($row->index);
				// Check the outer access before evaluating the key. Borrow only after the key can no longer grow the vector.
				$this->sequence_op(sequence_action::select, $sequence, $base, index: $index);
				$key = $this->hash_key($e->index);
				$table = $this->function->temporary_place(builtin_drop::hash_callable->value);
				$this->sequence_op(sequence_action::select, $sequence, $base, $table, $index);
			} else {
				$table = $row instanceof ast_call_expression && $row->reference_origin() === null
					&& ($kind = self::application_hash_result($row->type_def()))
					? $this->hash_snapshot($row->type_def(), $kind, $row) : $this->collection_place($row);
				$key = $this->hash_key($e->index);
			}
			if ($e->coalescing_lookup !== null && $e->type_def() instanceof nullable_record_type_definition) {
				$done = $this->label('lookup_done');
				$this->branch_absent($this->function->define(scalar_opcode::hash_has, [$table, $key]), $done);
				$this->function->define(scalar_opcode::hash_read, [$table, $key, $out]);
				$this->function->instructions[] = $done;
				return;
			}
			$transport = $this->optional_hash_transport($out);
			$this->function->define(scalar_opcode::hash_read, [$table, $key, $transport]);
			$this->copy_optional_hash_fields($out, $transport);
		});
	}

	/** An indexed presence test never inserts and distinguishes an empty owner from a live one. */
	private function hash_entry_presence(ast_index_expression $entry): string
	{
		$type = $entry->receiver->type_def();
		if (native_index_layout::of($type) === native_index_layout::table && self::native_collection($type)) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($entry->receiver, 'isset', $entry->index, $out));
			return $this->function->load($out);
		}
		$owner = self::owner_hash_kind($type);
		$optional = value_projection::resolve($entry->type_def()) === value_projection::nullable;
		if (!$optional && self::native_integer_hash($type) === null && $owner === null) Scalar_Lowering::unsupported($entry);
		if ($owner !== null && $entry->receiver instanceof ast_index_expression
			&& $entry->receiver->receiver->type_def() instanceof nested_index_storage_type) {
			return $this->projected_entry_observation($entry);
		}
		$out = $this->function->place();
		$this->scoped(function () use ($entry, $owner, $out, $optional) {
			$table = $this->hash_lookup_receiver($entry->receiver);
			$key = $this->hash_key($entry->index);
			if ($optional) $this->function->store($out, $this->function->define(scalar_opcode::hash_has_value, [$table, $key]));
			else $this->probe_hash_entry($table, $key, $out, $owner !== null);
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
		$slot = $this->probed_hash_owner($table, $key);
		$this->function->store($out, $this->function->define(scalar_opcode::owner_present, [$slot]));
	}

	/** Keep an observed owner alive until the enclosing presence check finishes. */
	private function probed_hash_owner(scalar_place $table, scalar_place|int|string $key): scalar_place
	{
		$slot = $this->empty_shared_slot();
		$this->function->define(scalar_opcode::hash_probe, [$table, $key, $slot]);
		return $slot;
	}

	/** Snapshot a source place, keeping authored cleanup for actual expression results. */
	private function stage_hash_record(ast_expression $source): scalar_place
	{
		$type = $source->type_def();
		$value = $this->record_slot($type);
		$this->initialize_record_value($value, $source);
		if (!($source instanceof ast_name_expression && $source->local_binding() !== null)
			&& !$source instanceof ast_field_expression && !$source instanceof ast_this_expression
			&& !($source instanceof ast_call_expression && $source->reference_origin() !== null)) {
			$this->complete_record($type, $value, $source instanceof ast_struct_default);
		}
		return $value;
	}

	/** Keep presence and member cleanup in staging without an authored payload guard. */
	private function stage_optional_hash_record(nullable_record_type_definition $type, ast_expression $source, int $conversion /** uint16 */): scalar_place
	{
		$layout = $this->optional_record_layout($type, $source);
		$slot = $this->optional_record_parts($this->record_layout_slot($layout));
		$stage = new lowered_optional_record($slot->storage, $slot->payload, $slot->present, []);
		$this->arm_optional_record($stage);
		if ($conversion === (value_conversion::WRAP | value_conversion::identity)) {
			$this->copy_record($stage->payload, $this->stage_hash_record($source));
			$this->function->store($stage->present, 1);
		} elseif ($conversion === value_conversion::identity) {
			$this->copy_optional_record($stage, $this->optional_record_operand($source));
		} else $this->initialize_optional_record($stage, $source, $conversion);
		return $stage->storage;
	}

	private function set_published_hash(hash_type_definition $type, scalar_place $table, scalar_place $key, ast_expression $source, int $conversion): void
	{
		$value = $this->published_hash_value($type, $source, $conversion);
		$this->function->instructions[] = new lowered_runtime_call('set', $type->cpp_headers()[0], [
			new lowered_runtime_argument($table->type . '_ref', $table), new lowered_runtime_argument('string', $key),
			new lowered_runtime_argument($value->type, $value),
		], null, native_access::method);
	}

	/** Evaluate the indexed assignment and publish the replacement value. */
	private function hash_store(ast_index_assignment $s): void
	{
		if ($this->function->signature->shared?->collection) {
			$this->scoped(fn() => $this->element_store($s));
			return;
		}
		$type = $s->receiver->type_def();
		$conversion = $s->conversion();
		$owner_kind = match (true) {
			self::owner_hash_kind($type) !== null => builtin_drop::shared,
			lowered_weak_hash::from_type($type) !== null => builtin_drop::weak,
			default => null,
		};
		$owner_conversion = self::owner_slot_conversion($owner_kind, $conversion);
		$text_conversion = self::string_hash($type) && $conversion === (value_conversion::EXTRACT | value_conversion::identity);
		$optional_entry = self::optional_hash_entry($type);
		$element = $type->collection_element();
		if ($conversion !== value_conversion::identity && !$owner_conversion && !$text_conversion && !$optional_entry
			&& !$element instanceof nullable_record_type_definition && !$element->signed_word_scalar()
			&& $element->scalar_kind() !== value_kind::boolean && !self::byte_hash_value($element)) Scalar_Lowering::unsupported($s);
		$this->scoped(function () use ($s, $type, $element, $optional_entry, $owner_kind) {
			$table = $this->collection_place($s->receiver);
			$key = $this->hash_key($s->index);
			if ($type instanceof type_hash_mysqli_stmt_string || self::published_text_collection($type)) {
				$this->set_published_hash($type, $table, $key, $s->value, $s->conversion());
				return;
			}
			if (self::string_hash($type)) {
				$this->set_text_entry($type, $table, $key, $this->string_operand($s->value, $s->conversion()));
				return;
			}
			$entry_lifetime = lowered_hash_storage::tryFrom($table->type)?->entry_lifetime();
			if ($element instanceof nullable_record_type_definition) $value = $this->stage_optional_hash_record($element, $s->value, $s->conversion());
			elseif ($optional_entry) $value = $this->optional_hash_value($element, $s->value, $s->conversion());
			elseif ($owner_kind !== null) $value = $this->owner_snapshot($owner_kind, $s->value, $s->conversion());
			elseif ($entry_lifetime === builtin_drop::sequence) $value = $this->sequence_snapshot($s->value->type_def(), $s->value);
			elseif ($entry_lifetime === builtin_drop::vector_string) $value = $this->string_vector_operand($s->value, true);
			elseif ($entry_lifetime === builtin_drop::vector) $value = $this->scalar_collection_operand($s->value);
			elseif ($entry_lifetime === builtin_drop::hash_string_string) {
				$value = $this->opaque_slot($s->value->type_def());
				$this->write_native_value($value, $s->value->type_def(), $s->value, $s->conversion());
			} elseif ($entry_lifetime !== null) {
				$value = $this->function->place($entry_lifetime->value);
				$this->initialize_hash($value, $entry_lifetime, $s->value);
			}
			elseif ($table->type === 'hash_nested') $value = $this->reference($s->value);
			elseif (($this->function->record_tables[$table->type] ?? null)?->authored_drop) {
				$value = $this->stage_hash_record($s->value);
			} elseif (isset($this->function->record_tables[$table->type])) $value = $this->record_source($s->value);
			elseif (in_array($table->type, ['hash_record', 'hash_record_string'], true)) {
				$value = $this->stage_hash_record($s->value);
			} else $value = $this->word_operand($element, $s->value, $s->conversion());
			$this->function->define(scalar_opcode::hash_set, [$table, $key, $value]);
		});
	}

	/** Reacquire the stored hash for each cursor step and copy the selected entry out. */
	private function native_hash_loop(ast_foreach_statement $s): void
	{
		$source = $s->source_value;
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		$integer = type_registry::integer();
		$text = $type->iteration_key_type();
		$value_type = $type->iteration_value_type();
		if ($s->keys_only || $s->conversion !== value_conversion::identity || $text?->scalar_kind() !== value_kind::string) Scalar_Lowering::unsupported($s);
		$headers = $type->cpp_headers();
		if ($carrier !== null) {
			[$parameters, $args] = $this->nullable_collection_operands($source, null, false);
			$headers = [...$carrier->cpp_headers(), ...$headers];
			$receiver = $carrier->lower_cpp_borrow('receiver');
		} else {
			$table = $this->scalar_collection_operand($source);
			$parameters = [new cpp_adapter_parameter($type, 'receiver', cpp_adapter_mode::const_reference)];
			$args = [new lowered_runtime_argument($table->type, $table)];
			$receiver = 'receiver';
		}
		$initialize = $type->lower_cpp_iteration_initialize($receiver);
		$recipe = new cpp_inline_adapter('native_hash_limit', $parameters, $integer,
			"scpp::int64 iteration_position, iteration_limit; $initialize (void)iteration_position; return iteration_limit;", false, headers: $headers);
		$limit = $this->function->place();
		$this->numeric_recipe($recipe, $args, $limit);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$key = $s->key === null ? null : $this->string_literal_slot('');
		$word = Lowered_Declarations::word_value($value_type);
		$value = match (true) {
			$value_type->scalar_kind() === value_kind::string => $this->string_literal_slot(''),
			vector_storage_kind::of($value_type) === vector_storage_kind::strings => $this->string_vector_slot(),
			carrier_storage::of($value_type) === carrier_storage::nullable_text => $this->native_value_slot('nullable_string'),
			$word => $this->function->place(),
			default => $this->opaque_slot($value_type),
		};
		$parameters[] = new cpp_adapter_parameter($integer, 'iteration_position', cpp_adapter_mode::reference);
		$parameters[] = new cpp_adapter_parameter($integer, 'iteration_limit', cpp_adapter_mode::value);
		$args[] = new lowered_runtime_argument('int_ref', $position);
		$args[] = new lowered_runtime_argument('exact_int', $this->function->load($limit));
		if ($key !== null) {
			$parameters[] = new cpp_adapter_parameter($text, 'key', cpp_adapter_mode::reference);
			$args[] = new lowered_runtime_argument('string_ref', $key);
		}
		$parameters[] = new cpp_adapter_parameter($word ? $integer : $value_type, 'output', cpp_adapter_mode::reference);
		$args[] = new lowered_runtime_argument($word ? 'int_ref' : ($value_type->scalar_kind() === value_kind::string ? 'string_ref' : 'native_transfer'), $value);
		$key_name = $key === null ? null : 'key';
		if (!$word) $step = 'return ' . $type->lower_cpp_iteration_next($receiver, 'output', $key_name) . ';';
		else {
			$next = $type->lower_cpp_iteration_next($receiver, 'item', $key_name);
			$step = $value_type->cpp_type() . " item{}; const auto found = $next; if (found) output = item; return found;";
		}
		$recipe = new cpp_inline_adapter('native_hash_next', $parameters, type_registry::boolean(), $step, false, headers: $headers);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$check = $this->label('live_source');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$this->function->instructions[] = new lowered_branch('slt', $this->function->load($position), $this->function->load($limit), $check, $end);
		$this->function->instructions[] = $check;
		$ready = $this->function->place();
		$this->scoped(fn() => $this->numeric_recipe($recipe, $args, $ready));
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $key, $value) {
			if ($key !== null) {
				$this->locals[spl_object_id($s->key)] = $this->copy_string_slot($key);
			}
			$this->locals[spl_object_id($s->value)] = $value;
			$this->publish_iteration_value($s, $value);
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Bind each selected entry in the source traversal order. */
	private function hash_loop(ast_foreach_statement $s, ?\Closure $source = null): void
	{
		$type = $s->source_value->member_type();
		$value_type = $type->collection_element();
		$optional_record = $value_type instanceof nullable_record_type_definition;
		$application = Lowered_Declarations::owner_kind($type->collection_key()) === builtin_drop::shared || self::word_hash_storage($type) === null;
		$weak = lowered_weak_hash::from_type($type);
		$borrow = $application && $s->mode === iteration_delivery::borrowed_write;
		$optional_word = self::optional_word_hash($type);
		$native_optional = lowered_hash_storage::tryFrom(self::application_hash_field($type) ?? '')?->native_optional_value();
		if ((($weak?->iteration_slot() === builtin_drop::shared || $optional_word !== null || $native_optional !== null || $optional_record) && $borrow) || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$table = $source === null ? $this->scalar_collection_operand($s->source_value) : $source();
		$position = $this->function->place();
		$this->function->store($position, 0);
		$limit = $this->function->define(scalar_opcode::hash_limit, [$table]);
		$contract = $this->function->record_tables[$table->type] ?? null;
		$nested = lowered_hash_storage::tryFrom($table->type);
		$native_vector = self::published_text_collection($type) ? Lowered_Declarations::native_vector_storage($value_type) : null;
		$nested_element = $nested?->nested_table() ? $nested->entry_lifetime()->value : $native_vector;
		$key_kind = $nested_element !== null ? ($nested?->nested_key() ?? 'string')
			: ($optional_word?->key_slot() ?? $nested?->key_slot() ?? $weak?->key_slot() ?? match ($contract?->kind->value ?? $table->type) {
				'hash_string', 'hash_string_string', 'hash_record_string' => 'string',
				'hash_owner' => 'shared',
				default => 'i64',
			});
		$key = $this->function->place($key_kind);
		if ($key->type === 'shared' && ($s->key !== null || $s->keys_only)) {
			$this->function->instructions[] = new lowered_owner_write($key, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $key);
			++$this->next_guard;
		}
		if ($key->type === 'string') {
			$this->function->instructions[] = new lowered_string_init($key, '');
			$this->guard_native_slot($key);
		}
		if ($s->keys_only) {
			$this->hash_key_loop($s, $table, $position, $limit, $key);
			return;
		}
		$optional_layout = $optional_word === null ? null : self::optional_word_layout($value_type);
		$record_output = $optional_record ? $this->optional_iteration_slot($s, $value_type) : null;
		$element_type = $record_output?->storage->type ?? $optional_layout ?? $native_optional ?? $nested_element
			?? $nested?->entry_lifetime()?->value ?? $weak?->iteration_slot()->value ?? match ($contract?->kind->value ?? $table->type) {
				'hash_record', 'hash_record_string' => $this->declarations->layout($value_type, $this->function, true)->name,
				'hash_string_string', 'hash_string_int64' => 'string',
				'hash_byte' => 'u8',
				'hash_nested' => 'hash_int64',
				default => 'i64',
			};
		if ($optional_layout !== null) $this->carrier_layout($optional_layout);
		$out = $record_output?->storage ?? match (true) {
			$borrow => $this->function->temporary_place($element_type),
			$native_optional !== null => $this->opaque_slot($value_type),
			$contract !== null => $this->record_slot($value_type),
			default => $this->function->place($element_type),
		};
		if ($out->type === 'nullable_string' && !$borrow) {
			$this->function->define(scalar_opcode::error_init, [$out]);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::nullable_string, $out);
			++$this->next_guard;
		}
		if ($out->type === 'string' && !$borrow) {
			$this->function->instructions[] = new lowered_string_init($out, '');
			$this->guard_native_slot($out);
		}
		if (in_array($out->type, ['shared', 'weak'], true) && !$borrow) {
			$this->function->instructions[] = new lowered_owner_write($out, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($out->type), $out);
			++$this->next_guard;
		}
		if (!$borrow && ($nested_element !== null || $out->type === 'vector' || $out->type === 'hash_int64')) {
			if ($out->type === 'sequence') $this->sequence_op(sequence_action::initialize, $value_type, $out);
			else $this->function->define(in_array($out->type, ['vector', 'vector_string'], true)
				? scalar_opcode::vector_init : scalar_opcode::hash_init, [$out]);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($out->type), $out);
			++$this->next_guard;
		}
		$id = spl_object_id($s);
		$transport = $this->optional_hash_transport($out);
		// Native tables select by writing a key even when the loop binds only the value.
		$native_cursor = !$application || self::string_hash($type) || $native_vector !== null;
		$select_key = $s->key !== null || $native_cursor;
		$advance = function ($hit, $miss) use ($borrow, $application, $s, $table, $position, $limit, $transport, $key, $source, $select_key) {
			if ($source !== null) {
				$check = $this->label('live_source');
				$this->function->instructions[] = new lowered_branch('slt', $this->function->load($position), $limit, $check, $miss);
				$this->function->instructions[] = $check;
				$table = $source();
			}
			if ($borrow) {
				$args = [$table, $position, $limit];
				if ($select_key) $args[] = $key;
				$ready = $this->function->define(scalar_opcode::hash_select, $args);
			} elseif ($application && $s->key === null) {
				$ready = $this->function->define(scalar_opcode::hash_next_value, [$table, $position, $limit, $transport]);
			} else $ready = $this->function->define(scalar_opcode::hash_next, [$table, $position, $limit, $key, $transport]);
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $hit, $miss);
		};
		$drop = !$borrow ? ($this->function->destructors[$element_type] ?? null) : null;
		if ($drop !== null) {
			$first = $this->label('first');
			$empty = $this->label('empty');
			$this->scoped(fn() => $advance($first, $empty));
			$this->function->instructions[] = $first;
		}
		$this->scoped(function () use ($drop, $out, $transport, $advance, $id, $s, $table, $key, $borrow, $position, $optional_record, $native_cursor) {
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
			$this->scoped(function () use ($s, $table, $key, $out, $transport, $borrow, $position, $optional_record, $native_cursor) {
				if ($s->key !== null) {
					if ($key->type === 'string') {
						$this->locals[spl_object_id($s->key)] = $this->copy_string_slot($key);
					} elseif ($key->type === 'shared') $this->locals[spl_object_id($s->key)] = $key;
					else $this->initialize($s->key, $this->function->load($key));
				}
				$this->copy_optional_hash_fields($out, $transport);
				if (!$optional_record) $this->publish_iteration_value($s, $out);
				$id = spl_object_id($s->value);
				$this->locals[$id] = $this->iteration_binding($s, $out);
				if ($borrow) $this->function->instructions[] = new lowered_hash_binding($table, $position, $out, $native_cursor);
				elseif ($s->mode === iteration_delivery::borrowed_write) {
					$slot = $this->function->temporary_place($out->type);
					$this->function->instructions[] = new lowered_hash_binding($table, $position, $slot, $native_cursor);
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
				$this->locals[spl_object_id($s->value)] = $this->copy_string_slot($key);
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
