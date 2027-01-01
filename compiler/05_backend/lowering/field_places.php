<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Address a member of an erased owner using a fixed offset or the applied field projection. */
final class lowered_owner_member implements lowered_operation
{
	public function __construct(public private(set) scalar_place $owner, public private(set) int|string $offset,
		public private(set) scalar_place $address, public private(set) ?string $read_descriptor = null)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Independent field addresses in otherwise ordinary functions and lexical scopes. */
trait Lowered_Field_Places
{
	/** @var array<int|string,array<string,scalar_place>> */
	private array $field_places = [];
	/** @var array<string,physical_projection> Ordered signature of this body, including parameter overrides. */
	private array $body_projections = [];
	private ?record_projection $lexical_storage = null;
	private ?type_definition $lexical_result = null;
	/** @var array<int|string,type_definition> Canonical parameters and their nested positions. */
	private array $binders = [];
	/** @var array<string,ast_function_declaration> Current publication, independent of cached call syntax. */
	private array $shared_owners = [];

	/** Attach the private signature to ordinary local and field bindings. */
	private function bind_places(ast_function_declaration $fn, record_projection $projection): void
	{
		$inputs = $this->function->signature->inputs;
		if (count($inputs) !== count($projection->places)) throw new \LogicException('Projected signature and place counts disagree');
		foreach ($projection->places as $i => [$source, $field]) {
			if (($inputs[$i] ?? null) !== 'view' || (is_int($source) && !isset($fn->parameters[$source])))
				throw new \LogicException('Invalid projected input binding');
			$id = is_int($source) ? spl_object_id($fn->parameters[$source]) : $source;
			$fixed = $projection->fixed_references[$i] ?? null;
			if ($fixed === 'ordinary' && $fn->parameters[$source]->type_def() instanceof nullable_record_type_definition) {
				$this->bind_optional_record_parameter($fn->parameters[$source], $i);
				continue;
			}
			$storage = match ($fixed) {
				null => 'element',
				'text' => 'string',
				'ordinary' => $this->ordinary_input_storage($fn->parameters[$source]->type_def()),
				'closed' => $this->closed_collection_storage($fn->parameters[$source]),
				default => 'i64',
			};
			$place = new scalar_place("p$i", $storage);
			if ($field === null) $this->locals[$id] = $place;
			else $this->field_places[$id][$field] = $place;
		}
	}

	/** Reuse the addressable local layout on both sides of the projected call. */
	private function ordinary_input_storage(type_definition $type): string
	{
		if ($type instanceof callback_type_definition) return 'callback';
		if ($layout = $this->carrier_name($type)) {
			$this->carrier_layout($layout);
			return $layout;
		}
		return Lowered_Declarations::retained_owner($type)?->value ?? Lowered_Declarations::addressable_word($type) ?? Lowered_Declarations::scalar_storage($type)
			?? $this->declarations->layout($type, $this->function, true)->name;
	}

	/** Preserve an exact borrow or construct an independent caller-owned value before later operands. */
	private function ordinary_input_place(type_definition $type, passing_mode $mode, ast_expression $value, int $conversion /** uint16 */): scalar_place
	{
		if ($type instanceof callback_type_definition) return $this->callback_operand($value, Lowered_Callables::signature($type, $value));
		if ($type instanceof nullable_record_type_definition) {
			return $mode === passing_mode::value
				? $this->optional_record_argument($type, $value, $conversion)
				: $this->optional_record_operand($value)->storage;
		}
		if ($mode !== passing_mode::value && $value->access->can_borrow(true)) return $this->reference($value);
		if ($mode === passing_mode::reference) Scalar_Lowering::unsupported($value);
		if ($owner = Lowered_Declarations::retained_owner($type)) return $this->owner_snapshot($owner, $value, $conversion);
		if (Resolved_Value::record_layout($type) === $type) {
			// A plain value becomes a parameter only on entry. Its callee arms authored destruction.
			if ($mode !== passing_mode::value || Lowered_Declarations::managed_record($type)) return $this->snapshot_record($type, $value);
			$place = $this->record_slot($type);
			$this->initialize_record_value($place, $value, fresh: true);
			return $place;
		}
		$place = $this->function->place($this->ordinary_input_storage($type));
		if (lowered_layout::direct_carrier($place->type)) $this->write_direct_carrier($place, $value, $conversion);
		else $this->function->store($place, $this->word_operand($type, $value, $conversion));
		return $place;
	}

