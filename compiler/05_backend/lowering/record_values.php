<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Start a lexical record object before constructing its owned members. */
final readonly class lowered_record_begin implements lowered_operation
{
	public function __construct(public scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** An independent field guard is needed when reservation cannot run the default. */
enum field_lifetime
{
	case reserve;
	case start;
	case copy;
	case move;
	case copy_new;
	case move_new;
	case replace;
	case finish;

	public static function guarded(string $kind): bool
	{
		return Physical_Storage::guard_offset($kind) !== 0;
	}
}

/** Native construction shares one failure contract for standalone values and guarded fields. */
final class lowered_field_lifetime implements lowered_operation
{
	public function __construct(public private(set) scalar_place $slot, public private(set) field_lifetime $operation,
		public private(set) ?scalar_place $source = null, public private(set) bool $standalone = false)
	{
	}

	/** Only acquisition operations can propagate a provider failure. */
	public function may_throw(): bool
	{
		$profile = type_registry::NATIVE_STORAGE[$this->slot->type];
		return match ($this->operation) {
			field_lifetime::start => $profile['fallible_default'],
			field_lifetime::copy, field_lifetime::copy_new => $profile['fallible_copy'],
			default => false,
		};
	}
}

/** Default construct one owning member in storage already supplied by its record. */
final readonly class lowered_member_init implements lowered_operation
{
	public function __construct(public scalar_place $slot, public ?string $element = null)
	{
	}

	public function may_throw(): bool
	{
		return type_registry::NATIVE_STORAGE[$this->slot->type]['fallible_default'] ?? false;
	}
}

/** Member-wise lifetime and copy operations for inline records with collection storage. */
trait Lowered_Record_Values
{
	/** Reuse ordinary field construction, rollback and final release for erased record values.
	 * @param array<string,lowered_layout> $layouts */
	public function record_provider(array $layouts, string $kind, bool $copy): scalar_function
	{
		$fn = $this->function = new scalar_function(new scalar_signature('provider_' . $kind, [], null, true));
		$fn->layouts = $layouts;
		$to = new scalar_place('dst', $kind);
		$this->begin_flow();
		$fn->instructions[] = new lowered_region();
		$this->begin_record_members($to, $layouts[$kind], $copy);
		if ($copy) {
			$from = new scalar_place('src', $kind);
			if ($layouts[$kind]->optional_payload !== null) {
				$target = $this->optional_record_parts($to);
				if ($target->present === null) $this->arm_optional_record($target);
				else $this->function->store($target->present, 0);
				$this->copy_optional_record($target, $this->optional_record_parts($from), fresh: true);
			} else $this->copy_record($to, $from, fresh: true);
			// Publish all live fields together. Only failure edges run their rollback actions.
			$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
			$fn->instructions[] = lowered_scope::leave;
		} else {
			$fn->instructions[] = lowered_scope::leave;
			$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
		}
		$fn->return_kind = scalar_return::absent;
		return $fn;
	}

	private function record_slot(record_type_definition $type, bool $staged_copy = false): scalar_place
	{
		return $this->record_layout_slot($this->declarations->layout($type, $this->function, true), $staged_copy);
	}

	private function record_layout_slot(lowered_layout $layout, bool $staged_copy = false): scalar_place
	{
		if ($layout->has_heap_only_subobjects()) throw new \RuntimeException("Inline record storage is unavailable for {$layout->name}'s owned subobjects");
		$slot = $this->function->place($layout->name);
		if ($layout->managed_value) $this->function->instructions[] = new lowered_record_begin($slot);
		$this->begin_record_members($slot, $layout, staged_copy: $staged_copy);
		return $slot;
	}

	/** Initialize managed member storage and register cleanup in construction order. */
	private function begin_record_members(scalar_place $slot, lowered_layout $layout, bool $initialize = true, bool $staged_copy = false): void
	{
		if ($layout->name === 'ir_bool_text' || $layout->reserved_owner !== null) return;
		foreach ($layout->fields as $field => $kind) {
			if (($nested = $this->function->layouts[$kind] ?? null)?->managed_value) {
				$member = $this->function->field($slot, $field);
				$this->begin_record_members($member, $nested, $initialize, $staged_copy);
				if ($initialize && $nested->optional_payload !== null) $this->arm_optional_record($this->optional_record_parts($member));
				continue;
			}
			if ($kind === 'sequence') {
				$member = $this->function->field($slot, $field);
				if ($initialize) $this->function->instructions[] = new lowered_member_init($member, $layout->sequence_element($field));
				$buffer = $member->buffer === null ? null : compact_buffer::provider($member->buffer);
				$child = $buffer === null ? null : ($this->function->layouts[$buffer] ?? null);
				$unpublished = $staged_copy && $buffer !== null
					&& (str_starts_with($buffer, 'forward_') || ($child?->composed_range && $child->range_source !== null));
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $member,
					unpublished_buffer: $unpublished);
				++$this->next_guard;
				continue;
			}
			$record_table = $layout->record_tables[$kind] ?? null;
			if ($record_table === null && !isset(type_registry::NATIVE_STORAGE[$kind]) && !in_array($kind, ['shared', 'weak', 'unique', 'string', 'nullable_string', 'exception', ...lowered_layout::VECTOR_MEMBERS, ...lowered_layout::APPLICATION_HASH_MEMBERS, ...lowered_layout::HASH_MEMBERS, ...array_keys(type_registry::BOXED_STORAGE)], true)) continue;
			$member = $this->function->field($slot, $field);
			if ($initialize) $this->function->instructions[] = match (true) {
				isset($layout->root_exception_fields[$field]),
				$layout->checked_result_service !== null && $field === 'error' => new lowered_empty_field($member),
				field_lifetime::guarded($kind) => new lowered_field_lifetime($member, field_lifetime::reserve),
				in_array($kind, ['shared', 'weak', 'unique'], true) => new lowered_empty_field($member),
				default => new lowered_member_init($member),
			};
			$this->function->instructions[] = $record_table === null ? lowered_cleanup_local::owned_storage($member)
				: new lowered_cleanup_local($record_table->kind, $member);
			++$this->next_guard;
		}
	}

	/** The RHS is a private snapshot. Commit by transfer where the binding proves it cannot throw. */
	private function commit_field(scalar_place $destination, scalar_place $value, field_lifetime $transfer = field_lifetime::move): void
	{
		if (field_lifetime::guarded($destination->type)) {
			$this->function->instructions[] = new lowered_field_lifetime($destination, $transfer, $value);
			return;
		}
		$owned = isset(type_registry::NATIVE_STORAGE[$value->type]) || in_array($value->type, lowered_layout::VECTOR_MEMBERS, true);
		$operation = $owned ? scalar_opcode::collection_move_replace : scalar_opcode::collection_assign;
		$this->function->define($operation, [$destination, $value]);
	}

	/** Complete all throwing member copies before touching an existing destination. */
	private function stage_record(scalar_place $source): scalar_place
	{
		$stage = $this->record_layout_slot($this->function->layouts[$source->type], staged_copy: true);
		$this->copy_record($stage, $source, fresh: true);
		return $stage;
	}

	private function replace_record(scalar_place $target, scalar_place $source): void
	{
		$this->copy_record($target, $this->stage_record($source), move_strings: true, transfer_members: true);
	}

	/** Populate initialized storage and record completed subobjects when constructing a heap payload. */
	private function copy_record(scalar_place $target, scalar_place $source, bool $move_strings = false,
		?string $move_sequence = null, bool $transfer_members = false, bool $heap = false, bool $arm_inline_fields = false, bool $fresh = false): void
	{
		if ($this->function->layouts[$target->type]->union_words !== 0) {
			$this->function->store($target, $this->function->load($source));
			return;
		}
		$layout = $this->function->layouts[$target->type];
		if ($layout->active_cases && $layout->managed_value) {
			$this->copy_alternative($layout, $target, $source, $move_strings, $transfer_members, $fresh);
			return;
		}
		$authored = $arm_inline_fields ? $this->inline_authored_fields($layout) : [];
		foreach ($layout->fields as $field => $kind) {
			if ($field === $move_sequence || str_starts_with($field, lowered_layout::COMPLETE)) continue;
			$to = $this->function->field($target, $field);
			$from = $this->function->field($source, $field);
			if ($arm_inline_fields) $this->arm_inline_member_reset($target, $field);
			$this->copy_field($layout, $field, $to, $from, $move_strings, $transfer_members, $heap, $arm_inline_fields, $fresh);
			if ($heap) $this->mark_owned_subobject($target, $field);
			if (isset($authored[$field])) $this->arm_completed_record($this->declarations->destructors[$authored[$field]], $to);
		}
		// Commit the nonthrowing transfer only after every potentially throwing copy succeeded.
		if ($move_sequence !== null) {
			$element = $this->function->layouts[$target->type]->sequence_element($move_sequence);
			$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $element,
				$this->function->field($target, $move_sequence), $this->function->field($source, $move_sequence));
		}
	}

	/** Ranges construct only active positions. Never project an inactive source
	 * member, even while copying from a range into a fully initialized local.
	 */
	private function copy_alternative(lowered_layout $layout, scalar_place $target, scalar_place $source,
		bool $move_strings, bool $transfer_members, bool $fresh): void
	{
		$this->begin_flow();
		$tag = $this->function->load($this->function->field($source, 'case_tag'));
		foreach ($layout->active_cases as $field => $cases) {
			$active = $this->label('active');
			$done = $this->label('copied');
			foreach ($cases as $case) {
				$next = $this->label('next');
				$this->function->instructions[] = new lowered_branch('eq', $tag, $case, $active, $next);
				$this->function->instructions[] = $next;
			}
			// A local owns a complete shell. Retire a previous case when replacing it.
			if (!$fresh && ($reset = inline_member_reset::tryFrom($layout->fields[$field])) !== null) {
				$this->scoped(fn() => $this->reset_inline_member($target, $field, $reset));
			}
			$this->jump($done);
			$this->function->instructions[] = $active;
			$this->scoped(function () use ($layout, $field, $target, $source, $move_strings, $transfer_members) {
				$this->copy_field($layout, $field, $this->function->field($target, $field),
					$this->function->field($source, $field), $move_strings, $transfer_members);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
		}
		$this->function->store($this->function->field($target, 'case_tag'), $tag);
	}

	/** Copy into an initialized field using its published storage and element contract. */
	private function copy_field(lowered_layout $layout, string $field, scalar_place $to, scalar_place $from,
		bool $move_strings = false, bool $transfer_members = false, bool $heap = false, bool $arm_inline_fields = false, bool $fresh = false): void
	{
		$kind = $to->type;
		if (field_lifetime::guarded($kind)) {
			$this->function->instructions[] = new lowered_field_lifetime($to, $transfer_members
				? ($fresh ? field_lifetime::move_new : field_lifetime::move)
				: ($fresh ? field_lifetime::copy_new : field_lifetime::copy), $from);
			return;
		}
		if (in_array($kind, ['shared', 'weak'], true)) $this->function->instructions[] = new lowered_owner_write($to, $transfer_members ? owner_opcode::take : owner_opcode::retain, $from, null, false);
		elseif (isset(type_registry::BOXED_STORAGE[$kind])) $this->function->define(scalar_opcode::box_assign, [$to, $from]);
		elseif ($kind === 'exception') $this->function->define(scalar_opcode::error_assign, [$to, $from]);
		elseif ($kind === 'sequence') $this->function->instructions[] = new lowered_sequence_assignment($transfer_members ? sequence_assignment::move : sequence_assignment::copy, $layout->sequence_element($field), $to, $from);
		elseif ($kind === 'string') $this->function->instructions[] = new lowered_string_transfer($move_strings ? string_transfer::move : string_transfer::replace, $to, $from);
		elseif ($transfer_members && ($kind === 'nullable_string' || isset(type_registry::NATIVE_STORAGE[$kind]) || in_array($kind, lowered_layout::VECTOR_MEMBERS, true))) $this->function->define(scalar_opcode::collection_move_replace, [$to, $from]);
		elseif ($kind === 'nullable_string') $this->function->instructions[] = new lowered_nullable_string_write($to, $from);
		elseif (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$kind])) $this->function->define(scalar_opcode::error_assign, [$to, $from]);
		elseif (isset(lowered_layout::NATIVE_FIELDS[$kind]) || isset($this->function->record_tables[$kind]) || in_array($kind, [...lowered_layout::VECTOR_MEMBERS, ...lowered_layout::APPLICATION_HASH_MEMBERS, ...lowered_layout::HASH_MEMBERS], true)) $this->function->define(scalar_opcode::collection_assign, [$to, $from]);
		elseif (($this->function->layouts[$kind] ?? null)?->optional_payload !== null) {
			$this->copy_optional_record($this->optional_record_parts($to), $this->optional_record_parts($from), $move_strings);
		}
		elseif (($this->function->layouts[$kind] ?? null)?->managed_value) $this->copy_record($to, $from, $move_strings,
			transfer_members: $transfer_members, heap: $heap, arm_inline_fields: $arm_inline_fields, fresh: $fresh);
		else $this->function->store($to, $this->function->load($from));
	}

	/** A successful factory produces an independent owner in caller storage. */
	private static function fresh_collection_result(ast_expression $source): bool
	{
		if (!$source instanceof ast_call_expression || !$source->has_direct_signature() || $source->reference_origin() !== null) return false;
		$target = $source->implementation();
		return $target instanceof generic_call_binding && isset($target->shared_plan?->record->providers['init']);
	}

	/** Resolve the RHS before a deferred field selection. Transfer only an owned source. */
	private function assign_record(ast_assignment_statement|ast_field_assignment $write, scalar_place|\Closure $destination): void
	{
		$consume = $write->replacement === replacement_mode::consume;
		$type = $write->value->type_def();
		if (!$consume && $write instanceof ast_assignment_statement && $destination instanceof scalar_place
			&& $type instanceof record_type_definition && ($stage = $this->construct_vector_record_copy($type, $write->value)) !== null) {
			// The snapshot owns copied members, but the only authored lifetime is the destination's.
			$this->copy_record($destination, $stage, move_strings: true, transfer_members: true);
			return;
		}
		$value = $consume ? $this->reference($write->value->operand) : $this->record_source($write->value);
		$consume = $consume || self::fresh_collection_result($write->value)
			|| ($write->value instanceof ast_call_expression && $write->value->runtime_binding()?->symbol === 'entry.arguments');
		if (!$consume && $this->function->layouts[$value->type]->has_fallible_copy($this->function->layouts)) {
			$value = $this->stage_record($value);
			$consume = true;
		}
		$slot = $destination instanceof scalar_place ? $destination : $destination();
		$this->copy_record($slot, $value, move_strings: $consume, transfer_members: $consume);
	}

	/** Both managed and cooperative record producers write to designated storage. */
	private function constructs_record_result(ast_call_expression $source): bool
	{
		return Lowered_Declarations::managed_record($source->type_def()) || $this->stages_record_result($source);
	}

	/** Read the prepared direct task result convention. */
	private function stages_record_result(ast_call_expression $source): bool
	{
		$callee = $source->has_direct_signature() ? $source->implementation() : null;
		return $callee instanceof ast_function_declaration && $callee->is_async
			&& ($this->published_direct_signature($source)?->staged_task_record ?? false);
	}

	/** Materialize a prvalue in the destination and copy a selected lvalue. */
	private function initialize_record_value(scalar_place $slot, ast_expression $source, bool $fresh = false): void
	{
		if ($source instanceof ast_new_expression) $source = $source->archive_factory ?? $source;
		if ($source instanceof ast_throw_expression) {
			$this->write_selected_value($slot, $source);
			return;
		}
		if (($moved = self::moved_source($source)) !== null) {
			$this->copy_record($slot, $this->reference($moved), move_strings: true, transfer_members: true, fresh: $fresh);
			return;
		}
		$source = $this->awaited_operand($source);
		if ($lookup = prepared_map_lookup::immediate_for($source)) {
			$this->map_read($lookup, $slot, fallback: fn() => $this->initialize_record_value($slot, $source->right, $fresh));
			return;
		}
		if ($this->initialize_from_optional_record($slot, $source)) return;
		if ($fresh && $slot->aggregate === null && !$slot->global && $this->requirements?->provides('composed-elements')
			&& $source instanceof ast_call_expression && $source->has_direct_signature()
			&& $source->implementation() instanceof generic_call_binding && !$source->implementation()->receiver
			&& $this->function->layouts[$slot->type]->subobject_drops
			&& ($signature = $this->published_direct_signature($source))?->shared && $signature->managed_output
			&& $signature->output === $slot->type) {
			$signature = clone $signature;
			$signature->construct_into($slot);
			$this->bound_call($source, $signature, $slot);
			return;
		}
		if (($source instanceof ast_call_expression || $source instanceof ast_name_expression) && $source->payload_case !== null) {
			$this->payload_enum_value($source->payload_case, $source instanceof ast_call_expression ? $source : null, $slot);
			return;
		}
		if ($source instanceof ast_ternary_expression || $source instanceof ast_match_expression) {
			$this->write_conditional($source, function ($arm, $conversion) use ($slot, $fresh) {
				if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($arm);
				$this->initialize_record_value($slot, $arm, $fresh);
			});
		} elseif ($source instanceof ast_call_expression && ($source->runtime_binding() instanceof record_decode_function || $source->mt_operation === 'mt_join'
			|| ($source->has_direct_signature() && ($source instanceof ast_collection_call || $source->runtime_binding() instanceof Collection_IO || $source->runtime_binding() instanceof prepared_collection_scan
				|| $source->implementation() instanceof library_function
				|| self::fresh_collection_result($source)
				|| ($source->implementation() instanceof ast_function_declaration && !$source->implementation()->returns_reference))))) {
			if ($this->constructs_record_result($source)) $this->call($source, $slot);
			else $this->function->store($slot, $this->call($source));
		} elseif ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof hash_type_definition) $this->hash_read_into($source, $slot);
		elseif ($source->constructs_inline_record() || (($source instanceof ast_collection_expression || $source instanceof ast_keyed_collection_expression) && $source->record_call !== null)) $this->initialize_record($slot, $source);
		else $this->copy_record($slot, $this->record_source($source), fresh: $fresh);
	}

	/** Default-initialize the storage of a published list or map, including its managed fields. */
	private function empty_collection_record(record_type_definition $type): scalar_place
	{
		$slot = $this->record_slot($type);
		$this->initialize_fields($slot, $type, []);
		$this->complete_record($type, $slot);
		return $slot;
	}

	/** A by-value argument or capture owns its snapshot before evaluating later operands. */
	private function snapshot_record(record_type_definition $type, ast_expression $source, bool $staged_copy = false): scalar_place
	{
		$slot = $this->record_slot($type, $staged_copy);
		if ($source->constructs_inline_record()) $this->initialize_record($slot, $source);
		else $this->scoped(fn() => $this->initialize_record_value($slot, $source, fresh: true));
		$this->complete_record($type, $slot, $source->constructs_inline_record());
		return $slot;
	}

	/** Selection yields an owned value even when an arm names an existing place. */
	private static function selects_record_value(ast_expression $source): bool
	{
		return prepared_map_lookup::immediate_for($source) !== null || $source instanceof ast_ternary_expression || $source instanceof ast_match_expression
			|| ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce
				&& $source->left->type_def() instanceof nullable_record_type_definition);
	}

	/** Optional entries use the carrier's guarded destination even for a trivial payload. */
	private static function plain_record_lookup(ast_expression $source): bool
	{
		return $source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce
			&& $source->left instanceof ast_index_expression && $source->left->coalescing_lookup !== null
			&& !$source->left->type_def() instanceof nullable_record_type_definition
			&& self::record_hash($source->left->receiver->type_def()) !== null;
	}

	/** The caller owns a direct call's result storage even if argument evaluation unwinds. */
	private function record_source(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_new_expression) $source = $source->archive_factory ?? $source;
		$source = $this->awaited_operand($source);
		if (self::plain_record_lookup($source)) {
			$slot = $this->record_slot($source->type_def());
			$this->coalesce_hash_record($slot, $source);
			return $slot;
		}
		if ($source instanceof ast_name_expression && $source->payload_case !== null) return $this->payload_enum_value($source->payload_case, null);
		if ($source instanceof ast_name_expression || $source instanceof ast_field_expression || $source instanceof ast_this_expression
			|| ($source instanceof ast_call_expression && $source->reference_origin() !== null)
			|| ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof vector_type_definition)) return $this->reference($source);
		$type = $source->type_def();
		if (self::selects_record_value($source)) return $this->snapshot_record($type, $source);
		$slot = $type->declaration->is_restricted_union || ($type->declaration instanceof ast_payload_enum_declaration && !Lowered_Declarations::managed_record($type))
			? $this->function->place($this->declarations->layout($type, $this->function)->name)
			: $this->record_slot($type);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof hash_type_definition) $this->hash_read_into($source, $slot);
		elseif ($source instanceof ast_cast_expression && $source->conversion() === value_conversion::identity
			&& $source->operand->checked_result?->payload_type === $type
			&& ($type->declaration->archive_opaque || $source->checked_inline_result)) {
			$this->scoped(fn() => $this->copy_record($slot, $this->checked_record_payload($source->operand), fresh: true));
		}
		elseif ($source instanceof ast_call_expression) {
			$this->scoped(function () use ($source, $slot) {
				if ($this->constructs_record_result($source)) $this->call($source, $slot);
				else $this->function->store($slot, $this->call($source));
			});
		}
		elseif ($source->constructs_inline_record()) $this->initialize_record($slot, $source);
		elseif (($source instanceof ast_collection_expression || $source instanceof ast_keyed_collection_expression)
			&& $source->record_call !== null && (!$this->function->layouts[$slot->type]->subobject_drops
				|| $this->ordered_inline_cleanup($slot))) $this->initialize_record($slot, $source);
		else Scalar_Lowering::unsupported($source);
		$this->complete_record($source->type_def(), $slot, $source->constructs_inline_record());
		return $slot;
	}

	/** A trivial stored record is copied out of the selected slot before evaluating the fallback. */
	private function coalesce_hash_record(scalar_place $slot, ast_binary_expression $source): void
	{
		$type = $source->type_def();
		if (Lowered_Declarations::managed_record($type) || $type->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($source);
		$this->begin_flow();
		$this->scoped(function () use ($slot, $source) {
			$present = $this->probe_application_hash($source->left, $slot);
			$fallback = $this->label('absent');
			$done = $this->label('selected');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $fallback);
			$this->function->instructions[] = $fallback;
			$this->scoped(function () use ($slot, $source) {
				$this->initialize_record_value($slot, $source->right);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
		});
	}

	/** Default construction arms each subobject as it completes. Copies acquire their guards here. */
	private function complete_record(record_type_definition $type, scalar_place $slot, bool $fields_armed = false): void
	{
		if (!$fields_armed || $type->constructor() !== null) $this->arm_copied_fields($slot);
		$this->arm_record_destructor($type, $slot);
	}

	/** Arm authored destruction only after construction or copying succeeds. */
	private function arm_record_destructor(record_type_definition $type, scalar_place $slot): void
	{
		$drop = $this->declarations->destructors[$type->declaration->name()] ?? null;
		if ($drop === null) return;
		$this->function->destructors[$drop->record] = $drop;
		$this->arm_completed_record($drop, $slot);
	}

	private function arm_completed_record(lowered_destructor $drop, scalar_place $slot): void
	{
		$aggregate = $slot->aggregate;
		$finish = $aggregate !== null && !$this->ordered_inline_cleanup($slot)
			&& isset($this->function->layouts[$aggregate->type]->completed_members[$slot->type]);
		$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, $finish);
		++$this->next_guard;
	}

	private function ordered_inline_cleanup(scalar_place $slot): bool
	{
		return $this->function->layouts[($slot->aggregate ?? $slot)->type]->ordered_inline_cleanup ?? false;
	}

	/** Clear each native resource at its lexical position, before earlier siblings drop. */
	private function arm_inline_member_reset(scalar_place $slot, string $field): void
	{
		$layout = $this->function->layouts[$slot->type];
		if (($reset = inline_member_reset::for_storage($layout->fields[$field], $layout->sequence_elements[$field] ?? null)) === null) return;
		$this->function->instructions[] = new lowered_cleanup_local($reset, $this->function->field($slot, $field));
		++$this->next_guard;
	}

	/** Project authored subobjects in completion order. Each consumer owns activation and transfer. */
	private function completed_subobjects(scalar_place $slot): \Generator
	{
		foreach ($this->function->layouts[$slot->type]->subobject_drops as $step) {
			$member = $slot;
			foreach ($step->path as $field) $member = $this->function->field($member, $field);
			yield [$member, $this->declarations->destructors[$step->record]];
		}
	}

	/** Install guards for a completed memberwise snapshot in declaration order. */
	private function arm_ordered_inline_fields(scalar_place $slot, bool $rollback = false): void
	{
		$layout = $this->function->layouts[$slot->type];
		$authored = $this->inline_authored_fields($layout);
		foreach ($layout->fields as $field => $kind) {
			$this->arm_inline_member_reset($slot, $field);
			$nested = $this->function->layouts[$kind] ?? null;
			if (!$nested?->managed_value && !isset($authored[$field])) continue;
			$member = $this->function->field($slot, $field);
			if ($rollback && isset($layout->owned_subobjects[$field])) {
				$this->function->store($this->function->field($slot, $layout->owned_subobjects[$field]), 0);
			}
			if ($nested?->managed_value) $this->arm_ordered_inline_fields($member, $rollback);
			if (isset($authored[$field])) $this->arm_completed_record($this->declarations->destructors[$authored[$field]], $member);
		}
	}

	/** @return array<string,string> Authored cleanup attached directly to each field. */
	private function inline_authored_fields(lowered_layout $layout): array
	{
		$authored = [];
		foreach ($layout->subobject_drops as $step) if (count($step->path) === 1) $authored[$step->path[0]] = $step->record;
		return $authored;
	}

	private function reset_inline_member(scalar_place $target, string $field, inline_member_reset $reset): void
	{
		$member = $this->function->field($target, $field);
		$this->function->instructions[] = new lowered_record_reset(new lowered_cleanup_local($reset, $member));
	}
}
