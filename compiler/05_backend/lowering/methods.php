<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select the prepared receiver before evaluating the written arguments.
 * Stage 3: retain each receiver and argument until direct or projected delivery completes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::SIGNATURES, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
trait Lowered_Methods
{
	/** @var array<int,scalar_place> Already evaluated receivers inside the present arm of a nullsafe chain. */
	private array $guarded_receivers = [];
	/** Present only while lowering a constructor with deferred subobjects and authored cleanup. */
	private ?scalar_place $completion_count = null;

	/** Select the receiver once and skip the full member suffix when it is absent. */
	private function with_present_receiver(ast_nullsafe_member $site, \Closure $emit): void
	{
		$operand = $site->guarded_member->receiver;
		$id = spl_object_id($operand);
		$this->begin_flow();
		$this->scoped(function () use ($operand, $id, $emit) {
			if ($operand->type_def() instanceof nullable_enum_type_definition) {
				$carrier = $this->carrier_operand($operand);
				$present = $this->function->load($this->function->field($carrier, 'present'));
				$selected = $this->function->place();
				$this->function->store($selected, $this->function->load($this->function->field($carrier, 'payload')));
			} elseif (Resolved_Value::shared_payload($operand->type_def()) !== null) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $operand);
				$present = $this->function->define(scalar_opcode::owner_present, [$selected]);
			} else Scalar_Lowering::unsupported($operand);
			$yes = $this->label('present');
			$end = $this->label('end_nullsafe');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $yes, $end);
			$this->function->instructions[] = $yes;
			$this->guarded_receivers[$id] = $selected;
			$this->scoped(fn() => $emit($selected));
			unset($this->guarded_receivers[$id]);
			$this->jump($end);
			$this->function->instructions[] = $end;
		});
	}

	/** Invoke a discarded nullsafe call only on the present branch. */
	private function discard_nullsafe_call(ast_nullsafe_member $site): void
	{
		$this->with_present_receiver($site, fn() => $this->scoped_call_statement($site->operand));
	}

	/** A shared receiver needs a lifetime covering the call; an inline receiver supplies its existing place. */
	private function inline_receiver(ast_expression $receiver): scalar_place
	{
		if (isset($this->guarded_receivers[spl_object_id($receiver)])) return $this->guarded_receivers[spl_object_id($receiver)];
		if ($receiver->access === expression_access::scoped_element) return $this->assignable_place($receiver, retain_shared: true);
		$receiver = $this->awaited_operand($receiver);
		if (self::selects_record_value($receiver) || $receiver instanceof prepared_mutation
			|| $receiver instanceof ast_collection_literal || $receiver->constructs_inline_record()
			|| ($receiver instanceof ast_call_expression && $receiver->reference_origin() === null)
			|| ($receiver instanceof ast_index_expression && $receiver->collection_call)) return $this->record_source($receiver);
		// Hold an enclosing shared owner through evaluation of all explicit arguments.
		if ($receiver instanceof ast_field_expression) return $this->record_field_place($receiver, retain_shared: true);
		return $this->reference($receiver);
	}

	/**
	 * Select the prepared receiver and keep its storage alive throughout argument evaluation.
	 * Stage 3: keep the bound receiver live until ordinary or projected arguments finish.
	 */
	#[Migrated('M09')]
	#[Action('method_call')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function method_call(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination): string|scalar_place
	{
		$target = $site->implementation();
		$method = $target instanceof generic_call_binding ? $target->generic_family->declaration() : $target;
		if ($method->parent instanceof ast_enum_declaration) {
			$receiver = $site->receiver ?? Scalar_Lowering::unsupported($site);
			$snapshot = $this->function->place();
			$selected = $this->guarded_receivers[spl_object_id($receiver)] ?? null;
			$this->function->store($snapshot, $selected === null ? $this->value($receiver) : $this->function->load($selected));
			return $this->bound_call($site, $signature, $destination, $snapshot);
		}
		$owner = $signature->parameter_types[count($signature->inputs) - 1];
		if ($owner === 'exception') {
			if ($method->has_virtual_dispatch()) Scalar_Lowering::unsupported($site);
			$source = $site->receiver ?? Scalar_Lowering::unsupported($site);
			$selected = $this->native_value_slot('exception');
			$this->function->define(scalar_opcode::error_assign, [$selected, $this->error_value($source, 'exception')]);
			return $this->bound_call($site, $signature, $destination, $selected);
		}
		if ($site->ancestor_dispatch) {
			$payload = $this->function->base_place($this->receiver ?? Scalar_Lowering::unsupported($site), $owner);
			return $this->bound_call($site, $signature, $destination, $payload);
		}
		$receiver = $site->receiver ?? Scalar_Lowering::unsupported($site);
		// A proven reference result belongs to an argument and can outlive the receiver borrow.
		$result = $signature->void || $destination !== null ? null : $this->function->place(
			$signature->return_origin === null ? $signature->output : 'ref_' . $signature->output);
		$this->scoped(function () use ($result, $destination, $site, $signature, $receiver, $owner, $method) {
			if ($site->reproject_suspended_receiver) {
				$handle = $this->owner_snapshot(builtin_drop::shared, $receiver);
				$this->function->instructions[] = new lowered_owner_require($handle);
				$arguments = $this->arguments($site, $signature, true);
				$record = $receiver->member_type()->receiver_record();
				$payload = $this->function->require_owner($handle, $this->declarations->layout($record, $this->function, true));
				$payload = $this->function->base_place($payload, $owner);
				$value = $this->emit_bound_call($site, $signature, $destination, $payload, null, $handle, $arguments);
				if ($result !== null) $this->function->store($result, $value);
				return;
			}
			$access = $site->receiver_access;
			if ($access === record_access::checked_inline) {
				$payload = $this->checked_record_payload($receiver);
			} elseif ($access === record_access::inline) {
				$payload = $this->inline_receiver($receiver);
			} else {
				$handle = $this->record_owner($access ?? Scalar_Lowering::unsupported($receiver), $receiver);
				if ($method->parent->kind === record_kind::interface_type) {
					$this->requirements?->require_at('object-identity', $site);
					$payload = $this->function->require_owner($handle, null);
					$slot = $this->function->interface_target($handle, $signature);
					$value = $this->bound_call($site, $signature, $destination, $payload, $slot, control: $handle);
					if ($result !== null) $this->function->store($result, $value);
					return;
				}
				if ($access === record_access::temporary_shared) $selected = $handle;
				$record = $receiver->member_type()->receiver_record();
				$payload = $this->function->require_owner($handle, $this->declarations->layout($record, $this->function, true));
			}
			$payload = $this->function->base_place($payload, $owner);
			$slot = $method->has_virtual_dispatch() ? $this->function->field($payload, '@method_' . $method->short_name) : null;
			$value = $this->bound_call($site, $signature, $destination, $payload, $slot, control: $selected ?? null);
			if ($result !== null) $this->function->store($result, $value instanceof scalar_place ? $value->name : $value);
		});
		if ($result === null) return '';
		$value = $this->function->load($result);
		return $signature->return_origin === null ? $value : new scalar_place($value, $signature->output);
	}

	/** Construct in private heap storage, then publish the owner after the constructor succeeds. */
	private function construct_owner(scalar_place $slot, ast_construction_expression|ast_call_expression $source, ast_function_declaration $constructor, bool $initialize): void
	{
		$type = $source->type_def()->payload;
		$layout = $this->declarations->layout($type, $this->function, true);
		$drop = $this->declarations->destructors[$type->declaration->name()] ?? null;
		if ($drop !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$this->register_owned_layout($layout);
		}
		$signature = $this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($source);
		if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		$this->scoped(function () use ($slot, $source, $type, $layout, $signature, $constructor, $drop) {
			$arguments = $this->arguments($source, $signature, true, $constructor);
			$tmp = $this->function->place($slot->type);
			$tracks_completion = $this->owner_tracks_completion($tmp);
			if ($layout->needs_owner_initialization()) {
				$this->register_owned_layout($layout);
				$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true,
					allocated_type: $this->allocated_type($type), default_layout: $layout, constructing: $tracks_completion);
			} else {
				$initial = $this->function->place($layout->name);
				$this->zero_payload($initial);
				$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true,
					$initial, $this->allocated_type($type), constructing: $tracks_completion);
			}
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($tmp->type), $tmp);
			++$this->next_guard;
			$receiver = $this->function->require_owner($tmp, $layout);
			$observed = $type->needs_construction_control();
			if ($observed && !$tracks_completion) {
				// Weak locks must fail until every base and derived initializer has returned.
				$this->scoped(function () use ($tmp, $type, $receiver, $signature, $arguments) {
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::construction, $tmp);
					++$this->next_guard;
					$this->invoke_constructor($type, $receiver, $signature, $arguments, $tmp);
				});
			} else $this->invoke_constructor($type, $receiver, $signature, $arguments, $observed ? $tmp : null);
			if ($drop !== null || $tracks_completion) $this->function->instructions[] = new lowered_owner_constructed($tmp, $drop, $this->allocated_type($type));
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $tmp, null, false);
		});
	}

	/** Supply initialized bytes to the plain payload allocator before invoking authored code. */
	private function zero_payload(scalar_place $place): void
	{
		if ($this->function->layouts[$place->type]->union_words !== 0) {
			$this->function->instructions[] = new lowered_union_init($place);
			return;
		}
		foreach ($this->function->layouts[$place->type]->fields as $name => $type) {
			$field = $this->function->field($place, $name);
			if ($type === 'method') $this->function->instructions[] = new lowered_empty_field($field);
			elseif (in_array($type, ['bool', ...lowered_layout::DIRECT_WORDS], true)) $this->function->store($field, 0);
			else $this->zero_payload($field);
		}
	}

	/** Inherited constructors operate on their declaring base; initialize descendant fields on successful return. @param list<int|string|scalar_place> $args */
	private function invoke_constructor(record_type_definition $type, scalar_place $slot, scalar_signature $signature, array $args, ?scalar_place $control = null): void
	{
		if ($type->declaration !== $type->constructor()->parent) {
			$this->invoke_constructor($type->base(), $this->function->field($slot, lowered_layout::BASE), $signature, $args, $control);
			$this->mark_owned_subobject($slot, lowered_layout::BASE);
			$this->declared_fields($slot, $type, []);
			return;
		}
		if ($signature->receiver_control_input()) $args[] = $control ?? Scalar_Lowering::unsupported($type->constructor());
		$args[] = $slot;
		$this->function->define(scalar_opcode::call, $args, $signature);
	}

	/**
	 * An implicit base or member constructor consumes the same published defaults as an explicit empty call.
	 * @return list<int|string|scalar_place>
	 */
	private function default_constructor_arguments(ast_function_declaration $constructor, scalar_signature $signature): array
	{
		$args = [];
		foreach ($constructor->parameters as $i => $parameter) {
			if ($i === $signature->variadic) {
				$type = $parameter->type_def();
				$args[] = match (true) {
					$signature->inputs[$i] === 'pack' => $this->function->define(scalar_opcode::pack, []),
					$type instanceof record_type_definition => $this->empty_collection_record($type),
					($signature->parameter_types[$i] ?? null) === 'sequence' => $this->empty_sequence_slot($type),
					($signature->parameter_types[$i] ?? null) === 'vector_string' => $this->string_vector_slot(),
					vector_storage_kind::of($type)?->native_slot() => $this->opaque_slot($type),
					default => Scalar_Lowering::unsupported($parameter),
				};
				continue;
			}
			if (!array_key_exists($i, $signature->defaults)) Scalar_Lowering::unsupported($parameter);
			$args[] = $this->default_operand($signature, $i, $parameter);
		}
		return $args;
	}

	/** Keep completion ranks in the existing member flags. Unwind in actual completion
	 * order even when branches initialize fields in different orders. */
	private function construct_members(record_type_definition $type, ?ast_base_initialization $base, \Closure $body): void
	{
		$count = $this->completion_count = $this->function->place();
		$this->function->store($count, 0);
		$members = iterator_to_array($this->completion_slots($this->receiver), false);
		$pending = $this->native_value_slot('pending');
		$rollback = $this->label('rollback');
		$done = $this->label('constructed');
		$this->protected_body($pending, $rollback, function () use ($type, $base, $body) {
			$this->constructor_entry($type, $base);
			$body();
		});
		$this->jump($done);
		$this->function->instructions[] = $rollback;
		$this->scoped(fn() => $this->rollback_members($members, $count, $rollback, $pending));
		$this->function->instructions[] = $done;
	}

	/** A child may complete before its enclosing field fails. Visit parents first so a
	 * completed subtree can disarm its descendants before any of their ranks run. */
	private function completion_slots(scalar_place $base): \Generator
	{
		foreach ($this->function->layouts[$base->type]->owned_subobjects as $field => $flag) {
			$live = $this->function->field($base, $flag);
			$this->function->store($live, 0);
			$slot = $this->function->field($base, $field);
			yield [$slot, $live, $this->function->destructors[$slot->type] ?? null];
			yield from $this->completion_slots($slot);
		}
	}

	/** @param list<array{scalar_place,scalar_place,?lowered_destructor}> $members */
	private function rollback_members(array $members, scalar_place $count, lowered_label $rollback, scalar_place $pending): void
	{
		$rank = $this->function->load($count);
		$propagate = $this->label('propagate');
		$active = $this->label('active');
		$this->function->instructions[] = new lowered_branch('eq', $rank, 0, $propagate, $active);
		$this->function->instructions[] = $active;
		foreach ($members as [$slot, $live, $drop]) {
			$release = $this->label('release_member');
			$next = $this->label('next_member');
			$this->function->instructions[] = new lowered_branch('eq', $this->function->load($live), $rank, $release, $next);
			$this->function->instructions[] = $release;
			// Disarm heap cleanup before unwinding the completed subtree at its actual rank.
			$this->function->store($live, 0);
			$this->scoped(function () use ($slot, $drop) {
				$this->arm_ordered_inline_fields($slot, true);
				if ($drop !== null) $this->arm_completed_record($drop, $slot);
			});
			$this->jump($next);
			$this->function->instructions[] = $next;
		}
		$this->function->store($count, $this->function->define(scalar_opcode::subtract, [$rank, 1]));
		$this->function->instructions[] = new lowered_branch('sgt', $rank, 1, $rollback, $propagate);
		$this->function->instructions[] = $propagate;
		$this->function->define(scalar_opcode::pending_rethrow, [$pending]);
	}

	/** Bind explicit base arguments in the child's parameter context before initializing its own fields. */
	private function constructor_entry(record_type_definition $type, ?ast_base_initialization $site): void
	{
		if (($parent = $type->base()) !== null) {
			$base = $this->function->field($this->receiver, lowered_layout::BASE);
			$constructor = $parent->constructor();
			if ($constructor === null) $this->initialize_fields($base, $parent, [], heap: true);
			else $this->scoped(function () use ($parent, $base, $constructor, $site) {
				$signature = $this->signatures[spl_object_id($constructor)];
				$args = $site === null ? $this->default_constructor_arguments($constructor, $signature) : $this->arguments($site, $signature, true, $constructor);
				if (count($args) !== count($constructor->parameters)) Scalar_Lowering::unsupported($constructor);
				$this->invoke_constructor($parent, $base, $signature, $args, $this->receiver_control);
			});
			$this->mark_owned_subobject($this->receiver, lowered_layout::BASE);
		}
		$parameters = [];
		foreach ($type->constructor()->parameters as $parameter) {
			if ($parameter instanceof ast_field_parameter) $parameters[$parameter->short_name] = $this->locals[spl_object_id($parameter)];
		}
		$this->declared_fields($this->receiver, $type, [], $parameters);
	}

}