	/** Materialize an omitted closed input after all written operands in declaration order. */
	private function projected_default(ast_parameter_declaration $input, record_projection $projection, int $slot /** uint32 */): scalar_place
	{
		$default = $input->effective_default() ?? throw new \LogicException('Missing projected parameter default');
		return $projection->ordinary_input($slot)
			? $this->ordinary_input_place($input->type_def(), $input->mode, $default, $input->default_conversion())
			: $this->physical_input($input->type_def(), $default, $input->default_conversion());
	}

	/** A closed collection lends its ordinary owner and keeps the caller's lifetime. */
	private function closed_collection_storage(ast_parameter_declaration $input): string
	{
		$type = $input->type_def();
		if (native_index_layout::of($type) === native_index_layout::dense) {
			$kind = self::vector_parameter($type, $input->mode, false);
			if ($kind === vector_storage_kind::sequence) $this->sequence_type($type);
			return $kind?->value ?? Scalar_Lowering::unsupported($input);
		}
		if (Resolved_Value::record_layout($type) === $type) return $this->declarations->layout($type, $this->function, true)->name;
		return Lowered_Declarations::collection_borrow($type, $input->mode)[0]
			?? lowered_record_table::from($type)?->name ?? Scalar_Lowering::unsupported($input);
	}

	/** Match the prepared position and operation. Multiple writable parameters can share a value binder. */
	private function projection_name(type_definition $type, generic_projection $kind): ?string
	{
		$slot = Physical_Storage::binding_position($type, $this->binders);
		return $slot === null ? null : physical_projection::name_in($this->body_projections, $slot, $kind);
	}

	private function descriptor_for(type_definition $type): string
	{
		return $this->projection_name($type, generic_projection::element)
			?? $this->projection_name($type, generic_projection::storage)
			?? throw new \LogicException("Unbound descriptor $type->name");
	}

	private function equality_for(type_definition $type): string
	{
		return $this->projection_name($type, generic_projection::equality)
			?? throw new \LogicException("Unbound equality $type->name");
	}

	/** Arm the private owner before any of its prepared initializer calls can fail. */
	private function fresh_owner(type_definition $type, ?ast_expression $initializer): scalar_place
	{
		$slot = $this->function->place('element');
		$d = $this->descriptor_for($type);
		$this->function->forwarded_storage[$slot->name] = $d;
		if ($initializer?->projection === projected_delivery::owner || $initializer?->projection === projected_delivery::local_owner) $this->element_construct($slot, $initializer, $type);
		else $this->function->instructions[] = new lowered_owner_construct($slot, owner: $type);
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $slot);
		++$this->next_guard;
		if ($initializer instanceof ast_collection_literal && $initializer->record_call?->initializers) {
			$fields = $this->owner_fields($type, $slot);
			foreach ($initializer->record_call->initializers as $call) {
				$this->scoped(fn() => $this->forward_places($call, [], null, $fields));
			}
		}
		return $slot;
	}

	/** Borrow fields from a live canonical owner. The enclosing scope owns its cleanup.
	 * @return array<string,scalar_place> */
	private function owner_fields(type_definition $type, scalar_place $owner): array
	{
		$fields = [];
		$offsets = Physical_Storage::owner_offsets($type) ?? throw new \LogicException('Unqualified owner projection');
		foreach ($offsets as $name => $offset) {
			$address = $fields[$name] = $this->function->temporary_place('element');
			$this->function->instructions[] = new lowered_owner_member($owner, $offset, $address);
		}
		return $fields;
	}

