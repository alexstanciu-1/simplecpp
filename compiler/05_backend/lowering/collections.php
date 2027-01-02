<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Borrow the selected integer in a protected vector or an owned variadic pack.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final readonly class lowered_vector_binding implements lowered_operation
{
	public function __construct(public scalar_place|string $source, public string $index, public scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Select and copy the current element before entering a by-value traversal body.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
trait Lowered_Collections
{
	/** @return array{ast_expression,list<ast_index_expression>} */
	private function collection_path(ast_expression $receiver, bool $native_probe = false): array
	{
		$path = [];
		while ($receiver instanceof ast_index_expression && (!$native_probe || $receiver->receiver->type_def() instanceof nested_index_storage_type)) {
			$path[] = $receiver;
			$receiver = $receiver->receiver;
		}
		if ($receiver->member_type() instanceof record_type_definition) {
			$this->declarations->require_generic_layout($receiver->member_type());
		}
		return [$receiver, array_reverse($path)];
	}

	/** Save the owner and selectors in source order. Rebuild interior addresses only at the point of use. */
	private function collection_destination(ast_expression $receiver, bool $proved_present = false): \Closure
	{
		if ($receiver instanceof ast_condition_assignment && $receiver->access === expression_access::scoped_element) {
			return $this->conditional_entry_selector($receiver->write);
		}
		[$receiver, $path] = $this->collection_path($receiver);
		$root = $receiver->member_borrow && $receiver->type_def() instanceof nullable_record_type_definition
			? $this->optional_collection_receiver($receiver)
			: ($receiver->member_borrow ? $this->checked_record_payload($receiver) : $this->inline_receiver($receiver));
		$saved = [];
		foreach ($path as $entry) $saved[] = [$entry, $this->hash_key($entry->index)];
		return function () use ($root, $saved, $proved_present) {
			$owner = $root;
			if ($root instanceof lowered_optional_record) {
				$proved_root = $proved_present && !$saved && $this->function->layouts[$root->storage->type]->reserved_owner !== null;
				$owner = $proved_root ? $root->payload : $this->live_collection($root);
			}
			foreach ($saved as [$entry, $key]) {
				$owner = $this->provider_slot($owner, $entry, $key);
				if ($entry->member_borrow && $entry->type_def() instanceof nullable_record_type_definition) {
					$owner = $this->live_collection($this->optional_record_parts($owner));
				}
			}
			return $owner;
		};
	}

	/** A later key or value expression can reset the selected slot. */
	private function live_collection(lowered_optional_record $slot): scalar_place
	{
		$this->function->define(scalar_opcode::carrier_checked, [$this->optional_record_presence($slot), 0]);
		return $slot->payload;
	}

	/**
	 * Project the validated live buffer. Map position is one-based, with zero denoting a miss.
	 * Stage 3: use the captured key once for direct and projected slot lookup.
	 */
	#[Migrated('M12')]
	#[Action('collection_access')]
	#[Consumes(Contract::SEMANTIC_COLLECTION)]
	#[Produces(Contract::PHYSICAL_COLLECTION)]
	private function provider_slot(scalar_place $owner, ast_index_expression $entry, int|string|scalar_place $key,
		?lowered_label $missing = null, bool $probe_list = false): scalar_place
	{
		$index = $key;
		if ($probe = $entry->position_probe) {
			$position = $this->emit_bound_call($probe, $this->published_direct_signature($probe), null, $owner, null, null, [$key]);
			$index = $this->map_offset($position, $missing);
		}
		return $this->projected_slot($owner, $entry->receiver, $index, $probe ? 'buffer_map' : 'buffer_list', !$probe && $probe_list ? $missing : null);
	}

	/** A map reports one-based positions. Branch on a miss before forming the zero-based offset. */
	private function map_offset(int|string $position /** int64|string */, ?lowered_label $missing): string
	{
		if ($missing) {
			$found = $this->label('found');
			$this->function->instructions[] = new lowered_branch('eq', $position, 0, $missing, $found);
			$this->function->instructions[] = $found;
		}
		return $this->function->define(scalar_opcode::add, [$position, -1]);
	}

	/** Select a trusted spare slot only for a settled independent reader and compatible buffer. */
	private function append_field(ast_append_statement $site): ?string
	{
		if (!$site->independent_producer || $this->function->signature->shared || !Generic_Policy::compact_buffers()) return null;
		$type = $site->receiver->type_def();
		$projection = $type->collection_projection($site->root()->type_availability);
		if (!($projection['fresh_append'] ?? false)) return null;
		$field = $projection['values'];
		$buffer = $type->declaration->fields[$field]->type_def();
		if (!$buffer instanceof buffer_type_definition || $buffer->inline || $buffer->element_type !== $site->value->type_def()) return null;
		return $field;
	}

	/** Never grow ahead of a throwing producer. The full path retains ordinary argument delivery. */
	private function fresh_append(ast_append_statement $site, runtime_function $reader, string $field): void
	{
		$this->begin_flow();
		$base = $this->function->field($this->reference($site->receiver), $field);
		$layout = $this->buffer_layout($site->value->type_def());
		$count = $this->function->place();
		$limit = $this->function->place();
		$direct = $this->label('spare');
		$ordinary = $this->label('ordinary_append');
		$done = $this->label('appended');
		$this->function->instructions[] = new collection_leaf('count', $base, output: $count, buffer: $layout);
		$this->function->instructions[] = new collection_leaf('capacity', $base, output: $limit, buffer: $layout);
		$index = $this->function->load($count);
		$this->function->instructions[] = new lowered_branch('slt', $index, $this->function->load($limit), $direct, $ordinary);
		$this->function->instructions[] = $direct;
		$this->scoped(function () use ($base, $index, $layout, $site, $reader) {
			$slot = $this->function->temporary_place(Lowered_Declarations::owned_text_storage($site->value->type_def()));
			$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot, buffer: $layout);
			$call = $this->runtime_call($reader, $site->value, $slot);
			$call->construct_in_slot();
			$this->function->instructions[] = $call;
			$this->function->instructions[] = new collection_leaf('publish', $base, $index, buffer: $layout);
		});
		$this->jump($done);
		$this->function->instructions[] = $ordinary;
		$this->scoped_call_statement($site->collection_call);
		$this->function->instructions[] = $done;
	}

	/** A later key can grow or replace any earlier collection. Save each key once and
	 * reselect the prefix after evaluating it. Missing entries skip all remaining keys. */
	private function projected_probe_slot(ast_index_expression $entry, ?lowered_label $missing): scalar_place
	{
		$probe = $missing && $entry->receiver->type_def() instanceof nested_index_storage_type;
		[$source, $path] = $this->collection_path($entry, $probe);
		$native = $source->type_def() instanceof nested_index_storage_type;
		$optional = !$native && $source->member_borrow ? $this->optional_collection_receiver($source) : null;
		$root = match (true) {
			$probe && native_index_layout::of($source->type_def()) === native_index_layout::dense => $this->sequence_source($source),
			$native => $this->collection_place($source),
			default => $optional?->payload ?? $this->inline_receiver($source),
		};
		$saved = [];
		if ($optional) $this->probe_payload($optional, $missing);
		foreach ($path as $part) {
			$saved[] = [$part, $probe && native_index_layout::of($part->receiver->type_def()) === native_index_layout::dense ? $this->value($part->index) : $this->hash_key($part->index)];
			if ($optional) $this->probe_payload($optional, $missing);
			$slot = $root;
			foreach ($saved as [$step, $key]) {
				if ($native) {
					$type = $step->receiver->type_def();
					if ($missing) {
						if (native_index_layout::of($type) === native_index_layout::dense) {
							$count = null;
							if (self::published_text_collection($type)) {
								$size = $this->function->place();
								$this->function->instructions[] = new lowered_runtime_call('size', $type->cpp_headers()[0],
									[new lowered_runtime_argument($slot->type, $slot)], $size, native_access::method);
								$count = $this->function->load($size);
							}
							$this->sequence_present($slot, $key, $missing, $count);
						}
						elseif ($step === $entry) return $this->probed_hash_owner($slot, $key);
						else $this->branch_absent($this->function->define(scalar_opcode::hash_has, [$slot, $key]), $missing);
						if ($step === $part && $step !== $entry) continue;
					}
					$slot = !$missing && $step === $entry ? $this->published_checked_slot($type, $slot, $key)
						: $this->nested_slot($type, $slot, $key);
					continue;
				}
				$slot = $this->provider_slot($slot, $step, $key, $missing, probe_list: true);
				if ($step !== $entry && $step->type_def() instanceof nullable_record_type_definition) {
					$slot = $this->probe_payload($this->optional_record_parts($slot), $missing);
				}
			}
		}
		return $slot;
	}

	private function probe_payload(lowered_optional_record $optional, ?lowered_label $missing): scalar_place
	{
		if (!$missing) return $this->live_collection($optional);
		$this->branch_absent($this->optional_record_presence($optional), $missing);
		return $optional->payload;
	}

	/** Missing entries give isset false. Empty requires the checked leaf and its ordinary size. */
	private function projected_entry_observation(ast_index_expression $entry, ?ast_call_expression $empty = null): string
	{
		$this->begin_flow();
		$out = $this->function->place();
		$done = $empty ? null : $this->label('tested');
		if ($done) $this->function->store($out, 0);
		$this->scoped(function () use ($out, $done, $entry, $empty) {
			$slot = $this->projected_probe_slot($entry, $done);
			if ($empty) {
				if ($entry->member_borrow && !$empty->collection_call) {
					$this->function->store($out, $this->native_cardinality($entry, collection_cardinality::empty, $empty->type_def(), fn() => $slot));
					return;
				}
				if ($entry->member_borrow) $slot = $this->live_collection($this->optional_record_parts($slot));
				$size = ($call = $empty->collection_call)
					? $this->emit_bound_call($call, $this->published_direct_signature($call), null, $slot, null, null, [])
					: $this->function->define(scalar_opcode::string_size, [$slot]);
				$this->function->store($out, $this->function->define(scalar_opcode::is_zero, [$size]));
				return;
			}
			$type = $entry->type_def();
			$storage = carrier_storage::of($type);
			$presence = match (true) {
				$type instanceof owned_callable_type => $this->slot_presence($slot, carrier_storage::owner),
				$entry->collection_call?->name === 'has' => 1,
				$storage === null => $this->native_carrier_presence($entry, $slot),
				default => $this->slot_presence($storage === carrier_storage::aggregate ? $this->optional_record_parts($slot) : $slot, $storage),
			};
			$this->function->store($out, $presence);
		});
		if ($done) $this->function->instructions[] = $done;
		return $this->function->load($out);
	}

	private function branch_absent(scalar_place|int|string $present, lowered_label $done): void
	{
		$live = $this->label('live');
		if ($present instanceof scalar_place) $present = $this->function->load($present);
		$this->function->instructions[] = new lowered_branch('eq', $present, 0, $done, $live);
		$this->function->instructions[] = $live;
	}

	/** Use the validated provider field for ordinary and weak-cache selections alike. */
	private static function projected_values(ast_expression $source): ast_instance_field
	{
		$type = $source->member_type();
		$profile = $type->collection_projection($source->root()->type_availability);
		return $type->declaration->fields[$profile['values']];
	}

	/** Check storage before forming an address into the provider's live prefix. */
	private function projected_slot(?scalar_place $owner, ast_expression $source, int|string $index, string $guard, ?lowered_label $missing = null): scalar_place
	{
		$field = self::projected_values($source);
		$buffer = $field->type_def();
		if (!$owner) {
			return $this->checked_buffer_slot($this->field_source($source)[$field->short_name], $index,
				$buffer->element_type, $this->buffer_layout($buffer->element_type, $buffer->inline > 0), $guard);
		}
		$values = $this->function->field($owner, $field->short_name);
		$kind = $this->sequence_type($buffer);
		$slot = $this->function->temporary_place($buffer->element_type instanceof buffer_type_definition ? 'sequence' : $kind);
		if ($buffer->element_type instanceof buffer_type_definition) $slot->bind_buffer(compact_buffer::owner($buffer->element_type));
		$layout = $this->buffer_layout($buffer->element_type);
		if ($missing) {
			$count = $this->function->place();
			$this->function->instructions[] = new collection_leaf('count', $values, output: $count, buffer: $layout);
			$this->sequence_present($values, $index, $missing, $this->function->load($count));
		} else $this->function->instructions[] = new collection_leaf($guard, $values, $index, buffer: $layout);
		$this->sequence_op(sequence_action::select, $buffer, $values, $slot, $index);
		return $slot;
	}

	/**
	 * Keep one owned snapshot through the selected writes. Reacquire checked storage after each RHS.
	 * @param list<ast_assignment_statement> $steps
	 * @param null|\Closure(int,scalar_place):void $after
	 */
	private function indexed_text_result(ast_index_assignment|ast_index_compound $write, ast_index_expression $target,
		?lowered_label $missing = null, bool $truth = false, ?lowered_label $false = null, array $steps = [],
		?\Closure $after = null): scalar_place
	{
		$out = $this->string_literal_slot('');
		$this->scoped(function () use ($write, $target, $missing, $truth, $false, $steps, $out, $after) {
			$append = $write instanceof ast_index_compound;
			$receiver = $target->receiver;
			$type = $receiver->member_type();
			$store = $append ? $write->store_call : $write->collection_call;
			$hash = self::string_hash($type);
			if ($store) $select = $this->collection_destination($receiver);
			elseif ($receiver->member_borrow !== null) $select = $this->nullable_index_selector($receiver, true);
			elseif ($write->prepared_root !== null) $select = $this->nested_collection_selector($receiver, $write->prepared_root);
			else {
				$table = $this->collection_place($receiver);
				$select = static fn() => $table;
			}
			$key = $this->hash_key($target->index);
			$checked = $append || $missing !== null;
			if ($checked) {
				$table = $select();
				if ($store && $missing !== null && !$truth) {
					$old = $this->provider_slot($table, $target, $key, $missing);
					$this->store_string($out, $old, owned: false);
				} elseif ($store) {
					$this->read_provider_text($target, $table, $key, $out);
				} elseif ($hash) {
					if ($missing !== null && !$truth) $this->branch_absent($this->function->define(scalar_opcode::hash_has, [$table, $key]), $missing);
					$old = $this->function->temporary_place('string');
					$this->function->instructions[] = new lowered_hash_slot($table, $key, $old);
					$this->store_string($out, $old, owned: false);
				} else {
					$item = $this->function->place('string');
					$this->function->define(scalar_opcode::vector_read_string, [$table, $key, $item]);
					$this->store_string($out, $this->guard_native_slot($item), owned: true);
				}
				$empty = $truth ? $missing : $false;
				if ($empty !== null) $this->branch_absent($this->byte_truth($target, $out), $empty);
			}
			foreach ([$write, ...$steps] as $index => $step) {
				if ($step->string_append ?? false) {
					if ($index !== 0 && $store) $this->read_provider_text($target, $select(), $key, $out);
					$this->append_operand($out, $step->value, $step->conversion());
				} else {
					$conversion = $step === $write ? $store?->conversion(1) ?? $step->conversion() : $step->conversion();
					$this->replace_string($out, $step->value, $conversion, null);
				}
				$table = $select();
				if ($store) {
					if ($checked && $target->position_probe !== null) $this->provider_slot($table, $target, $key);
					$this->emit_bound_call($store, $this->published_direct_signature($store), null, $table, null, null, [$key, $out]);
				} elseif ($hash && $checked) {
					$destination = $this->function->temporary_place('string');
					$this->function->instructions[] = new lowered_hash_slot($table, $key, $destination);
					$this->store_string($destination, $out, owned: false);
				} elseif ($hash) $this->set_text_entry($type, $table, $key, $out);
				else $this->function->define(scalar_opcode::vector_set, [$table, $key, $out]);
				$checked = true;
				if ($after !== null) $after($index, $out);
			}
		});
		return $out;
	}

	/** A provider may have changed its stored value during the previous commit. Read through the saved key. */
	private function read_provider_text(ast_index_expression $target, scalar_place $owner, scalar_place|int|string $key, scalar_place $out): void
	{
		$read = $target->collection_call;
		$item = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_result($item);
		$this->emit_bound_call($read, $this->published_direct_signature($read), $item, $owner, null, null, [$key]);
		$this->store_string($out, $this->guard_native_slot($item), owned: true);
	}

	/** A hit copies before releasing the borrow. A miss retains only the selector across the RHS.
	 * @param list<ast_storage_write> $steps */
	private function conditional_provider_snapshot(ast_index_compound $write, array $steps, ?\Closure $after): scalar_place
	{
		$this->begin_flow();
		$entry = $write->target;
		$type = $entry->type_def();
		$record = $type->receiver_record() === $type;
		$text = Lowered_Declarations::owned_text_storage($type) !== null;
		$snapshot = fn() => match (true) {
			$text => $this->string_literal_slot(''),
			$record => $this->record_slot($type),
			default => $this->empty_shared_slot()
		};
		$out = $snapshot();
		$select = $this->collection_destination($entry->receiver);
		$key = $this->hash_key($entry->index);
		$store = $write->store_call;
		$signature = $this->published_direct_signature($store);
		$deliver = !$steps || $after !== null;
		$miss = $this->label('absent');
		$done = $this->label('selected');
		$this->scoped(function () use ($select, $entry, $key, $miss, $type, $record, $text, $out, $deliver) {
			$slot = $this->provider_slot($select(), $entry, $key, $miss);
			if (Resolved_Value::allows_absence($type)) $this->branch_absent($this->slot_presence($slot, carrier_storage::of($type)), $miss);
			if (!$deliver) return;
			if ($text) $this->store_string($out, $slot, owned: false);
			elseif ($record) $this->copy_record($out, $slot);
			else $this->function->instructions[] = lowered_owner_write::publish($out, false, $slot);
		});
		$this->jump($done);
		$this->function->instructions[] = $miss;
		foreach ([$write, ...$steps] as $i => $step) {
			$keep = $i === count($steps) || $after !== null;
			$this->scoped(function () use ($step, $i, $select, $store, $signature, $record, $key, $out, $keep, $entry, $text, $snapshot) {
				$value = $keep ? $out : $snapshot();
				if ($record) $this->copy_record($value, $this->record_source($step->value));
				elseif ($text && $step->string_append) {
					$this->read_provider_text($entry, $select(), $key, $value);
					$this->append_operand($value, $step->value, $step->conversion());
				} else {
					$conversion = $i ? $step->conversion() : $store->conversion(1);
					if ($text) $this->replace_string($value, $step->value, $conversion, null);
					else $this->assign_owner($value, $step->value, $conversion);
				}
				$table = $select();
				// Only the first miss permits insertion. Later writes must still find the selected key.
				if ($i) $this->provider_slot($table, $entry, $key);
				$this->emit_bound_call($store, $signature, null, $table, null, null, [$key, $value]);
			});
			if (!$i) {
				$this->jump($done);
				$this->function->instructions[] = $done;
			}
			if ($after !== null) $after($i, $out);
		}
		return $out;
	}

	/** Preserve the selectors across a possible insertion and recheck the slot after fallback cleanup. */
	private function conditional_entry_selector(ast_index_compound $write): \Closure
	{
		$this->begin_flow();
		$entry = $write->target;
		if ($write->store_call !== null) {
			$select = $this->collection_destination($entry->receiver);
			$key = $this->hash_key($entry->index);
			$this->conditional_provider_store($write, $select, $key);
			return fn() => $this->provider_slot($select(), $entry, $key);
		}
		$select = $this->conditional_hash_destination($write);
		$key = $this->hash_key($entry->index);
		$this->conditional_hash_store($write, $select, $key);
		$type = $entry->receiver->type_def();
		return self::record_hash($type) !== null
			? fn() => $this->hash_record_slot($select(), $key, $entry->type_def())
			: fn() => $this->nested_slot($type, $select(), $key);
	}

	/** Only the root is stable across a fallback. Save the parent selectors, never a copied row. */
	private function conditional_hash_destination(ast_index_compound $write): \Closure
	{
		$receiver = $write->target->receiver;
		if ($receiver instanceof ast_condition_assignment && $receiver->access === expression_access::scoped_element) {
			return $this->conditional_entry_selector($receiver->write);
		}
		if ($write->prepared_root !== null) return $this->nested_collection_selector($receiver, $write->prepared_root);
		$table = $this->collection_place($receiver);
		return static fn() => $table;
	}

	/** Stage the fallback only on a miss. The source may itself modify this table. */
	private function conditional_hash_store(ast_index_compound $site, \Closure $select, int|string|scalar_place $key): void
	{
		$type = $site->target->receiver->member_type();
		$table = $select();
		$owner = self::owner_hash_kind($type) !== null;
		$optional = self::optional_hash_entry($type);
		if ($owner) {
			$selected = $this->empty_shared_slot();
			$this->function->define(scalar_opcode::hash_probe, [$table, $key, $selected]);
			$present = $this->function->define(scalar_opcode::owner_present, [$selected]);
		} else $present = $this->function->define($optional ? scalar_opcode::hash_has_value : scalar_opcode::hash_has, [$table, $key]);
		$write = $this->label('absent');
		$done = $this->label('present');
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $write);
		$this->function->instructions[] = $write;
		$this->scoped(function () use ($site, $select, $key, $type, $owner, $optional) {
			$element = $site->target->type_def();
			if (self::string_hash($type)) {
				$text = $this->string_operand($site->value, $site->conversion());
				$this->set_text_entry($type, $select(), $key, $text);
				return;
			}
			if ($owner) $value = $this->shared_argument($site->value, $site->conversion());
			elseif ($optional) $value = $this->optional_hash_value($element, $site->value, $site->conversion());
			elseif (self::string_hash($element)) {
				$value = $this->opaque_slot($element);
				$this->write_native_value($value, $element, $site->value, $site->conversion());
			} elseif (native_index_layout::of($element) === native_index_layout::table) {
				$value = $this->hash_snapshot($element, self::table_drop($element) ?? Scalar_Lowering::unsupported($site), $site->value);
			} elseif (self::record_hash($type) !== null) $value = $this->stage_hash_record($site->value);
			else $value = $this->word_operand($element, $site->value, $site->conversion());
			$this->function->define(scalar_opcode::hash_set, [$select(), $key, $value]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** A projected element address is valid only until the provider is called again. */
	private function conditional_provider_store(ast_index_compound $site, \Closure $select, int|string|scalar_place $key): void
	{
		$entry = $site->target;
		$type = $entry->type_def();
		$owner = $select();
		$store = $site->store_call;
		$signature = $this->published_direct_signature($store);
		$write = $this->label('absent');
		$done = $this->label('present');
		$this->scoped(function () use ($owner, $entry, $key, $write, $done, $type) {
			$slot = $this->provider_slot($owner, $entry, $key, $write);
			if (Resolved_Value::allows_absence($type)) {
				$present = $this->slot_presence(self::record_carrier($type) ? $this->optional_record_parts($slot) : $slot, carrier_storage::of($type));
				$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $write);
			} else $this->jump($done);
		});
		$this->function->instructions[] = $write;
		$this->scoped(function () use ($store, $signature, $key, $select) {
			$args = $this->arguments($store, $signature, true, saved: [$key]);
			$this->emit_bound_call($store, $signature, null, $select(), null, null, $args);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Read an owned snapshot before effects, then use the provider's checked replacement operation. */
	private function provider_update(ast_index_update|ast_index_compound $site): void
	{
		$entry = $site->target;
		$type = $entry->type_def();
		$kind = self::box_kind($type);
		if ($site->operator !== binary_operator::coalesce && !$kind && !($site instanceof ast_index_compound && $site->string_append)) {
			$this->indexed_write_value($site, [], false, $entry);
			return;
		}
		$select = $this->collection_destination($entry->receiver);
		$key = $this->hash_key($entry->index);
		if ($site->operator === binary_operator::coalesce) {
			$this->conditional_provider_store($site, $select, $key);
			return;
		}
		$owner = $select();
		$store = $site->store_call;
		$signature = $this->published_direct_signature($store);
		$read = $entry->collection_call;
		$input = $this->published_direct_signature($read);
		if ($kind) {
			$item = $this->empty_box($kind);
			$this->emit_bound_call($read, $input, $item, $owner, null, null, [$key]);
			if ($site instanceof ast_index_compound) $item = $this->box_compound_result($site, $kind, $item);
			else $this->box_step($site, $type, $item);
		} else {
			$item = $this->function->place('string');
			$this->function->instructions[] = new lowered_string_result($item);
			$this->emit_bound_call($read, $input, $item, $owner, null, null, [$key]);
			$this->guard_native_slot($item);
			$this->append_operand($item, $site->value, $site->conversion());
		}
		$this->emit_bound_call($store, $signature, null, $select(), null, null, [$key, $item]);
	}

	/**
	 * Keep a checked collection path and its evaluated key through every committed step.
	 * @param list<ast_assignment_statement|ast_update_statement> $steps
	 */
	private function indexed_write_value(ast_index_assignment|ast_index_update|ast_index_compound $write,
		array $steps /** list<ast_assignment_statement|ast_update_statement> */, bool $consume, ast_index_expression $target,
		?\Closure $after = null): int|string
	{
		if ($write instanceof ast_index_update && $write->coalescing_write !== null) {
			array_unshift($steps, $write);
			if ($after !== null) {
				$outer = $after;
				$after = static function (int $index, int|string $word) use ($outer) {
					if ($index > 0) $outer($index - 1, $word);
				};
			}
			$write = $write->coalescing_write;
		}
		$out = $consume ? $this->function->place() : null;
		$deliver = function (int|string $result) use ($out) {
			if ($out !== null) $this->function->store($out, $result);
		};
		$this->scoped(fn() => $this->selected_index_word($target, $write, $steps, $deliver, after: $after));
		return $out !== null ? $this->function->load($out) : 0;
	}

	/**
	 * Reuse the observed word when an indexed operand selects its own destination.
	 * A missing key branches away before any RHS or store. Only ??= can initialize an absent counter.
	 * Each completed write can feed a short selector before the next operation.
	 * @param list<ast_assignment_statement|ast_update_statement> $steps
	 * @param \Closure(int|string):void $deliver
	 */
	private function selected_index_word(ast_index_expression $entry, ast_index_assignment|ast_index_update|ast_index_compound $write,
		array $steps /** list<ast_assignment_statement|ast_update_statement> */, \Closure $deliver, ?lowered_label $missing = null,
		bool $truth = false, ?lowered_label $false = null, ?\Closure $after = null): void
	{
		$conditional = $write instanceof ast_index_compound && $write->operator === binary_operator::coalesce;
		if ($conditional) $this->begin_flow();
		$plain = $write instanceof ast_index_assignment;
		$element = $entry->type_def();
		$store = $plain ? $write->collection_call : $write->store_call;
		[$read, $commit] = $this->indexed_word_destination($entry, $store, $write->prepared_root);
		$observed = null;
		if ($missing !== null) {
			$observed = $read($truth ? null : $missing);
			if ($truth) $this->branch_absent($observed, $missing);
			elseif ($false !== null) $this->branch_absent($observed, $false);
		}
		if ($plain) {
			$value = $this->word_operand($element, $write->value, $store?->conversion(1) ?? $write->conversion());
			$commit($value, $observed !== null);
		} elseif ($conditional && $observed !== null) {
			$value = $observed;
		} elseif ($conditional && $entry->position_probe === null && native_index_layout::of($entry->receiver->member_type()) !== native_index_layout::table) {
			$value = $read();
		} elseif ($conditional) {
			// The fallback may relocate storage. Keep the saved selectors, never an interior address.
			$absent = $this->label('absent');
			$done = $this->label('selected');
			$selected = $this->function->place();
			$this->scoped(fn() => $this->function->store($selected, $read($absent)));
			$this->jump($done);
			$this->function->instructions[] = $absent;
			$this->scoped(function () use ($write, $element, $selected, $commit) {
				$item = $this->word_operand($element, $write->value, $write->conversion());
				$commit($item, false);
				$this->function->store($selected, $item);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
			$value = $this->function->load($selected);
		} else {
			$old = $observed ?? $read();
			$value = $this->indexed_integer_result($write, $old, $element);
			$commit($value, $write instanceof ast_index_compound);
		}
		$result = $write instanceof ast_index_update && $write->postfix ? $old : $value;
		if ($after !== null) $after(0, $value);
		if ($steps) {
			$slot = $this->function->place();
			$this->function->store($slot, $value);
			foreach ($steps as $index => $step) {
				if ($store && ($step instanceof ast_update_statement || $step->operator !== null)) $this->function->store($slot, $read());
				$result = $this->apply_slot_mutation($step, $slot, $element);
				$value = $this->function->load($slot);
				// A continuation always replaces its selected entry, even for an outer plain assignment.
				$commit($value, $step instanceof ast_assignment_statement);
				if ($after !== null) $after($index + 1, $value);
			}
		}
		$deliver($result);
	}

	/**
	 * Bind the owner and key once. Each read or replacement reselects the current nested storage.
	 * @return array{\Closure,\Closure}
	 */
	private function indexed_word_destination(ast_index_expression $target, ?ast_collection_call $store, ?ast_storage_root $root): array
	{
		$receiver = $target->receiver;
		$type = $receiver->member_type();
		$element = $target->type_def();
		if ($store && $this->integer_element($element) && ($this->function->signature->shared?->record || $this->function->lexical_projections)) {
			// A later operand can change a borrowed key. Both provider calls must see the
			// original value in the key parameter's physical representation.
			$input = $store->implementation();
			$key_type = $input instanceof generic_call_binding ? $input->parameter_type(0) : $input->parameters[0]->type_def();
			if (Generic_Capabilities::symbolic($key_type)) $key = $this->element_acquire($target->index, target: $key_type, forwarding: true);
			elseif ($key_type->scalar_kind() === value_kind::string) $key = $this->materialize_string($target->index, $store->conversion(0));
			else $key = $this->physical_input($key_type, $target->index, $store->conversion(0));
			$read = function (?lowered_label $missing = null) use ($key, $target, $element) {
				if ($missing && $target->position_probe) {
					$position = $this->function->place();
					$this->forward_places($target->position_probe, [], $position, saved: [$key]);
					$this->branch_absent($position, $missing);
				}
				$item = $this->function->place('element');
				$this->forward_places($target->collection_call, [], $item, saved: [$key]);
				return $this->element_load($item, $this->element_descriptor($element));
			};
			$commit = function (int|string $value, bool $check) use ($key, $store, $element, $target, $read) {
				// A replacement must still find its key after the RHS. Only insertion may create it.
				if ($check && $target->position_probe) $read();
				$item = $this->function->place('element');
				$this->checked_integer_store($element, $item, $value);
				$this->forward_places($store, [], null, saved: [$key, $item]);
			};
			return [$read, $commit];
		}
		if ($this->integer_element($element) && native_index_layout::of($type) === native_index_layout::dense) {
			$base = $this->reference($receiver);
			$index = $this->value($target->index);
			// A call on the RHS can move the backing allocation. Resolve the saved index again at commit.
			$select = function () use ($base, $index, $element) {
				$slot = $this->function->temporary_place('element');
				$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot, stride: $this->slot_stride($element));
				return $slot;
			};
			return [
				fn() => $this->element_load($select(), $this->element_descriptor($element)),
				fn($value) => $this->checked_integer_store($element, $select(), $value, $this->slot_stride($element)),
			];
		}
		if ($store !== null) {
			$select = $this->collection_destination($receiver);
			$key = $this->hash_key($target->index);
			$signature = $this->published_direct_signature($store);
			$read = function (?lowered_label $missing = null) use ($select, $target, $key) {
				if ($missing !== null) return $this->function->load($this->provider_slot($select(), $target, $key, $missing));
				$call = $target->collection_call;
				return $this->emit_bound_call($call, $this->published_direct_signature($call), null, $select(), null, null, [$key]);
			};
			$commit = function (int|string $value, bool $check) use ($store, $signature, $select, $target, $key) {
				$owner = $select();
				if ($check && $target->position_probe !== null) {
					$this->provider_slot($owner, $target, $key);
				}
				$this->emit_bound_call($store, $signature, null, $owner, null, null, [$key, $value]);
			};
			return [$read, $commit];
		}
		if ($type instanceof fixed_index_storage_type) {
			$base = $this->fixed_source($receiver);
			$slot = $this->fixed_element($base, $type, $this->value($target->index));
			return [
				fn() => $this->function->define(scalar_opcode::byte_load, [$slot]),
				fn($value) => $this->function->define(scalar_opcode::byte_store, [$slot, $value]),
			];
		}
		$hash = native_index_layout::of($type) === native_index_layout::table;
		if ($receiver->member_borrow !== null) $select = $this->nullable_index_selector($receiver, true);
		elseif ($receiver instanceof ast_condition_assignment && $receiver->access === expression_access::scoped_element) {
			$select = $this->conditional_entry_selector($receiver->write);
		} elseif ($root !== null) $select = $this->nested_collection_selector($receiver, $root);
		else {
			$table = vector_storage_kind::of($type) === vector_storage_kind::integers
				? $this->pack($receiver) : $this->collection_place($receiver);
			$select = static fn() => $table;
		}
		$key = $hash ? $this->hash_key($target->index) : $this->value($target->index);
		if (!$hash && ($word = self::sequence_word_kind($target->type_def())) !== null) {
			$read = function () use ($type, $select, $key, $word) {
				$slot = $this->function->temporary_place($word);
				$this->sequence_op(sequence_action::select, $type, $select(), $slot, $key);
				return $this->function->load($slot);
			};
			$commit = function (int|string $value) use ($type, $select, $key, $word) {
				$item = $this->function->place($word);
				$this->function->store($item, $value);
				$this->sequence_op(sequence_action::set, $type, $select(), $item, $key);
			};
			return [$read, $commit];
		}
		$read = function (?lowered_label $missing = null) use ($select, $hash, $key) {
			$table = $select();
			if ($hash && $missing !== null) $this->branch_absent($this->function->define(scalar_opcode::hash_has, [$table, $key]), $missing);
			$op = $hash ? scalar_opcode::hash_at : ($table instanceof scalar_place ? scalar_opcode::vector_at : scalar_opcode::pack_at);
			return $this->function->define($op, [$table, $key]);
		};
		$commit = function (int|string $value, bool $check) use ($select, $hash, $key) {
			$table = $select();
			if ($hash && $check) $this->function->define(scalar_opcode::hash_at, [$table, $key]);
			$op = $hash ? scalar_opcode::hash_set : ($table instanceof scalar_place ? scalar_opcode::vector_set : scalar_opcode::pack_set);
			$this->function->define($op, [$table, $key, $value]);
		};
		return [$read, $commit];
	}

	/** Stabilize the receiver before evaluating the index, then observe the current header. */
	private function vector_address(ast_expression $source, ?vector_storage_kind $kind): scalar_place
	{
		if ($source instanceof ast_field_expression && !self::published_field($source)) return $this->collection_place($source);
		return match ($kind) {
			vector_storage_kind::integers => $this->scalar_collection_operand($source),
			vector_storage_kind::strings => $this->string_vector_operand($source, false),
			vector_storage_kind::flags, vector_storage_kind::floating, vector_storage_kind::text_rows =>
				self::explicit_selection($source) || ($source instanceof ast_call_expression && $source->reference_origin() === null)
					? $this->native_snapshot($source->type_def(), $source, value_conversion::identity) : $this->collection_place($source),
			default => $this->sequence_source($source),
		};
	}

	/** Apply the prepared vector operation after evaluating the receiver and arguments in order. */
	private function vector_member_call(ast_call_expression $site, vector_type_definition $type): int|string
	{
		$out = $site->type_def()->return_behavior() === return_behavior::no_value ? null : $this->function->place();
		$this->scoped(function () use ($site, $type, $out) {
			$kind = vector_storage_kind::of($type);
			$writable = $site->runtime_binding()->is_reference(0);
			// Only effect-free literal arguments may follow this immediate borrow.
			$receiver = $site->receiver->member_borrow
				? $this->nullable_index_selector($site->receiver, $writable)()
				: $this->vector_address($site->receiver, $kind);
			$count = $site->arguments ? $this->word_operand($site->runtime_binding()->parameters[1], $site->arguments[0], $site->conversion(1)) : null;
			if ($site->name === 'has' || $site->name === 'capacity') {
				$word = $site->name === 'has' ? $this->function->define(scalar_opcode::sequence_has, [$receiver, $count])
					: $this->function->define(scalar_opcode::sequence_capacity, [$receiver]);
				$this->function->store($out, $word);
				return;
			}
			if ($kind === vector_storage_kind::sequence || $kind === null) {
				if ($site->name === 'resize') $this->resize_sequence($type, $receiver, $count, $site->arguments[1], $site->conversion(2));
				else {
					if ($site->name === 'compact') $count ??= $this->function->define(scalar_opcode::sequence_size, [$receiver]);
					$this->sequence_op(sequence_action::from($site->name), $type, $receiver, index: $count ?? 0);
				}
				return;
			}
			$native = $kind === vector_storage_kind::integers ? 'vector_int64' : $kind->value;
			$args = [new lowered_runtime_argument($writable ? $native . '_ref' : $native, $receiver)];
			if ($count !== null) $args[] = new lowered_runtime_argument('exact_int', $count);
			if ($site->name === 'resize') {
				$value = $site->arguments[1];
				if ($kind === vector_storage_kind::text_rows) {
					$args[] = new lowered_runtime_argument('vector_string', $this->string_vector_operand($value, true));
				} elseif ($kind === vector_storage_kind::strings) {
					$fill = $this->materialize_string($value, $site->conversion(2));
					$args[] = new lowered_runtime_argument('string', $fill);
				} else {
					$transport = self::payload_argument($type->element_type, 'exact_int');
					$args[] = new lowered_runtime_argument($transport, $this->word_operand($type->element_type, $value, $site->conversion(2)));
				}
			}
			$this->function->instructions[] = new lowered_runtime_call($site->name, $type->cpp_headers()[0], $args, $out, native_access::method);
		});
		return $out === null ? 0 : $this->function->load($out);
	}

	/** Materialize a physical fill using the same conversion and ownership rules as append. */
	private function resize_sequence(vector_type_definition $type, scalar_place $slot, int|string $count, ast_expression $value, int $conversion): void
	{
		$element = $type->element_type;
		if (self::sequence_slot_kind($element) === null || ($element instanceof record_type_definition
			&& ((Lowered_Declarations::managed_record($element) && !Lowered_Declarations::vector_value_record($element)) || $element->declaration->method('__destruct') !== null))) Scalar_Lowering::unsupported($value);
		$this->write_sequence_item(sequence_action::resize, $type, $slot, $value, $count, $conversion);
	}

	/** A produced collection lives in this scope. A borrowed result still denotes its original slot. */
	private function scalar_collection_operand(ast_expression $src): scalar_place
	{
		$src = $this->awaited_operand($src);
		$integer_vector = vector_storage_kind::of($src->type_def()) === vector_storage_kind::integers;
		if ($src instanceof prepared_mutation || self::explicit_selection($src) || ($src instanceof ast_call_expression && $src->reference_origin() === null)
			|| ($src instanceof ast_index_expression && $integer_vector && native_index_layout::of($src->receiver->type_def()) === native_index_layout::table)
			|| $src instanceof ast_collection_expression || $src instanceof ast_keyed_collection_expression) {
			if ($integer_vector) {
				$slot = $this->function->place('vector');
				$this->initialize_vector($slot, $src);
			} else {
				$type = $src->type_def();
				$kind = self::integer_vector_hash($type) ? builtin_drop::hash_vector
					: (self::word_hash_storage($type) ?? self::record_hash($type) ?? lowered_weak_hash::from_type($type)?->drop() ?? Scalar_Lowering::unsupported($src));
				$slot = $this->hash_snapshot($type, $kind, $src);
			}
			return $slot;
		}
		return $this->collection_place($src);
	}

	/** Hold the shared root of a field chain while evaluating an index or a mutating RHS. */
	private function collection_place(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_index_expression && native_index_layout::of($source->type_def()) === native_index_layout::table) {
			$table = self::application_hash_field($source->receiver->type_def());
			$entry = lowered_hash_storage::tryFrom($table ?? '')?->entry_lifetime();
			if ($entry !== null) {
				$slot = $this->function->place($entry->value);
				$this->initialize_hash($slot, $entry, $source);
				return $slot;
			}
		}
		if (!$source instanceof ast_field_expression) return $this->reference($source);
		return match ($source->field_access) {
			record_access::inline, record_access::checked_inline, record_access::checked_shared, record_access::checked_unique,
			record_access::scoped_shared, record_access::temporary_shared
				=> $this->record_field_place($source, retain_shared: true),
			default => Scalar_Lowering::unsupported($source),
		};
	}

	/**
	 * Evaluate a nullable collection and its key once, before the native use.
	 * @return array{list<cpp_adapter_parameter>,list<lowered_runtime_argument>}
	 */
	private function nullable_collection_operands(ast_expression $source, ?ast_expression $key, bool $write, ?\Closure $select = null, bool $defer = false): array
	{
		$carrier = $source->member_borrow;
		$slot = match (true) {
			$select !== null => null,
			$write || $source instanceof ast_field_expression => $this->collection_place($source),
			carrier_storage::of($carrier) === carrier_storage::nullable_text => $this->nullable_string_operand($source),
			default => $this->runtime_carrier_operand($source),
		};
		$mode = $write ? cpp_adapter_mode::reference : cpp_adapter_mode::const_reference;
		$parameters = [new cpp_adapter_parameter($carrier, 'receiver', $mode)];
		$args = [];
		if ($key !== null) {
			$index = $this->hash_key($key);
			// The native key recipe can fold a literal. Its argument must still be evaluated.
			$parameters[] = new cpp_adapter_parameter($key->operand_type(), 'key', cpp_adapter_mode::const_reference, may_fold: true);
			$args[] = new lowered_runtime_argument($index instanceof scalar_place ? 'string' : 'exact_int', $index);
		}
		if ($select !== null && !$defer) $slot = $select();
		if ($slot !== null) array_unshift($args, new lowered_runtime_argument($write ? 'nullable_collection_ref' : $slot->type, $slot));
		return [$parameters, $args];
	}

	/** Select the internal collection layout after checking its stored optional. */
	private function optional_collection_payload(scalar_place $optional): scalar_place
	{
		$kind = $optional->type === 'optional_sequence' ? 'sequence' : builtin_drop::hash_callable->value;
		$payload = $this->function->temporary_place($kind);
		$this->function->define(scalar_opcode::optional_collection_payload, [$optional], destination: $payload);
		return $payload;
	}

	/** Observe required collection cardinality through the payload's native recipe. */
	private function nullable_cardinality(ast_call_expression $site, ast_expression $source): string
	{
		$type = $source->member_type();
		if (($kind = self::owner_optional($source->type_def())) !== null) {
			$payload = $this->optional_collection_payload($this->optional_operand($source, $kind, value_conversion::identity));
			$count = $this->function->define(native_index_layout::of($type) === native_index_layout::dense ? scalar_opcode::sequence_size : scalar_opcode::hash_size, [$payload]);
			return $site->cardinality === collection_cardinality::count ? $count : $this->function->define(scalar_opcode::is_zero, [$count]);
		}
		return $this->native_cardinality($source, $site->cardinality, $site->type_def());
	}

	/** A projected leaf already owns the evaluated receiver and selectors. */
	private function native_cardinality(ast_expression $source, collection_cardinality $operation, type_definition $result, ?\Closure $select = null): string
	{
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		if ($operation === collection_cardinality::empty && carrier_storage::of($carrier) === carrier_storage::nullable_text
			&& carrier_storage::reserved_layout('nullable_string') !== null) {
			$slot = $select !== null ? $select() : $this->nullable_string_operand($source);
			$count = $this->function->define(scalar_opcode::string_size, [$this->checked_nullable_text($slot)]);
			return $this->function->define(scalar_opcode::is_zero, [$count]);
		}
		[$parameters, $args] = $this->nullable_collection_operands($source, null, false, $select);
		$count = $type->lower_cpp_cardinality($operation, $carrier->lower_cpp_borrow('receiver'));
		$recipe = new cpp_inline_adapter('nullable_collection_cardinality', $parameters, $result,
			"return $count;", false, headers: [...$carrier->cpp_headers(), ...$type->cpp_headers()]);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, $args, $out);
		return $this->function->load($out);
	}

	/** Keep the enclosing owner alive through a delayed collection observation. */
	private function optional_collection_receiver(ast_expression $source): lowered_optional_record
	{
		return $source instanceof ast_field_expression
			? $this->optional_record_parts($this->record_field_place($source, retain_shared: true))
			: $this->optional_record_operand($source);
	}

	/** Both has() and the one-based map position probe report absence as zero. */
	private function optional_provider_probe(ast_call_expression $probe, lowered_optional_record $slot): string
	{
		$answer = $this->function->place();
		$this->function->store($answer, 0);
		$this->begin_flow();
		$absent = fn() => $this->function->define(scalar_opcode::is_zero, [$this->optional_record_presence($slot)]);
		$this->short_selection($absent(), null, function () use ($probe, $slot, $answer, $absent) {
			$signature = $this->published_direct_signature($probe);
			$arguments = $this->arguments($probe, $signature, true);
			$this->short_selection($absent(), null, function () use ($probe, $signature, $slot, $arguments, $answer) {
				$this->function->store($answer, $this->emit_bound_call($probe, $signature, null, $slot->payload, null, null, $arguments));
			});
		});
		return $this->function->load($answer);
	}

	/** Skip the key if the receiver is absent, and recheck after evaluating a reached key. */
	private function nullable_collection_entry_presence(ast_index_expression $entry): string
	{
		$source = $entry->receiver;
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		$out = $this->function->place();
		$this->function->store($out, 0);
		$this->begin_flow();
		$this->scoped(function () use ($entry, $source, $carrier, $type, $out) {
			$kind = self::owner_optional($source->type_def());
			$slot = $kind === null
				? ($source instanceof ast_field_expression ? $this->collection_place($source) : $this->runtime_carrier_operand($source))
				: $this->optional_operand($source, $kind, value_conversion::identity);
			$probe = $this->label('probe_entry');
			$done = $this->label('entry_tested');
			$present = $kind === null ? $this->native_carrier_presence($source, $slot)
				: $this->function->define(scalar_opcode::result_present, [$slot]);
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $probe, $done);
			$this->function->instructions[] = $probe;
			$this->scoped(function () use ($entry, $source, $carrier, $type, $out, $slot, $kind, $done) {
				if ($kind !== null) {
					$key = $this->hash_key($entry->index);
					$lookup = $this->label('lookup_entry');
					$present = $this->function->define(scalar_opcode::result_present, [$slot]);
					$this->function->instructions[] = new lowered_branch('ne', $present, 0, $lookup, $done);
					$this->function->instructions[] = $lookup;
					$this->scoped(fn() => $this->probe_hash_entry($this->optional_collection_payload($slot), $key, $out, true));
					return;
				}
				[$parameters, $args] = $this->nullable_collection_operands($source, $entry->index, false, fn() => $slot);
				$present = $carrier->lower_cpp_presence('receiver');
				$payload = $carrier->lower_cpp_borrow('receiver');
				$key = $type->lower_cpp_key($entry->index, 'key');
				$entry_present = $type->lower_cpp_entry_presence($payload, $key);
				$recipe = new cpp_inline_adapter('nullable_collection_entry_present', $parameters, type_registry::boolean(),
					"return $present && ($entry_present);", false, headers: [...$carrier->cpp_headers(), ...$type->cpp_headers()]);
				$this->numeric_recipe($recipe, $args, $out);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
		});
		return $this->function->load($out);
	}

	/** Read through the payload's existing index recipe. */
	private function nullable_collection_read(ast_index_expression $site, scalar_place $out): void
	{
		$source = $site->receiver;
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		if (carrier_storage::of($carrier) === carrier_storage::nullable_text && carrier_storage::reserved_layout('nullable_string') !== null) {
			$slot = $source instanceof ast_field_expression ? $this->collection_place($source) : $this->nullable_string_operand($source);
			$index = $this->value($site->index);
			$this->function->store($out, $this->function->define(scalar_opcode::string_at, [$this->checked_nullable_text($slot), $index]));
			return;
		}
		[$parameters, $args] = $this->nullable_collection_operands($source, $site->index, false);
		$read = $type->lower_cpp_index($site->index, $carrier->lower_cpp_borrow('receiver'), 'key');
		$recipe = new cpp_inline_adapter('nullable_collection_read', $parameters, $site->type_def(), "return $read;", false,
			headers: [...$carrier->cpp_headers(), ...$type->cpp_headers()]);
		$this->numeric_recipe($recipe, $args, $out, $site->type_def()->scalar_kind() === value_kind::floating);
	}

	/** Evaluate a store's operands before borrowing the stored collection for the native operation. */
	private function nullable_collection_write(ast_index_assignment|ast_append_statement $site): void
	{
		$source = $site->receiver;
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		if ($site instanceof ast_index_assignment && carrier_storage::of($carrier) === carrier_storage::nullable_text && carrier_storage::reserved_layout('nullable_string') !== null) {
			$slot = $this->collection_place($source);
			$index = $this->value($site->index);
			$value = $this->word_operand($type->write_type(), $site->value, $site->conversion());
			$this->function->define(scalar_opcode::string_set, [$this->checked_nullable_text($slot), $index, $value]);
			return;
		}
		if (($kind = self::owner_optional($source->type_def())) !== null) {
			$optional = $this->optional_operand($source, $kind, value_conversion::identity);
			$index = $site instanceof ast_index_assignment ? $this->hash_key($site->index) : null;
			$value = $this->shared_argument($site->value, $site->conversion());
			$payload = $this->optional_collection_payload($optional);
			if (native_index_layout::of($type) === native_index_layout::dense) {
				$this->sequence_op($index === null ? sequence_action::append : sequence_action::set, $type, $payload, $value, $index ?? 0);
			} else $this->function->define(scalar_opcode::hash_set, [$payload, $index, $value]);
			return;
		}
		$key = $site instanceof ast_index_assignment ? $site->index : null;
		$select = $source instanceof ast_index_expression
			? $this->nested_collection_selector($source, $site->prepared_root) : null;
		[$parameters, $args] = $this->nullable_collection_operands($source, $key, true, $select, defer: true);
		$value_type = $type->write_type();
		[$kind, $value] = $this->nullable_collection_value($site, $value_type);
		if ($select !== null) array_unshift($args, new lowered_runtime_argument('nullable_collection_ref', $select()));
		$receiver = $carrier->lower_cpp_borrow('receiver');
		$write = $site instanceof ast_index_assignment
			? $type->lower_cpp_replace($site->index, $receiver, 'key', 'value')
			: $type->lower_cpp_append_value($receiver, 'value') . ';';
		$this->nullable_collection_store($carrier, $type, $parameters, $args, $value_type, $kind, $value, $write);
	}

	/**
	 * Convert the RHS before opening a writable native payload.
	 * @return array{string,scalar_place|int|string}
	 */
	private function nullable_collection_value(ast_index_assignment|ast_append_statement|ast_index_compound $site, type_definition $type): array
	{
		if ($type->scalar_kind() === value_kind::string) return ['string', $this->string_operand($site->value, $site->conversion())];
		$kind = self::payload_argument($type, 'exact_int');
		return [$kind, $this->word_operand($type, $site->value, $site->conversion())];
	}

	/**
	 * Emit a write that resolves the stored payload at the use site.
	 * @param list<cpp_adapter_parameter> $parameters
	 * @param list<lowered_runtime_argument> $args
	 */
	private function nullable_collection_store(carrier_type_definition $carrier, index_replace_type|appendable_collection_type $type, array $parameters, array $args,
		type_definition $value_type, string $kind, scalar_place|int|string $value, string $write): void
	{
		$parameters[] = new cpp_adapter_parameter($value_type, 'value', cpp_adapter_mode::const_reference);
		$args[] = new lowered_runtime_argument($kind, $value);
		$recipe = new cpp_inline_adapter('nullable_collection_write', $parameters, type_void::instance(), $write, false,
			headers: [...$carrier->cpp_headers(), ...$type->cpp_headers()]);
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			$args, null, adapter: new lowered_native_adapter($recipe));
	}

	/** Probe the key before the fallback and reacquire authored storage only at publication. */
	private function optional_owner_hash_coalesce(ast_index_compound $site): void
	{
		$target = $site->target;
		$optional = $this->optional_operand($target->receiver, 'optional_owner_hash', value_conversion::identity);
		$key = $this->hash_key($target->index);
		$present = $this->function->place();
		$this->scoped(fn() => $this->probe_hash_entry($this->optional_collection_payload($optional), $key, $present, true));
		$write = $this->label('absent');
		$done = $this->label('present');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($present), 0, $done, $write);
		$this->function->instructions[] = $write;
		$this->scoped(function () use ($site, $optional, $key) {
			$owner = $this->shared_argument($site->value, $site->conversion());
			$this->function->define(scalar_opcode::hash_set, [$this->optional_collection_payload($optional), $key, $owner]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Save the key and old value, then resolve the payload again after the RHS. */
	private function nullable_collection_mutation(ast_index_compound|ast_index_update $site): void
	{
		$target = $site->target;
		$source = $target->receiver;
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		if ($site instanceof ast_index_compound && $site->operator === binary_operator::coalesce
			&& self::owner_optional($source->type_def()) === 'optional_owner_hash') {
			$this->optional_owner_hash_coalesce($site);
			return;
		}
		$value_type = $target->type_def();
		$select = $source instanceof ast_index_expression
			? $this->nested_collection_selector($source, $site->prepared_root) : null;
		[$parameters, $args] = $this->nullable_collection_operands($source, $target->index, true, $select);
		$headers = [...$carrier->cpp_headers(), ...$type->cpp_headers()];
		$receiver = $carrier->lower_cpp_borrow('receiver');
		if ($site instanceof ast_index_compound && $site->operator === binary_operator::coalesce && $type instanceof conditional_index_store_type) {
			$key = $type->lower_cpp_key($target->index, 'key');
			$presence = $type->lower_cpp_entry_presence($receiver, $key);
			$recipe = new cpp_inline_adapter('nullable_collection_entry_presence', $parameters, type_registry::boolean(), "return $presence;", false, headers: $headers);
			$present = $this->function->place();
			$this->numeric_recipe($recipe, $args, $present);
			$write = $this->label('absent');
			$done = $this->label('present');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($present), 0, $done, $write);
			$this->function->instructions[] = $write;
			$this->scoped(function () use ($site, $type, $carrier, $parameters, $args, $receiver, $key, $select) {
				$value_type = $type->write_type();
				[$kind, $value] = $this->nullable_collection_value($site, $value_type);
				$store = $type->lower_cpp_write($receiver, $key, 'value') . ';';
				if ($select !== null) $args[0] = new lowered_runtime_argument('nullable_collection_ref', $select());
				$this->nullable_collection_store($carrier, $type, $parameters, $args, $value_type, $kind, $value, $store);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
			return;
		}
		$read = $type->lower_cpp_mutation_read($target->index, $receiver, 'key');
		$recipe = new cpp_inline_adapter('nullable_collection_mutation_read', $parameters, $value_type, "return $read;", false, headers: $headers);
		$float = $value_type->scalar_kind() === value_kind::floating;
		if ($value_type->scalar_kind() === value_kind::string) {
			if (!$site instanceof ast_index_compound || !$site->string_append
				|| $site->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($site);
			$item = $this->function->place('string');
			$this->numeric_recipe($recipe, $args, $item);
			$this->guard_native_slot($item);
			$this->append_operand($item, $site->value, $site->conversion());
			$kind = 'string';
		} else {
			$slot = $this->function->place();
			$this->numeric_recipe($recipe, $args, $slot, $float);
			if ($site instanceof ast_index_update) {
				$old = $this->function->load($slot);
				$item = $this->numeric_update($site, $old, $value_type);
			} else {
				$this->scalar_compound($site, $slot, $value_type);
				$item = $this->function->load($slot);
			}
			$kind = $float ? 'float64_bits' : 'exact_int';
		}
		$read = $type->lower_cpp_mutation_read($target->index, 'payload', 'key');
		$replace = $type->lower_cpp_replace($target->index, 'payload', 'key', 'value');
		$write = "auto& payload = $receiver; (void)($read); $replace";
		if ($select !== null) $args[0] = new lowered_runtime_argument('nullable_collection_ref', $select());
		$this->nullable_collection_store($carrier, $type, $parameters, $args, $value_type, $kind, $item, $write);
	}

	/** Capture the root and keys while leaving checked slot selection deferred. */
	private function nested_collection_selector(ast_expression $row, ast_storage_root $prepared_root): \Closure
	{
		$keys = [];
		while ($row !== $prepared_root) {
			if (!$row instanceof ast_index_expression || !$row->receiver->type_def() instanceof nested_index_storage_type) Scalar_Lowering::unsupported($row);
			$keys[] = [$row->receiver->type_def(), $row->index];
			$row = $row->receiver;
		}
		$root = $this->collection_place($row);
		$keys = array_reverse($keys);
		foreach ($keys as $i => [$type, $key]) $keys[$i][1] = native_index_layout::of($type) === native_index_layout::dense ? $this->value($key) : $this->hash_key($key);
		return function () use ($root, $keys) {
			$table = $root;
			foreach ($keys as [$type, $key]) {
				$table = $this->nested_slot($type, $table, $key);
			}
			return $table;
		};
	}

	/** Resolve one checked native prefix from a saved selector after user code. */
	private function nested_slot(nested_index_storage_type $type, scalar_place $table, scalar_place|int|string $key): scalar_place
	{
		if (self::published_text_collection($type)) return $this->published_checked_slot($type, $table, $key);
		if (native_index_layout::of($type) === native_index_layout::dense) {
			$slot = $this->function->temporary_place($this->sequence_type($type));
			$this->sequence_op(sequence_action::select, $type, $table, $slot, $key);
			return $slot;
		}
		$storage = lowered_hash_storage::tryFrom($table->type);
		$element = $storage?->native_optional_value() ?? $storage?->entry_lifetime()?->value
			?? self::table_drop($type->collection_element())?->value ?? throw new \LogicException('Missing nested table storage');
		$slot = $this->function->temporary_place($element);
		$this->function->instructions[] = new lowered_hash_slot($table, $key, $slot);
		return $slot;
	}

	/** Evaluate keys once, then resolve the destination anew at each read or write. */
	private function nested_collection_mutation(ast_index_assignment|ast_append_statement|ast_index_update|ast_index_compound $site, ast_expression $row): void
	{
		$leaf = $row->type_def();
		$hash_leaf = native_index_layout::of($leaf) === native_index_layout::table;
		$select = $this->nested_collection_selector($row, $site->prepared_root);
		$compound = $site instanceof ast_index_update || $site instanceof ast_index_compound;
		$index = null;
		if (!$site instanceof ast_append_statement) {
			$key = $compound ? $site->target->index : $site->index;
			$index = $hash_leaf ? $this->hash_key($key) : $this->value($key);
		}
		if ($site instanceof ast_index_compound && $site->string_append
			&& (vector_storage_kind::of($leaf) === vector_storage_kind::strings || self::string_hash($leaf))) {
			$this->append_indexed_text($site, $index, $select, $hash_leaf);
			return;
		}
		if ($site instanceof ast_index_compound && $site->operator === binary_operator::coalesce && ($hash_leaf
			|| ($leaf instanceof native_index_storage_type && Resolved_Value::storage_mode($leaf->collection_element()) === value_storage_mode::shared))) {
			$this->nested_coalesce_store($site, $leaf, $index, $select);
			return;
		}
		if (($site instanceof ast_index_assignment || $site instanceof ast_append_statement) && self::nested_sequence($leaf)) {
			$element = $leaf->element_type;
			$value = $site->value;
			if ($site->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($value);
			$kind = self::sequence_collection_element($element);
			$snapshot = match ($kind) {
				'sequence' => $this->sequence_snapshot($element, $value),
				'vector', 'hash_string' => $this->scalar_collection_operand($value),
				default => $this->staged_hash_element($kind, $value),
			};
			$this->sequence_op($index === null ? sequence_action::append : sequence_action::set, $leaf, $select(), $snapshot, $index ?? 0);
			return;
		}
		if ($compound) {
			$old = $this->function->define($hash_leaf ? scalar_opcode::hash_at : scalar_opcode::vector_at, [$select(), $index]);
			// A checked integer vector slot always contains a value, including zero.
			if (!$hash_leaf && $site instanceof ast_index_compound && $site->operator === binary_operator::coalesce) return;
			$value = $this->indexed_integer_result($site, $old, $site->target->type_def());
		} elseif (self::integer_vector_hash($leaf)) {
			$value = $this->function->place('vector');
			$this->initialize_vector($value, $site->value);
		} elseif (self::owner_hash_kind($leaf) === builtin_drop::hash_callable) {
			$value = $this->shared_argument($site->value, $site->conversion());
		} else $value = $this->word_operand($leaf->write_type(), $site->value, $site->conversion());
		$table = $select();
		if ($hash_leaf && $index === null) {
			$this->function->instructions[] = new lowered_runtime_call('append', 'scpp/hashes.hpp', [
				new lowered_runtime_argument('hash_int64_int64_ref', $table), new lowered_runtime_argument('exact_int', $value),
			], null, native_access::method);
		} elseif ($hash_leaf) {
			// A compound targets an existing entry even when the RHS removed it.
			if ($compound) $this->function->define(scalar_opcode::hash_at, [$table, $index]);
			$this->function->define(scalar_opcode::hash_set, [$table, $index, $value]);
		} elseif ($index === null) $this->function->define(scalar_opcode::vector_append, [$table, $value]);
		else $this->function->define(scalar_opcode::vector_set, [$table, $index, $value]);
	}

	/** Bind a published checked-slot recipe to one already evaluated key. */
	private function published_checked_slot(native_index_storage_type $type, scalar_place $table, scalar_place|int|string $key): scalar_place
	{
		$key_type = $type->collection_key() ?? type_registry::integer();
		$value = $type->collection_element();
		$slot = $this->function->temporary_place(self::native_value_name($value));
		$adapter = new cpp_inline_adapter('checked_slot', [
			new cpp_adapter_parameter($type, 'table', cpp_adapter_mode::reference),
			new cpp_adapter_parameter($key_type, 'key', cpp_adapter_mode::const_reference),
		], $value, 'return &' . $type->lower_cpp_slot('table', 'key') . ';', false, headers: $type->cpp_headers(), pointer_result: true);
		$this->function->instructions[] = new lowered_runtime_call($adapter->pattern, $adapter->headers[0], [
			new lowered_runtime_argument($table->type . '_ref', $table),
			new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'exact_int', $key),
		], $slot, native_access::borrow, new lowered_native_adapter($adapter));
		return $slot;
	}

	/** Copy a checked string before the RHS and reacquire its slot only at write-back. */
	private function append_indexed_text(ast_index_compound $site, scalar_place|int|string $key, \Closure $select, bool $hash): void
	{
		if ($site->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($site);
		$item = $this->function->place('string');
		if ($hash) {
			$old = $this->function->temporary_place('string');
			$this->function->instructions[] = new lowered_hash_slot($select(), $key, $old);
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $item, $old);
		} else $this->function->define(scalar_opcode::vector_read_string, [$select(), $key, $item]);
		$this->guard_native_slot($item);
		$this->append_operand($item, $site->value, $site->conversion());
		if ($hash) {
			$destination = $this->function->temporary_place('string');
			$this->function->instructions[] = new lowered_hash_slot($select(), $key, $destination);
			$this->store_string($destination, $item, owned: true);
		} else $this->function->define(scalar_opcode::vector_set, [$select(), $key, $item]);
	}

	/** Probe the selected leaf, then repeat the same checked parent path after the RHS. */
	private function nested_coalesce_store(ast_index_compound $site, native_index_storage_type $leaf,
		int|string|scalar_place $key, \Closure $select): void
	{
		if (native_index_layout::of($leaf) === native_index_layout::table) {
			$this->conditional_hash_store($site, $select, $key);
			return;
		}
		$element = $this->function->temporary_place('shared');
		$this->sequence_op(sequence_action::select, $leaf, $select(), $element, $key);
		$present = $this->function->define(scalar_opcode::owner_present, [$element]);
		$write = $this->label('absent');
		$done = $this->label('present');
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $write);
		$this->function->instructions[] = $write;
		$this->scoped(function () use ($site, $leaf, $key, $select) {
			$owner = $this->shared_argument($site->value, $site->conversion());
			$this->sequence_op(sequence_action::set, $leaf, $select(), $owner, $key);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Read before the RHS, then recheck the original collection slot when writing back. */
	private function indexed_mutation(ast_index_compound|ast_index_update $site): void
	{
		$target = $site->target;
		if ($target->receiver->member_borrow !== null) {
			$this->nullable_collection_mutation($site);
			return;
		}
		$type = $target->receiver->type_def();
		$layout = native_index_layout::of($type);
		$coalesce = $site instanceof ast_index_compound && $site->operator === binary_operator::coalesce;
		if ($coalesce
			&& ($type instanceof application_vector_type || ($layout === native_index_layout::dense && self::published_optional_collection($type)))
			&& ($optional = self::optional_collection_element($type->collection_element())) !== null) {
			$table = $this->sequence_source($target->receiver);
			$index = $this->value($target->index);
			if (self::published_optional_collection($type)) $element = $this->published_checked_slot($type, $table, $index);
			else {
				$element = $this->function->temporary_place($optional);
				$this->sequence_op(sequence_action::select, $type, $table, $element, $index);
			}
			$this->write_absent_carrier($element, fn() => $this->write_sequence_item(sequence_action::set,
				$type, $table, $site->value, $index, $site->conversion()));
			return;
		}
		if ($type instanceof boxed_type_definition && ($site instanceof ast_index_update || !$site->operator->lazy())) {
			$this->box_path_write($site, $site->prepared_root ?? $target->receiver, $target->receiver, $target->index);
			return;
		}
		if ($coalesce && $layout === native_index_layout::dense && Resolved_Value::storage_mode($type->collection_element()) === value_storage_mode::shared) {
			$table = $this->collection_place($target->receiver);
			$index = $this->value($target->index);
			$element = $this->function->temporary_place('shared');
			$this->sequence_op(sequence_action::select, $type, $table, $element, $index);
			$write = $this->label('absent');
			$done = $this->label('present');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->define(scalar_opcode::owner_present, [$element]), 0, $done, $write);
			$this->function->instructions[] = $write;
			$this->write_sequence_item(sequence_action::set, $type, $table, $site->value, $index, $site->conversion());
			$this->function->instructions[] = $done;
			return;
		}
		if ($coalesce && $layout === native_index_layout::table && (self::optional_hash_entry($type)
			|| self::owner_hash_kind($type) !== null || self::native_integer_hash($type) !== null || self::string_hash($type)
			|| native_index_layout::of($target->type_def()) === native_index_layout::table
			|| (self::record_hash($type) !== null && $target->type_def()->receiver_record() === $target->type_def()))) {
			$this->begin_flow();
			$select = $this->conditional_hash_destination($site);
			$key = $this->hash_key($target->index);
			if (self::published_optional_collection($type)) {
				$current = $this->native_value_slot('nullable_string');
				$this->published_optional_lookup($target, $select(), $key, $current);
				$this->write_absent_carrier($current,
					fn() => $this->set_published_hash($type, $select(), $key, $site->value, $site->conversion()));
			} else $this->conditional_hash_store($site, $select, $key);
			return;
		}
		if (self::string_hash($type) && $site instanceof ast_index_compound) {
			$this->text_hash_compound($site, $type);
			return;
		}
		$element = $target->type_def();
		if (($site instanceof ast_index_update || $site->calculates_value()) && Lowered_Declarations::subword_integer($element)
			&& (($layout === native_index_layout::dense && self::sequence_word_kind($element) !== null)
				|| ($layout === native_index_layout::table && self::word_hash_storage($type) !== null))) {
			$this->indexed_write_value($site, [], false, $target);
			return;
		}
		$hash = self::native_integer_hash($type);
		$vector = vector_storage_kind::of($type);
		if ($hash === builtin_drop::hash_byte || ($hash === null && !in_array($vector, [vector_storage_kind::integers, vector_storage_kind::strings], true))) {
			Scalar_Lowering::unsupported($site);
		}
		if ($vector !== vector_storage_kind::strings) {
			$this->indexed_write_value($site, [], false, $target);
			return;
		}
		if (!$coalesce && (!$site instanceof ast_index_compound || !$site->string_append || $site->conversion() !== value_conversion::identity)) {
			Scalar_Lowering::unsupported($site);
		}
		$table = $this->collection_place($target->receiver);
		$key = $this->value($target->index);
		$item = $this->function->place('string');
		$this->function->define(scalar_opcode::vector_read_string, [$table, $key, $item]);
		$this->guard_native_slot($item);
		if ($coalesce) return;
		$this->append_operand($item, $site->value, $site->conversion());
		$this->function->define(scalar_opcode::vector_set, [$table, $key, $item]);
	}

	/** Apply the scalar operation in scratch storage, independent of the selected collection place. */
	private function indexed_integer_result(ast_index_compound|ast_index_update $site, int|string $old, type_definition $element): string
	{
		if ($site instanceof ast_index_update) return $this->numeric_update($site, $old, $element);
		$slot = $this->function->place();
		$this->function->store($slot, $old);
		$this->scalar_compound($site, $slot, $element);
		return $this->function->load($slot);
	}

	/** Keep the old value and key alive across the RHS, then check presence again before setting. */
	private function text_hash_compound(ast_index_compound $site, hash_type_definition $type): void
	{
		if (!$site->string_append || $site->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($site);
		$table = $this->collection_place($site->target->receiver);
		$key = $this->hash_key($site->target->index);
		$key_arg = new lowered_runtime_argument($key instanceof scalar_place ? 'string' : 'exact_int', $key);
		$header = $type->cpp_headers()[0];
		$args = [new lowered_runtime_argument($table->type, $table), $key_arg];
		$read = function () use ($header, $args): scalar_place {
			$item = $this->function->place('string');
			$this->function->instructions[] = new lowered_runtime_call('at', $header, $args, $item, native_access::method);
			$this->guard_native_slot($item);
			return $item;
		};
		$item = $read();
		$this->append_operand($item, $site->value, $site->conversion());
		$this->scoped($read);
		$this->function->instructions[] = new lowered_runtime_call('set', $header, [
			new lowered_runtime_argument($table->type . '_ref', $table), $key_arg, new lowered_runtime_argument('string', $item),
		], null, native_access::method);
	}

	/** Open an owned native vector slot before any operation that can fail while filling it. */
	private function string_vector_slot(?scalar_place $source = null): scalar_place
	{
		return $this->open_vector_slot($this->function->place('vector_string'), $source);
	}

	/** Guard the initialized vector before any operation that may fail while filling it. */
	private function open_vector_slot(scalar_place $place, scalar_place|string|null $source = null): scalar_place
	{
		if ($source === null) $this->function->define(scalar_opcode::vector_init, [$place]);
		else $this->function->define(scalar_opcode::vector_copy, [$place, $source]);
		return $this->guard_native_slot($place);
	}

	/** Extract a checked vector before replacement, preserving the destination on failure. */
	private function write_string_vector(scalar_place $slot, ast_expression $source, int $conversion): void
	{
		$type = $source->type_def();
		$target = $source->value_type();
		if (vector_storage_kind::of($target) !== vector_storage_kind::strings) Scalar_Lowering::unsupported($source);
		if (self::checked_text_vector($type) || self::falseable_string_vector($type) || self::optional_text_vector($type)
			|| ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def()))) {
			$this->write_native_value($slot, $target, $source, $conversion);
			return;
		}
		if ($conversion !== value_conversion::identity || $type !== $target) Scalar_Lowering::unsupported($source);
		$this->function->define(scalar_opcode::collection_assign, [$slot, $this->string_vector_operand($source, false)]);
	}

	/** Resolve a nullable vector without reading its fallback on the present edge. */
	private function coalesce_string_vector(ast_binary_expression $source): scalar_place
	{
		$this->begin_flow();
		$out = $this->string_vector_slot();
		$this->scoped(function () use ($source, $out) {
			$carrier = $this->runtime_carrier_operand($source->left);
			$present = $this->label('vector_payload');
			$absent = $this->label('vector_fallback');
			$end = $this->label('vector_selected');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->define(scalar_opcode::result_present, [$carrier]), 0, $present, $absent);
			$this->function->instructions[] = $present;
			$this->function->define(scalar_opcode::result_copy_payload, [$out, $carrier]);
			$this->jump($end);
			$this->function->instructions[] = $absent;
			$this->scoped(function () use ($source, $out) {
				if ($source->right->completion() === return_behavior::no_continuation) $this->discard_expression($source->right);
				else $this->write_string_vector($out, $source->right, value_conversion::identity);
			});
			$this->function->instructions[] = $end;
		});
		return $out;
	}

	/** Acquire the requested result independently before replacing the selected collection. */
	private function collection_mutation_result(ast_expression $expression, \Closure $acquire): scalar_place
	{
		return $this->mutation_snapshot($expression, function (scalar_place $target, $write) use ($acquire) {
			$snapshot = $acquire($target, $write);
			$this->function->define(scalar_opcode::collection_assign, [$target, $snapshot]);
			return $snapshot;
		});
	}

	/** Keep a native call result alive through its consumer, or snapshot an earlier local argument. */
	private function string_vector_operand(ast_expression $argument, bool $copy): scalar_place
	{
		$argument = $this->awaited_operand($argument);
		if ($argument instanceof prepared_mutation) {
			return $this->collection_mutation_result($argument, function (scalar_place $target, $write) {
				$snapshot = $this->string_vector_slot();
				$this->write_string_vector($snapshot, $write->value, $write->conversion());
				return $snapshot;
			});
		}
		if (self::explicit_selection($argument)
			&& vector_storage_kind::of($argument->type_def()) === vector_storage_kind::strings) {
			$slot = $this->string_vector_slot();
			$this->write_collection_conditional($argument, function (ast_expression $arm) use ($slot) {
				$selected = $this->string_vector_operand($arm, true);
				$this->function->define(scalar_opcode::collection_move_replace, [$slot, $selected]);
			});
			return $slot;
		}
		if (self::optional_text_vector($argument->type_def())) {
			$slot = $this->string_vector_slot();
			$this->copy_nullable_vector_payload($slot, $argument);
			return $slot;
		}
		if ($argument instanceof ast_field_expression && self::published_field($argument)) {
			$slot = $this->string_vector_slot();
			$this->function->instructions[] = $this->native_field($argument, $slot);
			return $slot;
		}
		if ($argument instanceof ast_binary_expression && $argument->operator === binary_operator::coalesce
			&& self::optional_text_vector($argument->left->type_def())) return $this->coalesce_string_vector($argument);
		if (($input = self::mapped_rows($argument)) !== null) {
			$slot = $this->string_vector_slot();
			$this->map_vector_entries($argument, $input, $slot);
			return $slot;
		}
		if ($argument instanceof ast_call_expression && vector_storage_kind::of($argument->type_def()) === vector_storage_kind::strings
			&& ($fn = $this->runtime_binding($argument, $argument->type_def())) !== null) {
			$slot = $this->string_vector_slot();
			$this->function->instructions[] = $this->runtime_call($fn, $argument, $slot);
			return $slot;
		}
		if ($argument instanceof ast_call_expression && $argument->reference_origin() === null
			&& ($argument->implementation() instanceof ast_function_declaration || $argument->implementation() instanceof generic_call_binding)) {
			if ($argument->implementation() instanceof generic_call_binding && !$argument->implementation()->receiver) {
				$slot = $this->function->place('vector_string');
				$this->construct_shared_result($argument, $slot, builtin_drop::vector_string);
				return $slot;
			}
			$slot = $this->string_vector_slot();
			$this->call($argument, $slot);
			return $slot;
		}
		if ($argument instanceof ast_collection_expression) {
			$slot = $this->string_vector_slot();
			foreach ($argument->elements as $i => $element) {
				if ($argument->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
				$this->scoped(fn() => $this->function->define(scalar_opcode::vector_append, [$slot, $this->string_operand($element)]));
			}
			return $slot;
		}
		if ($argument instanceof ast_index_expression) {
			$outer = $argument->receiver->type_def();
			if (self::native_collection($outer) || self::application_hash_field($outer) === 'hash_string_vector_string') {
				$slot = $this->string_vector_slot();
				if (self::native_collection($outer)) $this->function->instructions[] = $this->native_collection_call($argument->receiver, 'at', $argument->index, $slot);
				else $this->hash_read_into($argument, $slot);
				return $slot;
			}
			if (self::nested_sequence($outer)) return $this->string_vector_slot($this->sequence_source($argument));
		}
		$source = $this->reference($argument);
		return $copy ? $this->string_vector_slot($source) : $source;
	}

	/** Read a checked element from a published scalar vector and preserve its word representation. */
	private function native_scalar_vector_read(ast_index_expression $source): string
	{
		$out = $this->function->place();
		$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call(
			$source->receiver, 'at', $source->index, $out, float_result_bits: $source->type_def()->scalar_kind() === value_kind::floating));
		return $this->function->load($out);
	}

	/** Convert the value once, then apply the published append or checked store. */
	private function write_native_scalar_vector(vector_type_definition $type, scalar_place $slot, ast_expression $value, int $conversion, int|string|null $index = null): void
	{
		$parameters = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference)];
		$arguments = [new lowered_runtime_argument($slot->type . '_ref', $slot)];
		if ($index !== null) {
			$parameters[] = new cpp_adapter_parameter(type_int64::instance(), 'index', cpp_adapter_mode::value);
			$arguments[] = new lowered_runtime_argument('exact_int', $index);
		}
		$element = $type->write_type();
		$parameters[] = new cpp_adapter_parameter($element, 'value', cpp_adapter_mode::value);
		$arguments[] = new lowered_runtime_argument(self::payload_argument($element), $this->word_operand($element, $value, $conversion));
		$operation = $index === null ? 'append' : 'store';
		$body = $index === null ? $type->lower_cpp_append_value('target', 'value') : $type->lower_cpp_write('target', 'index', 'value');
		$recipe = new cpp_inline_adapter($slot->type . '_' . $operation, $parameters,
			type_void::instance(), $body . ';', false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $arguments, null,
			adapter: new lowered_native_adapter($recipe));
	}

	private function vector_local(ast_local_declaration $local): void
	{
		$place = $this->function->place('vector');
		$this->initialize_vector($place, $local->initializer);
		$this->locals[spl_object_id($local)] = $place;
	}

	/** Copy a checked payload into initialized vector storage. */
	private function copy_nullable_vector_payload(scalar_place $place, ast_expression $source): void
	{
		$this->scoped(fn() => $this->function->define(scalar_opcode::result_copy_payload, [$place, $this->runtime_carrier_operand($source)]));
	}

	/** Establish vector contents from the prepared initializer. */
	private function initialize_vector(scalar_place $place, ast_expression $source): void
	{
		if (($moved = self::moved_source($source)) !== null) {
			$this->open_vector_slot($place);
			$this->function->define(scalar_opcode::collection_move_replace, [$place, $this->reference($moved)]);
			return;
		}
		$source = $this->awaited_operand($source);
		if (self::explicit_selection($source)
			&& vector_storage_kind::of($source->type_def()) === vector_storage_kind::integers) {
			$this->open_vector_slot($place);
			$this->write_collection_conditional($source, function (ast_expression $arm) use ($place) {
				$selected = $this->function->place('vector');
				$this->initialize_vector($selected, $arm);
				$this->function->define(scalar_opcode::collection_move_replace, [$place, $selected]);
			});
			return;
		}
		if (self::nullable_native_vector($type = $source->type_def()) && vector_storage_kind::of($type->payload_type) === vector_storage_kind::integers) {
			$this->open_vector_slot($place);
			$this->copy_nullable_vector_payload($place, $source);
			return;
		}
		if ($this->construct_shared_result($source, $place, builtin_drop::vector)) return;
		$direct = $source instanceof ast_call_expression && $source->reference_origin() === null
			&& $source->has_direct_signature() && ($source->implementation() instanceof ast_function_declaration || $source->implementation() instanceof generic_call_binding);
		$hash_read = $source instanceof ast_index_expression && native_index_layout::of($source->receiver->type_def()) === native_index_layout::table;
		$join = $source instanceof ast_call_expression && $source->mt_operation === 'mt_join';
		$transform = $source instanceof ast_call_expression && ($source->runtime_binding() instanceof collection_transform_function || $source->runtime_binding()?->name() === 'vector_filled')
			? $this->runtime_binding($source, $source->type_def()) : null;
		$rows = self::mapped_rows($source);
		if ($direct || $transform !== null || $rows !== null || $join || $hash_read || $source instanceof ast_collection_expression) $this->open_vector_slot($place);
		else {
			// A readonly variadic pack can also supply the elements of a by-value vector snapshot.
			$from = $source instanceof ast_index_expression ? $this->sequence_source($source) : $this->pack($source);
			$this->open_vector_slot($place, $from);
		}
		if ($rows !== null) $this->map_vector_entries($source, $rows, $place);
		elseif ($transform !== null) $this->scoped(function () use ($transform, $source, $place) {
			$this->function->instructions[] = $this->runtime_call($transform, $source, $place);
		});
		if ($direct) $this->scoped(fn() => $this->call($source, $place));
		if ($join) $this->parallel_join($place, $source);
		if ($hash_read) $this->hash_read_into($source, $place);
		if ($source instanceof ast_collection_expression) {
			$element_type = $source->type_def()->collection_element();
			foreach ($source->elements as $i => $element) {
				$value = $this->word_operand($element_type, $element, $source->element_conversion($i));
				$this->function->define(scalar_opcode::vector_append, [$place, $value]);
			}
		}
	}

	/** By-value iteration has its own addressable slot. Writable iteration always keeps the original address. */
	private function iteration_binding(ast_foreach_statement $s, scalar_place $out): scalar_place
	{
		if ($s->mode === iteration_delivery::borrowed_write) return $out;
		$type = $s->value->type_def();
		if (!Lowered_Declarations::word_value($type)) return $out;
		$kind = Lowered_Declarations::reference_word($type) ?? 'i64';
		if ($out->type === $kind) return $out;
		$local = $this->function->place($kind);
		$this->function->store($local, $this->function->load($out));
		return $local;
	}

	/** Update the outer binding only after the iterator produced and copied an element. */
	private function publish_iteration_value(ast_foreach_statement $s, scalar_place $out): void
	{
		if ($s->destination === $s->value) return;
		$dest = $this->locals[spl_object_id($s->destination)] ?? null;
		if (!$dest instanceof scalar_place || $s->mode === iteration_delivery::borrowed_write) Scalar_Lowering::unsupported($s);
		if ($out->type === $dest->type && in_array($dest->type, ['shared', 'weak'], true)) {
			$this->function->instructions[] = new lowered_owner_write($dest, owner_opcode::retain, $out, null, false);
			return;
		}
		if ($out->type === $dest->type
			&& ($layout = $this->function->layouts[$dest->type] ?? null) !== null
			&& !$layout->subobject_drops && !isset($this->function->destructors[$layout->name])) {
			if ($layout->managed_value) $this->copy_record($dest, $out);
			else $this->function->store($dest, $this->function->load($out));
			return;
		}
		if (!in_array($dest->type, ['i64', 'f64', ...lowered_layout::NARROW_WORDS], true)
			|| !in_array($out->type, ['i64', 'f64', ...lowered_layout::NARROW_WORDS], true) || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$this->function->store($dest, $this->function->load($out));
	}

	/** Recheck the carrier for every read or store. The payload address lasts only through the immediate operation. */
	private function nullable_index_selector(ast_expression $source, bool $write = false): \Closure
	{
		$carrier = $source->member_borrow;
		$type = $source->member_type();
		[$parameters, $args] = $this->nullable_collection_operands($source, null, $write);
		$recipe = new cpp_inline_adapter('nullable_iteration_payload', $parameters, $type,
			'return const_cast<' . $type->cpp_type() . '*>(&' . $carrier->lower_cpp_borrow('receiver') . ');',
			false, headers: $carrier->cpp_headers());
		$kind = Lowered_Declarations::native_vector_storage($type) ?? self::native_integer_hash($type)?->value
			?? (self::string_hash($type) ? self::native_value_name($type) : Scalar_Lowering::unsupported($source));
		return function () use ($recipe, $args, $kind) {
			$slot = $this->function->temporary_place($kind);
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				$args, $slot, native_access::borrow, new lowered_native_adapter($recipe));
			return $slot;
		};
	}

	/** Iterate a live string vector up to its original extent and copy each element. */
	private function string_vector_loop(ast_foreach_statement $s, ?scalar_place $table = null, ?\Closure $select = null): void
	{
		if ($s->keys_only || $s->destination !== $s->value || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$table ??= $this->string_vector_operand($s->source_value, false);
		$limit = $this->function->define(scalar_opcode::vector_size, [$table]);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$check = $this->label('live_size');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $end);
		$this->function->instructions[] = $check;
		$size = $this->function->place();
		$this->scoped(function () use ($select, $table, $size) {
			$this->function->store($size, $this->function->define(scalar_opcode::vector_size, [$select === null ? $table : $select()]));
		});
		$this->function->instructions[] = new lowered_branch('slt', $index, $this->function->load($size), $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $table, $index, $position, $select) {
			if ($select !== null) $table = $select();
			if ($s->mode === iteration_delivery::borrowed_write) {
				$item = $this->function->temporary_place('string');
				$this->function->instructions[] = new lowered_vector_binding($table, $index, $item);
			} else {
				$item = $this->function->place('string');
				$this->function->define(scalar_opcode::vector_read_string, [$table, $index, $item]);
				$this->guard_native_slot($item);
			}
			$this->locals[spl_object_id($s->value)] = $item;
			if ($s->key !== null) $this->initialize($s->key, $index);
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Lower indexed traversal while preserving its transfer destinations. */
	private function iteration_result(ast_produced_binding $binding, ast_call_expression $call): void
	{
		$type = $binding->type_def();
		$id = spl_object_id($binding);
		$record = $this->function->signature->shared?->record;
		if ($record && !$call->ordinary_receiver() && !$type->signed_word_scalar()) {
			$this->locals[$id] = $this->element_acquire($call, staged_iteration: $record->staged_iteration);
		}
		elseif ($type->scalar_kind() === value_kind::string) $this->locals[$id] = $this->string_operand($call);
		elseif (($owner = Lowered_Declarations::sequence_handle($type)) !== null) $this->locals[$id] = $this->owner_snapshot($owner, $call);
		elseif ($type instanceof native_snapshot_value || $type instanceof buffer_type_definition || Element_Provider::managed_slot($type)) {
			$this->locals[$id] = $this->physical_input($type, $call, value_conversion::identity);
		} elseif ($type instanceof nullable_record_type_definition) $this->optional_records[$id] = $this->optional_record_operand($call);
		elseif (($layout = $this->declarations->carrier($type)?->direct) !== null) {
			$slot = $this->locals[$id] = $layout === 'nullable_string' ? $this->native_value_slot($layout) : $this->function->place($layout);
			$this->commit_direct_carrier($slot, $call, value_conversion::identity);
		} elseif ($type instanceof record_type_definition) $this->locals[$id] = $this->record_source($call);
		else $this->initialize($binding, $this->value($call));
	}

	/** An owned traversal publishes one logical output. The checked projection
	 * supplies only the source of the copy and cannot survive into the body. */
	private function collection_record_output(ast_foreach_statement $s): scalar_place|lowered_optional_record|null
	{
		if ($s->mode !== iteration_delivery::owned || $s->keys_only || $s->conversion !== value_conversion::identity
			|| !Lowered_Declarations::collection_record($s->source_value->member_type())) return null;
		$type = $s->value->type_def();
		$payload = $type instanceof nullable_record_type_definition ? $type->payload_type : $type;
		if (!$payload instanceof record_type_definition
			|| !($payload->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)) return null;
		if ($type instanceof nullable_record_type_definition) return $this->optional_iteration_slot($s, $type);
		if ($s->delivery) return $this->locals[spl_object_id($s->destination)] ?? null;
		$output = $this->locals[spl_object_id($s->value)] = $this->record_slot($type);
		$this->defer_record($type, $output);
		return $output;
	}

	private function publish_iteration_record(scalar_place $output, scalar_place $slot): void
	{
		$this->replace_record($output, $slot);
		foreach ($this->pending_records[$output->name] ?? [] as $live) $this->function->store($live, 1);
	}

	/** Publish the copied value before entering the body or bind the prepared borrow. */
	private function collection_iteration_value(ast_foreach_statement $s, ?scalar_place $owner, string $index,
		scalar_place|lowered_optional_record|null $output): void
	{
		$id = spl_object_id($s->value);
		if ($s->mode !== iteration_delivery::owned || $output !== null) {
			$slot = $this->projected_slot($owner, $s->source_value, $index, 'buffer_list');
			if ($output instanceof lowered_optional_record) {
				$this->copy_optional_record($output, $this->optional_record_parts($slot), assign_payload: true);
			} elseif ($output !== null) {
				$this->publish_iteration_record($output, $slot);
			} elseif ($s->value->type_def() instanceof nullable_record_type_definition) {
				$this->optional_records[$id] = $this->optional_record_parts($slot);
			} else $this->locals[$id] = $slot;
		} else {
			$this->iteration_result($s->value, $s->keys_only ? $s->key_call : $s->item_call);
			if ($s->delivery) $this->statements([$s->delivery]);
		}
	}

	/** Retain a selected source for the loop, and bind actual slots only inside the protected body. */
	private function collection_loop(ast_foreach_statement $s): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($s) {
			$output = null;
			$prepare = function () use ($s, &$output) {
				$output = $this->collection_record_output($s);
			};
			$this->bounded_collection_loop($s->limit_call->receiver, $s->limit_call, $s, function (string $index, ?scalar_place $owner) use ($s, &$output) {
				$this->locals[spl_object_id($s->item_call->arguments[0])] = $index;
				if ($s->key_call) $this->locals[spl_object_id($s->key_call->arguments[0])] = $index;
				$cache = $s->cache_cursor !== null;
				if ($cache) $this->cache_iteration_value($s, $owner, $index);
				if ($s->key && $s->key_call) $this->iteration_result($s->key, $s->key_call);
				elseif ($s->key) $this->initialize($s->key, $index);
				if (!$cache || $s->keys_only) $this->collection_iteration_value($s, $owner, $index, $output);
				$this->block_statements($s->body);
			}, $prepare);
		});
	}

	/** Key-only traversal observes liveness. Value delivery holds the target through this visit. */
	private function cache_iteration_value(ast_foreach_statement $s, scalar_place $owner, string $index): void
	{
		$next = $this->continues[spl_object_id($s)];
		if ($s->keys_only) {
			$source = $s->source_value;
			$field = self::projected_values($source);
			$values = $this->function->field($owner, $field->short_name);
			$this->branch_absent($this->weak_buffer_alive($values, $index, $field->type_def()->element_type), $next);
			return;
		}
		$weak = $this->projected_slot($owner, $s->source_value, $index, 'buffer_list');
		$value = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($value, owner_opcode::lock, $weak, null, true);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $value);
		++$this->next_guard;
		$this->branch_absent($this->function->define(scalar_opcode::owner_present, [$value]), $next);
		$this->locals[spl_object_id($s->value)] = $value;
		if ($s->delivery) $this->statements([$s->delivery]);
	}

	/** A provider returns a one-based next position. Recheck both bounds before selecting its live slot. */
	private function checked_sparse_next(ast_collection_call $advance, ast_call_expression $limit, string $position,
		int|string $extent, lowered_label $body, lowered_label $end): int|string
	{
		$this->locals[spl_object_id($advance->arguments[0])] = $position;
		$next = $this->value($advance);
		$initial = $this->label('sparse_initial');
		$current = $this->label('sparse_live');
		$this->function->instructions[] = new lowered_branch('sgt', $next, $position, $initial, $end);
		$this->function->instructions[] = $initial;
		$this->function->instructions[] = new lowered_branch('sle', $next, $extent, $current, $end);
		$this->function->instructions[] = $current;
		$this->function->instructions[] = new lowered_branch('sle', $next, $this->value($limit), $body, $end);
		return $next;
	}

	/** Seek a live dense row by logical order, then enforce the original cursor cutoff. @return array{int|string,int|string} */
	private function checked_cache_next(weak_cache_cursor_plan $plan, string $previous, int|string $extent,
		lowered_label $body, lowered_label $end): array
	{
		$this->locals[spl_object_id($plan->seek->arguments[0])] = $previous;
		$selected = $this->value($plan->seek);
		$found = $this->label('cache_found');
		$this->function->instructions[] = new lowered_branch('sgt', $selected, 0, $found, $end);
		$this->function->instructions[] = $found;
		$index = $this->function->define(scalar_opcode::subtract, [$selected, 1]);
		$this->locals[spl_object_id($plan->ordinal->arguments[0])] = $index;
		$next = $this->value($plan->ordinal);
		$ordered = $this->label('cache_ordered');
		$this->function->instructions[] = new lowered_branch('sgt', $next, $previous, $ordered, $end);
		$this->function->instructions[] = $ordered;
		$this->function->instructions[] = new lowered_branch('sle', $next, $extent, $body, $end);
		return [$index, $next];
	}

	/** Cap visits at the initial count and recheck the live prefix after each body. */
	private function bounded_collection_loop(ast_expression $source, ?ast_call_expression $limit, ast_node $loop,
		\Closure $visit, ?\Closure $after_source = null): void
	{
		$key = spl_object_id($source);
		if (!$limit) $owner = $this->fixed_source($source);
		// Projected inputs have separate field addresses. A closed source lends its actual owner.
		elseif ($this->function->signature->shared?->record && !$source->ordinary_storage()) $owner = null;
		elseif ($limit->receiver_access === record_access::checked_inline) {
			// Retain the selected carrier, including call results and shared fields.
			// Each method rechecks presence before projecting the live payload.
			$slot = $this->optional_collection_receiver($source);
			$this->guarded_receivers[$key] = $slot->storage;
			$owner = $slot->payload;
		} else $this->guarded_receivers[$key] = $owner = $this->inline_receiver($source);
		if ($after_source) $after_source();
		$extent = $limit ? $this->value($limit) : $source->type_def()->extent;
		if ($limit && $this->function->signature->async && async_task_binding::cooperative_words()) {
			// A backedge after suspension still uses the count selected before the first visit.
			$saved_extent = $this->function->place();
			$this->function->store($saved_extent, $extent);
			$extent = $saved_extent;
		}
		$position = $this->function->place();
		$this->function->store($position, 0);
		$id = spl_object_id($loop);
		$test = $this->continues[$id] = $this->label('next');
		$check = $limit ? $this->label('live_size') : null;
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$advance = $loop instanceof ast_foreach_statement ? $loop->sparse_next : null;
		$cache = $loop instanceof ast_foreach_statement ? $loop->cache_cursor : null;
		$this->function->instructions[] = $test;
		$this->scoped(function () use ($visit, $owner, $limit, $position, $extent, $check, $body, $end, $advance, $cache) {
			$index = $this->function->load($position);
			$extent = $extent instanceof scalar_place ? $this->function->load($extent) : $extent;
			$this->function->instructions[] = new lowered_branch('slt', $index, $extent, $check ?? $body, $end);
			$next = null;
			if ($limit) {
				$this->function->instructions[] = $check;
				if ($cache) [$index, $next] = $this->checked_cache_next($cache, $index, $extent, $body, $end);
				elseif ($advance) $next = $this->checked_sparse_next($advance, $limit, $index, $extent, $body, $end);
				else $this->function->instructions[] = new lowered_branch('slt', $index, $this->value($limit), $body, $end);
			}
			$this->function->instructions[] = $body;
			if ($next === null) $next = $this->function->define(scalar_opcode::add, [$index, 1]);
			elseif ($advance) $index = $this->function->define(scalar_opcode::subtract, [$next, 1]);
			$this->function->store($position, $next);
			$visit($index, $owner, $end);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->guarded_receivers[$key], $this->breaks[$id], $this->continues[$id]);
	}

	/** Lower indexed traversal while preserving its transfer destinations. */
	private function scalar_vector_loop(ast_foreach_statement $s, string|scalar_place $source, ?\Closure $select = null): void
	{
		if ($s->keys_only || $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$writable = $s->mode === iteration_delivery::borrowed_write;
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
			if ($select !== null) {
				$check = $this->label('live_source');
				$this->function->instructions[] = new lowered_branch('slt', $this->function->load($position), $limit, $check, $end);
				$this->function->instructions[] = $check;
				$selected = $this->function->place();
				$this->scoped(fn() => $this->function->store($selected,
					$this->function->define(scalar_opcode::vector_next, [$select(), $position, $limit, $out])));
				$ready = $this->function->load($selected);
			} else $ready = $this->function->define(scalar_opcode::vector_next, [$source, $position, $limit, $out]);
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
			$this->publish_iteration_value($s, $out);
			if ($s->key !== null || $writable) {
				$current = $this->function->define(scalar_opcode::subtract, [$this->function->load($position), 1]);
				if ($s->key !== null) $this->initialize($s->key, $current);
				if ($writable) {
					$slot = $this->function->temporary_place('i64');
					$this->function->instructions[] = new lowered_vector_binding($source, $current, $slot);
					$this->locals[spl_object_id($s->value)] = $slot;
				}
			}
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
