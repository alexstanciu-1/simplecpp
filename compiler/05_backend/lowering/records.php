<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/record_values.php';

/**
 * Inline record construction and field selection over stable, prepared value storage.
 * Stage 3: activate each concrete or projected record only after construction succeeds.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
trait Lowered_Records
{
	use Lowered_Record_Values;

	/** @var array<string,list<scalar_place>> Authored drops scoped to the declaration across branch-local writes. */
	private array $pending_records = [];

	/** Register cleanup in the declaring block, before any conditional writes. */
	private function defer_record(record_type_definition $type, scalar_place $slot): void
	{
		$guards = [];
		foreach ($this->completed_subobjects($slot) as [$member, $drop]) {
			$guards[] = $this->pending_drop($member, $drop);
		}
		$drop = $this->declarations->destructors[$type->declaration->name()] ?? null;
		if ($drop !== null) $guards[] = $this->pending_drop($slot, $drop);
		$this->pending_records[$slot->name] = $guards;
	}

	/** Establish the destination only on the normal edge of the initializer. */
	private function establish_record(scalar_place $place, ast_expression $value, int $conversion): void
	{
		$this->scoped(function () use ($place, $value, $conversion) {
			if ($conversion & value_conversion::EXTRACT) $this->replace_record($place, $this->checked_record_payload($value));
			elseif (isset($this->pending_records[$place->name]) && $value->constructs_inline_record()) {
				// A previous branch may have established the local. Keep it intact if construction throws.
				$stage = $this->record_layout_slot($this->function->layouts[$place->type]);
				$this->initialize_record($stage, $value);
				$this->copy_record($place, $stage, physical_operation::commit, move_strings: true);
			} else $this->initialize_record_value($place, $value);
		});
		foreach ($this->pending_records[$place->name] ?? [] as $live) $this->function->store($live, 1);
	}

	/** A pending iteration slot or an alias of it is not a deferred local declaration. */
	private static function deferred_local(ast_local_binding $local): bool
	{
		return $local instanceof ast_local_declaration && $local->initializer instanceof ast_struct_default
			&& $local->initializer->deferred;
	}

	/** Arm authored cleanup only after all fields have been initialized. */
	private function record_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		$record = $type->declaration;
		if (self::deferred_local($local)) {
			$slot = $this->locals[spl_object_id($local)] = $this->record_slot($type);
			$this->defer_record($type, $slot);
			return;
		}
		$drop = $this->declarations->destructors[$record->name()] ?? null;
		if (Lowered_Declarations::managed_record($type)) {
			if (($place = $this->construct_vector_record_copy($type, $local->initializer)) !== null) {
				$this->locals[spl_object_id($local)] = $place;
				$this->complete_record($type, $place);
				return;
			}
			$place = $this->locals[spl_object_id($local)] = $this->record_slot($type);
			if ($local->initializer->constructs_inline_record()) $this->initialize_record($place, $local->initializer);
			else $this->scoped(fn() => $this->initialize_record_value($place, $local->initializer, fresh: true));
			$this->complete_record($type, $place, $local->initializer->constructs_inline_record());
			return;
		}
		$init = $local->initializer;
		$producer = $this->awaited_operand($init);
		$task_initializer = $producer instanceof ast_call_expression && $producer->type_def() === $type
			&& $this->stages_record_result($producer);
		// A staged empty value still needs its addressable byte and normal completion guard.
		$signature = $this->function->signature;
		$task_result_local = $signature->staged_task_record
			&& ($signature->output === 'r_' . Lowered_Declarations::symbol($record->name())
				|| $this->optional_record_result?->optional_payload === $type->name);
		if ($record->fields || $record->base_reference !== null || $type->constructor() !== null || $drop === null
			|| $task_result_local || $task_initializer) {
			$layout = $this->declarations->layout($type, $this->function, $drop !== null);
			if ($layout->has_heap_only_subobjects()) Scalar_Lowering::unsupported($local);
			if ($drop !== null && in_array('shared', $layout->fields, true)) Scalar_Lowering::unsupported($local);
			$place = $this->locals[spl_object_id($local)] = $this->function->place($layout->name);
			if (self::plain_record_lookup($init)) {
				$this->coalesce_hash_record($place, $init);
			} elseif ($task_initializer) {
				$this->scoped(fn() => $this->call($producer, $place));
			} else $this->initialize_record($place, $init);
		} else {
			if (!$local->initializer->constructs_inline_record()) Scalar_Lowering::unsupported($local);
			$place = new scalar_place('guard' . $this->next_guard, $drop->record);
		}
		if ($drop !== null) {
			if ($this->function->region === null) Scalar_Lowering::unsupported($local);
			$this->arm_record_destructor($type, $place);
		}
	}

	/** Construct a vector element copy in fresh storage. The provider owns partial rollback. */
	private function construct_vector_record_copy(record_type_definition $type, ast_expression $source): ?scalar_place
	{
		if (!$this->requirements?->provides('composed-elements') || !$source instanceof ast_index_expression
			|| ($read = $source->collection_call)?->name !== 'at') return null;
		$receiver = $read->receiver?->type_def();
		if (!$receiver instanceof published_collection_application || $receiver->standard_arguments()?->collection_family() !== 'vector') return null;
		$layout = $this->declarations->layout($type, $this->function, true);
		if (!$layout->composed_range || $layout->has_heap_only_subobjects() || $layout->has_optional_fields
			|| $layout->optional_payload !== null || $layout->active_cases || $layout->subobject_drops) return null;
		$signature = $this->published_direct_signature($read);
		$physical = $signature?->projected;
		if (!$physical?->managed_output || $physical->output !== $layout->name) return null;
		$place = $this->function->place($layout->name);
		$signature = clone $signature;
		$signature->construct_into($place);
		$this->method_call($read, $signature, $place);
		$this->begin_record_members($place, $layout, initialize: false);
		return $place;
	}

	/** The copied subobjects now belong to the destination's lexical scope. */
	private function arm_copied_fields(scalar_place $slot): void
	{
		if ($this->ordered_inline_cleanup($slot)) {
			$this->arm_ordered_inline_fields($slot);
			return;
		}
		foreach ($this->completed_subobjects($slot) as [$member, $drop]) {
			$this->arm_completed_record($drop, $member);
		}
	}

	/** Register the layouts used by this definition or direct call. */
	private function signature_layouts(ast_function_declaration $fn): void
	{
		$projected = $this->function->signature->shared?->record;
		$result = $fn->return_type_def();
		$open_result = $projected && Generic_Capabilities::symbolic($result);
		if ($projected && ($payload = operation_requirements::projected_payload($result))) {
			$this->optional_record_result = $this->projected_carrier_layout($result, $payload);
		} elseif (!$open_result && self::record_carrier($result)) {
			$this->optional_record_result = $this->optional_record_layout($result, $fn);
		}
		if (($table = $this->function->signature->record_table) !== null) {
			$this->register_record_table($table, $fn->return_type_def());
		}
		if ($this->function->signature->sequence_element !== null && $fn->return_type_def()->element_type instanceof record_type_definition)
			$this->declarations->layout($fn->return_type_def()->element_type, $this->function, true);
		$output = $this->function->signature->output;
		if ($output === 'ir_segment_range') $this->range_layout();
		if (lowered_layout::carrier_layout_name($output)) $this->carrier_layout($output);
		foreach ($fn->parameters as $index => $p) {
			// Projected fields have independent addresses. Only a closed type has an ordinary layout.
			if ($projected && Generic_Capabilities::symbolic($p->type_def())) continue;
			if (($table = lowered_record_table::from($p->type_def())) !== null) {
				$this->register_record_table($table, $p->type_def());
			}
			$name = $this->function->signature->parameter_types[$index] ?? '';
			if ($name === 'ir_segment_range') $this->range_layout();
			if (lowered_layout::carrier_layout_name($name)) $this->carrier_layout($name);
			if ($p->type_def() instanceof record_type_definition) {
				$record = $p->type_def();
				$destructible = isset($this->declarations->destructors[$record->declaration->name()]);
				$layout = $this->declarations->layout($record, $this->function, $destructible || Lowered_Declarations::managed_record($record));
				if ($projected) continue;
				if ($layout->has_heap_only_subobjects() && $p->mode === passing_mode::value) Scalar_Lowering::unsupported($p);
				// A borrowed record keeps the caller's lifetime and needs no parameter copy or drop.
				if ($p->mode !== passing_mode::value || (!$fn->is_async && $this->function->signature->inputs[$index] === 'snapshot')) continue;
				if ($layout->subobject_drops) Scalar_Lowering::unsupported($p);
				if ($destructible && !$layout->scalar_fields_only($this->function->layouts) && ($fn->is_async || !Lowered_Declarations::word_and_string_fields($record))) Scalar_Lowering::unsupported($p);
			}
		}
		if (!$open_result && $result instanceof record_type_definition) {
			$drop = $this->declarations->destructors[$result->declaration->name()] ?? null;
			$destructible = $drop !== null;
			if ($fn->is_async && $drop !== null) $this->function->destructors[$drop->record] = $drop;
			$layout = $this->declarations->layout($result, $this->function, $destructible || Lowered_Declarations::managed_record($result));
			if ($projected) return;
			if ($layout->has_heap_only_subobjects() && !$fn->returns_reference) Scalar_Lowering::unsupported($fn);
			if ($destructible && !$layout->scalar_fields_only($this->function->layouts)
				&& !Lowered_Declarations::word_and_string_fields($result)) Scalar_Lowering::unsupported($fn);
		}
	}

	/** Publish a prepared case after evaluating its payloads in written order. */
	private function payload_enum_value(ast_payload_enum_case $case, ?ast_call_expression $call, ?scalar_place $destination = null): scalar_place
	{
		$values = [];
		foreach ($this->declarations->payload_enum_slots($case) as $position => $payload) {
			$argument = $call->arguments[$position];
			$conversion = $call->conversion($position);
			$values[$payload->field] = match ($payload->operand) {
				payload_enum_operand::owner => $this->shared_argument($argument, $conversion),
				payload_enum_operand::text_snapshot => $this->materialize_string($argument, $conversion),
				payload_enum_operand::text => $this->string_operand($argument, $conversion),
				payload_enum_operand::word => $this->word_operand($payload->type, $argument, $conversion),
			};
		}
		$layout = $this->declarations->layout($case->parent->definition, $this->function);
		$slot = $destination ?? ($layout->managed_value ? $this->record_layout_slot($layout) : $this->function->place($layout->name));
		foreach ($layout->fields as $name => $storage) {
			$target = $this->function->field($slot, $name);
			if ($storage === 'string') {
				$text = $values[$name] ?? $this->string_literal_slot('');
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $target, $text);
			} elseif ($storage === 'shared') {
				$owner = $values[$name] ?? null;
				$this->function->instructions[] = new lowered_owner_write($target,
					$owner === null ? owner_opcode::empty : owner_opcode::take, $owner, null, false);
			} else $this->function->store($target, $name === 'case_tag' ? $case->tag : ($values[$name] ?? 0));
		}
		return $slot;
	}

	/**
	 * Construct in local storage or assign a previously snapshotted whole value.
	 * Stage 3: preserve partial cleanup across concrete and projected record construction.
	 */
	#[Migrated('M08')]
	#[Action('initialize_record')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	private function initialize_record(scalar_place $place, ast_expression $source): void
	{
		if ($source instanceof ast_call_expression && self::weak_lookup($source) !== null) {
			$this->call($source, $place);
			return;
		}
		if (prepared_map_lookup::immediate_for($source)) {
			$this->initialize_record_value($place, $source, fresh: true);
			return;
		}
		if ($this->initialize_from_optional_record($place, $source)) return;
		if ($source instanceof ast_new_expression && $source->type_def() instanceof record_type_definition
			&& $source->type_def()->declaration->is_restricted_union) {
			$this->declared_fields($place, $source->type_def(), []);
			return;
		}
		$call = $source instanceof ast_collection_expression || $source instanceof ast_keyed_collection_expression ? $source->record_call : null;
		if ($call === null && !$source->constructs_inline_record()) {
			$this->function->store($place, $this->value($source));
			return;
		}
		$type = Resolved_Value::shared_payload($source->type_def()) ?? $source->type_def();
		if (($construction = $call ?? ($source->constructs_inline_record() ? $source : null)) !== null
			&& ($constructor = $type->constructor()) !== null) {
			$signature = $this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($source);
			$this->scoped(function () use ($construction, $signature, $place, $type, $constructor) {
				$arguments = $this->arguments($construction, $signature, true, $constructor);
				$this->invoke_constructor($type, $place, $signature, $arguments);
			});
			return;
		}
		if ($call !== null && $this->ordered_inline_cleanup($place)) {
			$this->scoped(function () use ($place, $type, $source, $call) {
				$values = $this->record_arguments($type, $source, $call);
				$this->initialize_fields($place, $type, $values, arm_inline_fields: true);
				$this->populate_record($place, $call);
			}, published_record: $place);
			return;
		}
		$this->initialize_fields($place, $type, $this->record_arguments($type, $source, $call),
			arm_inline_fields: $source->constructs_inline_record() && $this->ordered_inline_cleanup($place));
		if ($call) $this->populate_record($place, $call);
	}

	/** Static literals use the same prepared operations as instance defaults. */
	public function initialize_static(lowered_global $global, ast_data_construction $construction): scalar_function
	{
		$this->function = new scalar_function($global->initializer);
		$this->declarations->use_layout($global->type, $this->function);
		$place = $this->function->globals[$global->name] = new scalar_place($global->name, $global->type, global: true, collection_global: true);
		$this->begin_flow();
		$this->populate_record($place, $construction);
		$this->function->return_kind = scalar_return::absent;
		(new Cleanup_Planner())->finish($this->function);
		return $this->function;
	}

	/** Preserve the normal projected call ABI while the guarded receiver is still private. */
	private function populate_record(scalar_place $place, ast_data_construction $construction): void
	{
		if ($construction->parent instanceof ast_keyed_collection_expression && count($construction->initializers) > 1) {
			// Duplicate detection follows all input effects. Keep every by-value argument
			// live until the ordered insertions complete or unwind the private receiver.
			$this->scoped(function () use ($place, $construction) {
				$staged = [];
				foreach ($construction->initializers as $call) {
					$this->declarations->require_generic_layout($call->implementation()->receiver);
					$signature = $this->published_direct_signature($call);
					$staged[] = [$call, $signature, $this->arguments($call, $signature, true)];
				}
				// Arm the partial table after its inputs. On failure it drops before
				// the not-yet-consumed snapshots, just like native keyed construction.
				$building = $this->empty_collection_record($construction->type_def());
				foreach ($staged as [$call, $signature, $arguments]) {
					$this->emit_bound_call($call, $signature, null, $building, null, null, $arguments);
					$value = $arguments[1];
					if ($value instanceof scalar_place && $value->type === 'shared' && !($call->arguments[1]->call_borrow ?? false)) {
						$this->function->instructions[] = new lowered_owner_write($value, owner_opcode::empty, null, null, false);
					}
				}
				$this->copy_record($place, $building, physical_operation::commit, move_strings: true);
			});
			return;
		}
		foreach ($construction->initializers as $call) {
			$this->declarations->require_generic_layout($call->implementation()->receiver);
			$this->scoped(fn() => $this->bound_call($call, $this->published_direct_signature($call), null, $place));
		}
	}

	/** Evaluate written constructor arguments in order and index their snapshots by field. @return array<string,int|string|scalar_place> */
	private function record_arguments(record_type_definition $type, ast_expression $source, ?ast_expression $call): array
	{
		$values = [];
		$construction = $call ?? $source;
		$fields = $call === null ? array_values($type->declaration->fields) : $type->declaration->data_constructor->parameters;
		foreach ($construction->arguments as $i => $argument) {
			$slot = $construction->named->slots[$i] ?? $i;
			$field = $fields[$slot];
			$field_type = $field->type_def();
			$storage = $this->function->layouts['r_' . Lowered_Declarations::symbol($field->parent->name())]->fields[$field->short_name] ?? null;
			if (native_index_layout::of($field_type) === native_index_layout::table) {
				if ($construction->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($argument);
				if ($kind = self::word_hash_storage($field_type) ?? self::record_hash($field_type) ?? self::application_hash_result($field_type))
					$values[$field->short_name] = $this->hash_snapshot($field_type, $kind, $argument);
				elseif (self::string_hash($field_type)) $values[$field->short_name] = $this->physical_input($field_type, $argument, $construction->conversion($i));
				else Scalar_Lowering::unsupported($argument);
			} elseif (self::box_kind($field_type) !== null) {
				$values[$field->short_name] = $this->boxed_input($field_type, $argument, $construction->conversion($i));
			} elseif ($storage === 'vector') {
				$value = $this->function->place('vector');
				$this->initialize_vector($value, $argument);
				$values[$field->short_name] = $value;
			} elseif ($storage === 'vector_string') {
				// Hold an owned snapshot until every written argument has finished evaluating.
				if ($construction->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($argument);
				$values[$field->short_name] = $this->string_vector_operand($argument, true);
			} elseif ($storage === 'exception') {
				$value = $this->native_value_slot('exception');
				$this->function->define(scalar_opcode::error_assign, [$value, $this->error_value($argument, 'exception', $construction->conversion($i))]);
				$values[$field->short_name] = $value;
			} elseif ($storage === 'vector_bool_t' || isset(lowered_layout::NATIVE_FIELDS[$storage])) {
				$values[$field->short_name] = $this->native_snapshot($field_type, $argument, $construction->conversion($i));
			} elseif ($field_type instanceof dense_storage_type) {
				if ($storage !== 'sequence' || $construction->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($argument);
				$values[$field->short_name] = $this->owned_sequence_value($field_type, $argument);
			} elseif (self::record_carrier($field_type) && $field_type->accepts_empty()) {
				$values[$field->short_name] = $this->optional_record_argument($field_type, $argument, $construction->conversion($i));
			} elseif ($field_type->scalar_kind() === value_kind::string) {
				$value = $this->materialize_string($argument, $construction->conversion($i));
				$values[$field->short_name] = $value;
			} elseif (($layout_name = $this->declarations->carrier($field_type)?->direct) !== null) {
				$values[$field->short_name] = $this->carrier_snapshot($layout_name, $argument, $construction->conversion($i));
			} elseif (($kind = Lowered_Declarations::sequence_handle($field_type)) !== null
				&& self::owner_slot_conversion($kind, $construction->conversion($i))) {
				$values[$field->short_name] = $this->owner_snapshot($kind, $argument, $construction->conversion($i));
			} elseif (Lowered_Declarations::managed_record($field_type) && $construction->conversion($i) === value_conversion::identity) {
				$value = $this->record_slot($field_type);
				$this->initialize_record_value($value, $argument);
				$this->complete_record($field_type, $value, $argument->constructs_inline_record());
				$values[$field->short_name] = $value;
			} elseif ($field_type instanceof record_type_definition && $construction->conversion($i) === value_conversion::identity
				&& ($argument instanceof ast_keyed_collection_expression || $argument instanceof ast_collection_expression) && $argument->record_call !== null) {
				$value = $this->function->place($this->declarations->layout($field_type, $this->function)->name);
				$this->initialize_record($value, $argument);
				$values[$field->short_name] = $this->function->load($value);
			} elseif (Lowered_Declarations::scalar_storage($field_type) !== null) {
				$values[$field->short_name] = $this->word_operand($field_type, $argument, $construction->conversion($i));
			} elseif ($construction->conversion($i) === value_conversion::identity) {
				$values[$field->short_name] = $this->value($argument);
			} else Scalar_Lowering::unsupported($argument);
		}
		return $values;
	}

	/** Initialize in field order after snapshotting written arguments in their evaluation order. @param array<string,int|string|scalar_place|lowered_optional_record> $values */
	private function initialize_fields(scalar_place $base, record_type_definition $type, array $values,
		bool $heap = false, bool $arm_inline_fields = false): void
	{
		if (($parent = $type->base()) !== null) {
			$parent_slot = $this->function->field($base, lowered_layout::BASE);
			$this->initialize_fields($parent_slot, $parent, $values, $heap, $arm_inline_fields);
			$this->complete_subobject($base, lowered_layout::BASE, $parent, $parent_slot, $heap, $arm_inline_fields);
		}
		$this->declared_fields($base, $type, $values, heap: $heap, arm_inline_fields: $arm_inline_fields);
	}

	/** A constructor with late writes records completion order in its existing live words. */
	private function mark_owned_subobject(scalar_place $base, string $field, bool $heap = true): bool
	{
		$layout = $this->function->layouts[$base->type];
		$flag = $layout->owned_subobjects[$field] ?? null;
		if ($flag === null || (!$heap && !$layout->has_heap_only_subobjects())) return false;
		$rank = 1;
		if ($this->completion_count !== null && ($base->aggregate ?? $base) === $this->receiver) {
			$rank = $this->function->define(scalar_opcode::add, [$this->function->load($this->completion_count), 1]);
			$this->function->store($this->completion_count, $rank);
		}
		$this->function->store($this->function->field($base, $flag), $rank);
		return true;
	}

	private function complete_subobject(scalar_place $base, string $field, record_type_definition $type, scalar_place $slot,
		bool $heap, bool $arm_inline_fields): void
	{
		if (!$this->mark_owned_subobject($base, $field, $heap)
			&& ($heap || $arm_inline_fields || !$this->ordered_inline_cleanup($base))) $this->arm_record_destructor($type, $slot);
	}

	/** Initialize only the declaring subobject after construction of its base. @param array<string,int|string|scalar_place|lowered_optional_record> $values @param array<string,int|string|scalar_place> $parameters */
	private function declared_fields(scalar_place $base, record_type_definition $type, array $values, array $parameters = [],
		bool $heap = true, bool $arm_inline_fields = false): void
	{
		if ($type->declaration->is_restricted_union) {
			$this->function->instructions[] = new lowered_union_init($base);
			return;
		}
		foreach ($type->declaration->methods as $method) {
			if (!$method->has_virtual_dispatch()) continue;
			$slot = $this->function->field($base, '@method_' . $method->short_name);
			if ($method->is_abstract) {
				$this->function->instructions[] = new lowered_empty_field($slot);
				continue;
			}
			$target = $this->publish_method_target($method);
			$this->function->instructions[] = new lowered_method_binding($slot, $target);
		}
		foreach ($type->declaration->fields as $field) {
			if ($arm_inline_fields) $this->arm_inline_member_reset($base, $field->short_name);
			if (array_key_exists($field->short_name, $parameters)) {
				$place = $this->function->field($base, $field->short_name);
				$from = $parameters[$field->short_name];
				if ($from instanceof scalar_place) $this->copy_field($this->function->layouts[$base->type], $field->short_name, $place, $from, heap: $heap);
				else $this->function->store($place, $from);
				$this->mark_owned_subobject($base, $field->short_name, $heap);
				continue;
			}
			$field_type = $field->type_def();
			if ((self::string_hash($field_type) || self::word_hash_storage($field_type) !== null || self::application_hash_field($field_type) !== null || self::record_hash($field_type) !== null) && Lowered_Declarations::default_hash_storage($field) && !isset($values[$field->short_name])) continue;
			if ($field->initializer === null && !isset($values[$field->short_name]) && ($field_type->scalar_kind() === value_kind::string
				|| in_array(vector_storage_kind::of($field_type), [vector_storage_kind::strings, vector_storage_kind::integers], true))) continue;
			$place = $this->function->field($base, $field->short_name);
			$completed = $values[$field->short_name] ?? null;
			if ($completed instanceof lowered_optional_record) {
				// A typed reader stage has already completed this field.
				$this->transfer_success($place, $completed, consume: true, heap: $heap);
				$this->mark_owned_subobject($base, $field->short_name, $heap);
				continue;
			}
			if (self::record_carrier($field_type) && $field_type->accepts_empty()) {
				if (isset($values[$field->short_name])) {
					$this->copy_optional_record($this->optional_record_parts($place),
						$this->optional_record_parts($values[$field->short_name]), consume: true);
				}
				continue;
			}
			if ($field->type_def() instanceof fixed_array_type) {
				if (isset($values[$field->short_name])) Scalar_Lowering::unsupported($field);
				if ($field->initializer !== null) $this->fixed_initialize($place, $field->type_def(), $field->initializer);
				else $this->function->define(scalar_opcode::bytes_zero, [$place, $field->type_def()->bytes]);
				continue;
			}
			if (isset(type_registry::BOXED_STORAGE[$place->type])) {
				if (isset($values[$field->short_name])) $this->function->define(scalar_opcode::box_assign, [$place, $values[$field->short_name]]);
				continue;
			}
			if ($place->type === 'exception') {
				if (isset($values[$field->short_name])) $this->function->define(scalar_opcode::error_assign, [$place, $values[$field->short_name]]);
				continue;
			}
			if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$place->type]) || isset(lowered_layout::NATIVE_FIELDS[$place->type]) || $place->type === 'vector_bool_t' || ($place->type === 'vector' && isset($values[$field->short_name]))) {
				if (isset($values[$field->short_name])) {
					$this->commit_field($place, $values[$field->short_name], field_lifetime::move_new);
				} elseif (field_lifetime::guarded($place->type)) {
					$this->function->instructions[] = new lowered_field_lifetime($place, physical_operation::initialize);
				}
				continue;
			}
			if (native_index_layout::of($field_type) === native_index_layout::table && isset($values[$field->short_name])) {
				$this->function->define(scalar_opcode::collection_move_replace, [$place, $values[$field->short_name]]);
				continue;
			}
			if ($field->initializer instanceof ast_keyed_collection_expression && ($hash = self::word_hash_storage($field->type_def())) !== null) {
				$this->scoped(function () use ($field, $hash, $place) {
					$initial = $this->hash_snapshot($field->type_def(), $hash, $field->initializer);
					$this->function->define(scalar_opcode::collection_move_replace, [$place, $initial]);
				});
				continue;
			}
			if ($place->type === 'vector' && $field->initializer instanceof ast_collection_expression) {
				if ($field->initializer->elements) $this->scoped(function () use ($field, $place) {
					$initial = $this->function->place('vector');
					$this->initialize_vector($initial, $field->initializer);
					$this->function->define(scalar_opcode::collection_move_replace, [$place, $initial]);
				});
				continue;
			}
			if ($place->type === 'sequence') {
				if (isset($values[$field->short_name])) {
					$element = $this->function->layouts[$base->type]->sequence_element($field->short_name);
					$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $element, $place, $values[$field->short_name]);
				} elseif ($field->initializer instanceof ast_collection_expression && $field->initializer->elements) {
					$this->scoped(function () use ($field, $place) {
						$vector = $field->type_def();
						$initial = $this->sequence_snapshot($vector, $field->initializer);
						$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($vector), $place, $initial);
					});
				}
				continue;
			}
			if (lowered_layout::direct_carrier($place->type)) {
				$input = $values[$field->short_name] ?? null;
				if ($input instanceof scalar_place) $this->function->instructions[] = new lowered_nullable_string_write($place, $input);
				elseif ($input !== null) $this->function->store($place, $input);
				elseif ($field->initializer !== null) $this->commit_direct_carrier($place, $field->initializer, $field->conversion);
				elseif ($place->type !== 'nullable_string') $this->clear_direct_carrier($place);
				continue;
			}
			if (in_array($place->type, ['string', 'vector_string'], true)) {
				if (isset($values[$field->short_name])) {
					if ($place->type === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $place, $values[$field->short_name]);
					else $this->function->define(scalar_opcode::collection_move_replace, [$place, $values[$field->short_name]]);
				} elseif ($field->initializer !== null) $this->scoped(fn() => $this->assign_native_field($place, $field->initializer));
			} elseif ($place->type === 'weak') {
				if (isset($values[$field->short_name])) {
					$this->function->instructions[] = new lowered_owner_write($place, owner_opcode::take, $values[$field->short_name], null, false);
				} elseif ($field->initializer !== null) {
					if (!in_array($field->conversion, [value_conversion::identity, value_conversion::owner_view], true)) Scalar_Lowering::unsupported($field);
					$this->scoped(fn() => $this->write_owner($place, $field->initializer, false));
				}
			} elseif ($place->type === 'shared') {
				if ($field->initializer !== null && $field->initializer->type_def()->scalar_kind() !== value_kind::null) Scalar_Lowering::unsupported($field);
				$this->function->instructions[] = new lowered_empty_field($place);
				if (isset($values[$field->short_name])) $this->function->instructions[] = new lowered_owner_write($place, owner_opcode::take, $values[$field->short_name], null, false);
			} elseif (isset($values[$field->short_name]) && Lowered_Declarations::managed_record($field->type_def())) {
				// The argument is a private snapshot. A pending authored drop must still observe its fields.
				$nested = $field->type_def();
				$transfer = Lowered_Declarations::collection_record($nested) || ($nested->supports_value_move()
					&& !$this->function->layouts[$place->type]->subobject_drops && !isset($this->declarations->destructors[$nested->name]));
				$this->copy_record($place, $values[$field->short_name], physical_operation::write(false, $transfer),
					move_strings: true, heap: $heap, arm_inline_fields: $arm_inline_fields);
			} elseif ($completed instanceof scalar_place && $field->type_def() instanceof record_type_definition) {
				$this->copy_field($this->function->layouts[$base->type], $field->short_name, $place, $completed, heap: $heap);
			} elseif ($completed !== null) $this->function->store($place, $completed);
			elseif ($field->initializer instanceof ast_collection_literal && $field->initializer->record_call) {
				$this->populate_record($place, $field->initializer->record_call);
				$this->complete_subobject($base, $field->short_name, $field->type_def(), $place, $heap, $arm_inline_fields);
			} elseif ($field->initializer !== null && Lowered_Declarations::scalar_storage($field->type_def()) !== null) {
				$this->function->store($place, $this->word_operand($field->type_def(), $field->initializer, $field->conversion));
			} elseif ($field->initializer !== null) {
				if ($field->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($field);
				$this->function->store($place, $this->value($field->initializer));
			} elseif ($field->type_def() instanceof record_type_definition) {
				$nested = $field->type_def();
				if ($field->deferred) continue;
				if ($field->default_factory !== null) {
					$this->function->define(scalar_opcode::call, [], Scalar_Lowering::library_signature($field->default_factory), $place);
				} elseif (($constructor = $nested->constructor()) === null) {
					$this->initialize_fields($place, $nested, [], $heap, $arm_inline_fields);
				} else {
					if ($arm_inline_fields) $this->arm_ordered_inline_fields($place);
					$this->scoped(function () use ($nested, $place, $constructor) {
						$signature = $this->signatures[spl_object_id($constructor)];
						$this->invoke_constructor($nested, $place, $signature, $this->default_constructor_arguments($constructor, $signature));
					});
				}
				$this->complete_subobject($base, $field->short_name, $nested, $place, $heap, $arm_inline_fields);
			}
			else $this->function->store($place, 0);
			if (isset($values[$field->short_name])) {
				if ($arm_inline_fields && $field->type_def() instanceof record_type_definition) {
					$this->complete_subobject($base, $field->short_name, $field->type_def(), $place, $heap, $arm_inline_fields);
				} else $this->mark_owned_subobject($base, $field->short_name, $heap);
			}
		}
	}
}