	/** Address the members of an already selected contiguous row. @return array<string,scalar_place> */
	private function row_fields(scalar_place $row, record_type_definition $type): array
	{
		$record = $this->function->signature->shared?->record ?? $this->lexical_storage;
		$slot = Physical_Storage::binding_position($type, $this->binders);
		$fields = [];
		foreach ($type->declaration->fields as $name => $field) {
			$member = $this->member_input($record->member_provider($slot, $name));
			$address = $fields[$name] = $this->function->temporary_place('element');
			$this->function->instructions[] = new lowered_owner_member($row, $member, $address, $this->descriptor_for($field->type_def()));
		}
		return $fields;
	}

	/** @return array<string,scalar_place> */
	private function field_source(ast_expression $base): array
	{
		if ($payload = operation_requirements::projected_payload($base->checked_result ?? $base->type_def()))
			return $this->owner_fields($payload, $this->checked_record_payload($base));
		$local = $base instanceof ast_name_expression ? $base->local_binding() : null;
		$row = $local instanceof ast_local_declaration ? ($this->locals[spl_object_id($local)] ?? null) : null;
		if ($base->projection === projected_delivery::whole_row) $row = $this->element_acquire($base);
		if ($row && $row->type === 'element' && !Collection_Roles::mask($base->type_def()))
			return $this->row_fields($row, $base->type_def());
		if (($base instanceof ast_index_expression && $base->collection_call)
			|| ($base instanceof ast_call_expression && Collection_Roles::mask($base->type_def())))
			return $this->owner_fields($base->type_def(), $this->element_acquire($base));
		if ($base instanceof ast_call_expression || isset($base->record_call)) return $this->acquire_fields($base);
		if ($base instanceof ast_field_expression) {
			$fields = [];
			$prefix = $base->field . '/';
			$parent = $this->field_source($base->receiver);
			if (isset($parent[$base->field]) && Physical_Storage::owner_offsets($base->type_def()))
				return $this->owner_fields($base->type_def(), $parent[$base->field]);
			foreach ($parent as $name => $place) {
				if (str_starts_with($name, $prefix)) $fields[substr($name, strlen($prefix))] = $place;
			}
			return $fields;
		}
		return $this->field_places[$base instanceof ast_this_expression ? 'this' : spl_object_id($base->local_binding())] ?? [];
	}

	/** Lexical entries give forwarded member offsets their own physical input names. */
	private function member_input(string $provider): string
	{
		if (!$this->lexical_storage) return $provider;
		$reference = $this->lexical_storage->providers[$provider];
		return array_search($reference, $this->body_projections, true) ?: throw new \LogicException('Unbound lexical member');
	}

	/** Form a field address only after the row has been selected or copied. */
	private function projected_member_place(ast_field_expression $field, bool $write = false, ?string &$member = null): scalar_place
	{
		$base = $field->receiver;
		if ($base instanceof ast_index_expression) {
			$source = $base->receiver;
			$type = $source->type_def();
			if (native_index_layout::of($type) === native_index_layout::dense) {
				$row = $this->function->temporary_place('element');
				$this->function->instructions[] = new collection_leaf('slot', $this->reference($source), $this->value($base->index),
					slot: $row, stride: $this->slot_stride($base->type_def()));
			} elseif (Collection_Roles::mask($type) & Generic_Capabilities::POSITIONAL) {
				$row = $this->projected_slot(null, $source, $this->value($base->index), 'buffer_list');
			} elseif ($write && $base->position_probe) {
				$position = $this->function->place();
				$this->scoped(function () use ($base, $position) {
					$key = $this->element_acquire($base->index, forwarding: true);
					$this->forward_places($base->position_probe, [], $position, saved: [$key]);
				});
				$index = $this->function->define(scalar_opcode::add, [$this->function->load($position), -1]);
				$row = $this->projected_slot(null, $source, $index, 'buffer_map');
			} elseif ($write) {
				$row = $this->function->temporary_place('element');
				$this->function->instructions[] = new collection_leaf('checked_slot', $this->reference($source),
					key: $this->table_key($base->index), slot: $row, policy: $this->table_policy($source));
			} else $row = $this->element_acquire($base);
		} else {
			$row = $base instanceof ast_name_expression && ($local = $base->local_binding()) ? ($this->locals[spl_object_id($local)] ?? null) : null;
			if (!$row) {
				$fields = $this->field_source($base);
				if (isset($fields[$field->field])) return $fields[$field->field];
				$row = $this->reference($base);
			}
		}
		// The row offset varies with substitution. Closed leaves keep their ordinary access width.
		$type = $field->type_def();
		$storage = $type->signed_word_scalar() ? 'i64' : (Lowered_Declarations::owned_text_storage($type) ?? 'element');
		$address = $this->function->temporary_place($storage);
		$slot = Physical_Storage::binding_position($base->type_def(), $this->binders);
		$member = $this->member_input(($this->function->signature->shared?->record ?? $this->lexical_storage)->member_provider($slot, $field->field));
		$this->function->instructions[] = new lowered_owner_member($row, $member, $address, $write ? null : $this->descriptor_for($field->type_def()));
		return $address;
	}

	/** Preparation proved that the RHS preserves the selected inline slot.
	 * @param list<ast_assignment_statement> $steps */
	private function projected_member_store(ast_field_assignment $write, ?scalar_place $result = null,
		array $steps /** list<ast_assignment_statement> */ = []): void
	{
		$target = $this->projected_member_place($write->target, true, $member);
		$type = $write->target->type_def();
		$descriptor = $this->element_descriptor($type);
		$this->commit_element_steps([$write, ...$steps], $type, $result, function (scalar_place $slot) use ($target, $descriptor, $member) {
			$this->function->instructions[] = lowered_element::transfer(physical_operation::replace, $target, $slot, $descriptor, destination_parameter: $member === null, member: $member);
		});
	}

	/** Construct an inactive destination once from the prepared source operation. */
	private function construct_leaf(scalar_place $to, ast_expression $value, ?type_definition $target = null): void
	{
		$target ??= $value->type_def();
		if (($value instanceof ast_index_expression || $value instanceof ast_call_expression) && $value->collection_call)
			$value = $value->collection_call;
		$integer = $this->integer_element($target);
		if ($integer && $value->type_def() !== $target) {
			$this->checked_element($to, $value, $target);
			return;
		}
		if ($value instanceof ast_index_expression) {
			$this->collection_access($value, $to);
			return;
		}
		$address = true;
		if ($value instanceof ast_call_expression) {
			if ($this->forwards_call($value)) {
				$this->scoped(fn() => $this->forward_places($value, [], $to));
				return;
			}
			$from = $this->physical_input($target, $value, value_conversion::identity);
		} elseif ($value instanceof ast_string_expression) $from = $this->materialize_string($value, value_conversion::identity);
		elseif (!$value instanceof ast_field_expression && !$value instanceof ast_name_expression
			&& ($integer || Physical_Storage::direct_field_word($value->type_def()))) {
			if ($integer) {
				$this->checked_element($to, $value, $target);
				return;
			}
			$from = $this->function->place();
			$this->function->store($from, $this->value($value));
		} else {
			$from = $this->reference($value);
			$address = in_array($from->type, ['i64', 'string'], true);
		}
		$descriptor = $this->descriptor_for($value->type_def());
		if ($value instanceof ast_field_expression && $value->type_def() instanceof generic_parameter_type) {
			$descriptor = $this->projection_name($value->type_def(), generic_projection::delivery) ?? $descriptor;
		}
		$this->function->instructions[] = lowered_element::transfer(physical_operation::acquire, $to, $from, $descriptor, address_of_source: $address);
	}

	/** Start the copied field lifetime and register its cleanup after success. */
	private function copy_leaf(scalar_place $from, type_definition $type): scalar_place
	{
		$to = $this->function->place('element');
		$d = $this->descriptor_for($type);
		$this->function->forwarded_storage[$to->name] = $d;
		$this->function->instructions[] = lowered_element::transfer(physical_operation::acquire, $to, $from, $d);
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $to);
		++$this->next_guard;
		$this->function->allow_scratch_reuse($to);
		return $to;
	}

	/** Acquire in written order and bind each successful acquisition to its canonical field. @return array<string,scalar_place> */
	private function acquire_fields(ast_expression $source, bool $scoped_result = false): array
	{
		if ($source->projection === projected_delivery::whole_row) return $this->field_source($source);
		$fields = $source->type_def()->declaration->fields;
		$result = [];
		if ($source instanceof ast_selection_expression || $source instanceof ast_call_expression) {
			foreach ($fields as $name => $field) $result[$name] = $this->function->place('element');
			$this->scoped(fn() => $this->deliver_fields($source, $result));
			foreach ($fields as $name => $field) {
				$d = $this->descriptor_for($field->type_def());
				$this->function->forwarded_storage[$result[$name]->name] = $d;
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $result[$name]);
				++$this->next_guard;
			}
		} elseif ($call = $source->record_call ?? null) {
			$names = array_keys($fields);
			foreach ($call->named->slots as $i => $position) {
				$name = $names[$position];
				$arg = $call->arguments[$i] ?? $fields[$name]->initializer;
				// A member copied into another struct field keeps the field's own absence policy.
				$slot = $arg instanceof ast_field_expression
					? $this->copy_leaf($this->reference($arg), $arg->type_def()) : $this->element_acquire($arg);
				$result[$name] = $slot;
				if ($scoped_result && $arg instanceof ast_field_expression && $arg->receiver instanceof ast_this_expression
					&& $arg->type_def() instanceof generic_parameter_type) $this->function->allow_scratch_reuse($slot);
			}
		} else {
			foreach ($this->field_source($source) as $name => $place) $result[$name] = $this->copy_leaf($place, $fields[$name]->type_def());
		}
		return $result;
	}

	/** No live field changes until acquisition of the entire replacement succeeds. @param array<string,scalar_place> $target */
	private function replace_fields(array $target, ast_expression $source): void
	{
		$fresh = [];
		foreach ($target as $name => $place) $fresh[$name] = $this->function->place('element');
		$this->scoped(fn() => $this->deliver_fields($source, $fresh));
		foreach ($fresh as $name => $place) {
			$type = $source->type_def()->declaration->fields[$name]->type_def();
			$d = $this->descriptor_for($type);
			$this->function->forwarded_storage[$place->name] = $d;
			$this->function->instructions[] = lowered_element::transfer(physical_operation::commit, $target[$name], $place, $d);
		}
	}

	/** Assemble an independent argument from already evaluated field places. Each acquired
	 * field is guarded until the whole row can take over its cleanup. */
	private function row_argument(ast_expression $argument): scalar_place
	{
		$type = $argument->type_def();
		$descriptor = $this->descriptor_for($type);
		$row = $this->function->place('element');
		$this->function->forwarded_storage[$row->name] = $descriptor;
		$this->function->begin_row($row, $descriptor);
		$this->construct_row($row, $argument);
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $row);
		++$this->next_guard;
		return $row;
	}

	/** Select once and acquire directly into the same guarded aggregate on every live arm. */
	private function construct_row(scalar_place $row, ast_expression $argument): void
	{
		if ($argument instanceof ast_selection_expression) {
			$this->write_conditional($argument, fn(ast_expression $arm) => $this->construct_row($row, $arm));
			return;
		}
		$type = $argument->type_def();
		if ($argument->projection === projected_delivery::whole_row) {
			$this->element_construct($row, $argument, $type);
			return;
		}
		if ($argument->projection === projected_delivery::split_row) {
			$this->deliver_fields($argument, $this->row_fields($row, $type));
			return;
		}
		$slot = Physical_Storage::binding_position($type, $this->binders);
		$record = $this->function->signature->shared?->record ?? $this->lexical_storage;
		$source = $this->field_source($argument);
		$this->scoped(function () use ($row, $slot, $record, $type, $source) {
			foreach ($type->declaration->fields as $name => $field) {
				$member = $this->member_input($record->member_provider($slot, $name));
				$address = $this->function->temporary_place('element');
				$this->function->instructions[] = new lowered_owner_member($row, $member, $address);
				$target = new scalar_place($address->name, 'element', aggregate: $row);
				$d = $this->descriptor_for($field->type_def());
				$this->function->instructions[] = lowered_element::transfer(physical_operation::acquire, $target, $source[$name], $d, member: $member);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $target);
				++$this->next_guard;
			}
		}, $row);
	}

	/** Publish all result fields together after successful acquisition. @param array<string,scalar_place> $out */
	private function deliver_fields(ast_expression $value, array $out): void
	{
		if ($value instanceof ast_selection_expression) {
			$this->write_conditional($value, fn(ast_expression $arm) => $this->deliver_fields($arm, $out));
			return;
		}
		if ($value instanceof ast_call_expression && $value->projection !== projected_delivery::whole_row) {
			$this->forward_places($value, $out, null);
			return;
		}
		$fields = $value->type_def()->declaration->fields;
		$source = isset($value->record_call) ? $this->acquire_fields($value, scoped_result: true) : $this->field_source($value);
		// A partially delivered result is private until all fields have been acquired.
		$result = new scalar_place('out', 'element');
		$this->scoped(function () use ($out, $fields, $source, $result) {
			foreach ($out as $name => $target) {
				$d = $this->descriptor_for($fields[$name]->type_def());
				$slot = new scalar_place($target->name, 'element', aggregate: $result);
				$this->function->instructions[] = lowered_element::transfer(physical_operation::acquire, $slot, $source[$name], $d, destination_parameter: true);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($d), $slot);
				++$this->next_guard;
			}
		}, $result);
	}

	/** Find the published symbolic owner even when this site has a concrete signature bridge. */
	private function forwarded_owner(ast_call_expression $site): ?ast_function_declaration
	{
		$fn = $site->implementation();
		$origin = $fn instanceof generic_call_binding ? $fn->generic_family->declaration() : ($fn->generic_method_origin ?? $fn->generic_origin ?? null);
		$name = $fn instanceof generic_call_binding ? $fn->name() : $origin?->name();
		return $name === null ? null : ($this->shared_owners[$name] ?? $origin);
	}

	/** Rebind the existing prepared call in declaration order after evaluation in written order.
	 * @param array<string,scalar_place> $out
	 * @param array<string,scalar_place>|null $receiver
	 * @param array<int,scalar_place> $saved Previously evaluated operands keyed by source position.
	 */
	private function forward_places(ast_call_expression $site, array $out, ?scalar_place $to, ?array $receiver = null,
		array $saved /** map<uint32,scalar_place> */ = [], ?scalar_signature $ordinary = null): void
	{
		$fn = $site->implementation();
		$owner = $this->forwarded_owner($site);
		$plan = $owner->shared_plan;
		if ($to === null && $plan->result !== null && $owner->return_type_def() instanceof generic_parameter_type)
			throw new \LogicException('Missing shared value destination');
		$providers = [];
		foreach ($plan->value_projections() as $reference) {
			$slot = $reference->slot;
			$kind = $reference->kind;
			// A free table numbers its physical value and key independently of declaration order.
			if (!$reference->table_input()) {
				$actual = Generic_Requirements::source($plan, $fn, $reference);
				$position = Physical_Storage::binding_position($actual, $this->binders);
				if ($fixed = record_projection::closed_provider($reference, $position, $actual)) {
					$providers[] = projection_binding::resolve(Generic_Requirements::bind($plan, $reference, $fixed))->descriptor;
					continue;
				}
			}
			if ($kind === generic_projection::member) {
				$parent = Physical_Storage::binding_position($actual, $this->binders);
				$providers[] = $this->member_input(record_projection::member_name($parent, $reference->member));
			} elseif ($reference->table_input()) {
				$parameter = $plan->record ? $slot : 0;
				if (is_int($parameter)) {
					$written = isset($site->named) ? array_search($parameter, $site->named->slots, true) : $parameter;
					if ($written === false) throw new \LogicException('Unbound table input');
					$policy = $this->table_policy($site->arguments[$written]);
				} else $policy = $this->function->signature->shared->record->tables[$parameter];
				$providers[] = $kind === generic_projection::table ? $policy : "entry_$policy";
			} elseif ($kind === generic_projection::initialize) {
				$providers[] = $actual === ($this->binders['result'] ?? null) ? 'init' : $this->descriptor_for($actual);
			} elseif ($kind === generic_projection::delivery && is_int($slot)) {
				$providers[] = $this->projection_name($actual, $kind) ?? $this->descriptor_for($actual);
			} elseif ($kind === generic_projection::hashing || $kind === generic_projection::presence) $providers[] = $this->projection_name($actual, $kind)
				?? throw new \LogicException("Unbound $kind->name");
			elseif ($kind === generic_projection::equality) $providers[] = $this->equality_for($actual);
			elseif ($kind === generic_projection::transfer) $providers[] = $this->projection_name($actual, $kind)
				?? throw new \LogicException('Unbound private transfer');
			elseif (($kind === generic_projection::buffer) && $plan->record?->is_sparse($slot)) {
				$providers[] = 'layout' . $slot;
			}
			elseif (in_array($kind, [generic_projection::buffer, generic_projection::inline_buffer], true))
				$providers[] = $this->buffer_layout($actual,
					$kind === generic_projection::inline_buffer);
			elseif ($kind === generic_projection::inline_codec)
				$providers[] = $this->buffer_codec($actual);
			elseif ($kind === generic_projection::stride) $providers[] = $this->slot_stride($actual);
			else $providers[] = $this->descriptor_for($actual);
		}
		$ordered = $owners = $staged_records = [];
		$last_effect = $plan->record?->fixed_references
			? $this->staged_record_boundary($site, null, $owner, $fn instanceof generic_call_binding ? $fn : null) : null;
		if ($receiver !== null) $ordered['this'] = $receiver;
		elseif ($site->receiver) $ordered['this'] = $this->field_source($site->receiver);
		foreach ($site->arguments as $i => $argument) {
			$slot = $site->named->slots[$i] ?? $i;
			if (isset($saved[$i])) {
				$ordered[$slot] = $saved[$i];
				continue;
			}
			if ($staged_records && $i === $last_effect && $argument->type_def()->cpp_trivial_value())
				$this->move_staged_arguments($staged_records, $ordered);
			$parameter = $owner->parameters[$slot];
			$input = $fn instanceof generic_call_binding ? $fn->parameter_type($slot) : $fn->parameters[$slot]->type_def();
			if ($plan->record?->ordinary_input($slot)) {
				$ordered[$slot] = $this->ordinary_input_place($input, $parameter->mode, $argument, $site->conversion($i));
				if ($parameter->mode === passing_mode::value && $last_effect !== null && $this->observable_staging_copy($input))
					$staged_records[$slot] = [$input, $ordered[$slot]];
				continue;
			}
			if ($parameter->type_def() instanceof callback_type_definition) {
				$ordered[$slot] = $this->reference($argument);
				continue;
			}
			// A closed Integer must agree with the exact-width descriptor passed to the child.
			if ($parameter->mode === passing_mode::value && Physical_Storage::narrow_integer_input($input)) {
				$ordered[$slot] = $this->physical_input($input, $argument, $site->conversion($i));
				continue;
			}
			// An exact closed word needs neither a descriptor copy nor a cleanup guard.
			$closed = $parameter->mode === passing_mode::value && $input === $argument->type_def()
				&& Physical_Storage::direct_field_word($input) && $site->conversion($i) === value_conversion::identity;
			if ($closed || (Physical_Storage::direct_field_word($parameter->type_def()) && $parameter->mode !== passing_mode::reference)) {
				// Fixed scalar arguments cross this boundary as normalized words.
				$ordered[$slot] = $this->function->place();
				$this->function->store($ordered[$slot], $this->value($argument));
				continue;
			}
			$borrow = $owner->parameters[$slot]->mode !== passing_mode::value;
			if ($argument->projection === projected_delivery::owner_argument) {
				$copy = $argument instanceof ast_collection_literal ? $this->fresh_owner($input, $argument)
					: $this->element_acquire($argument, target: $input);
				$owners[$slot] = $copy;
				$ordered[$slot] = $this->owner_fields($input, $copy);
				continue;
			}
			if ($argument->projection === projected_delivery::fixed_argument) {
				$copy = $owners[$slot] = $this->snapshot_record($input, $argument);
				$ordered[$slot] = [];
				foreach ($input->declaration->fields as $name => $field)
					$ordered[$slot][$name] = $this->function->field($copy, $name);
				continue;
			}
			if ($borrow && $argument instanceof ast_name_expression && Collection_Roles::mask($argument->type_def())) {
				$owners[$slot] = $this->locals[spl_object_id($argument->local_binding())] ?? null;
			}
			if (!$borrow && $parameter->type_def() instanceof generic_parameter_type && $argument->projection === projected_delivery::split_row) {
				$ordered[$slot] = $this->row_argument($argument);
				continue;
			}
			if (!$borrow && $parameter->type_def() instanceof generic_parameter_type && $argument->projection === projected_delivery::whole_row) {
				$ordered[$slot] = $this->element_acquire($argument);
				continue;
			}
			if ($argument instanceof ast_name_expression && $argument->local_binding() !== null
				&& Resolved_Value::record_layout($argument->type_def()) === $argument->type_def()
				&& $owner->parameters[$slot]->type_def() instanceof generic_parameter_type) {
				if (!isset($this->locals[spl_object_id($argument->local_binding())])) $ordered[$slot] = $this->row_argument($argument);
				else {
					$place = $this->reference($argument);
					$ordered[$slot] = $borrow ? $place : $this->copy_leaf($place, $argument->type_def());
				}
				continue;
			}
			if ($argument->type_def() instanceof record_type_definition) $ordered[$slot] = $borrow ? $this->field_source($argument) : $this->acquire_fields($argument);
			else {
				$staged = $this->function->signature->shared?->record?->staged_iteration && $site instanceof ast_collection_call && $to === null
					&& $argument instanceof ast_name_expression && $argument->local_binding() instanceof ast_produced_binding;
				$ordered[$slot] = $borrow ? $this->reference($argument)
					: $this->element_acquire($argument, forwarding: true, staged_iteration: $staged);
				if (!$borrow && !$staged && $argument instanceof ast_field_expression
					&& $argument->receiver instanceof ast_this_expression) {
					$this->function->allow_scratch_reuse($ordered[$slot]);
				}
			}
		}
		if ($staged_records) $this->move_staged_arguments($staged_records, $ordered);
		if ($plan->record) {
			if (count($site->arguments) < count($owner->parameters)) {
				foreach ($owner->parameters as $slot => $parameter) {
					$ordered[$slot] ??= $this->projected_default($parameter, $plan->record, $slot);
				}
			}
			$ordered['out'] = $out;
			$inputs = [];
			foreach ($plan->record->places as [$index, $name]) $inputs[] = $name === null ? ($owners[$index] ?? $ordered[$index]) : $ordered[$index][$name];
		} else {
			ksort($ordered);
			$inputs = array_values($ordered);
		}
		$signature = $ordinary ?? new scalar_signature($plan->name, array_fill(0, count($inputs), 'view'), null, $to === null, output: $to?->type ?? 'i64');
		if ($plan->destinations) $providers = $this->forward_destinations($site, $plan, $providers);
		$signature->forward_providers($plan, $providers);
		if ($ordinary && !$signature->indirect_result() && !$signature->string_result() && !$signature->owner_result()) {
			$this->function->store($to, $this->function->define(scalar_opcode::call, $inputs, $signature));
		} else $this->function->define(scalar_opcode::call, $inputs, $signature, $to);
	}
}
