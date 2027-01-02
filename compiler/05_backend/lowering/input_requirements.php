<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Bind each use of an already selected value to its physical input or snapshot.
 * Stage 3. Bind ordered operand uses to physical inputs and snapshots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::STORAGE)]
#[MigrationPending('M04')]
trait Input_Requirements
{
	/** Stage 3. Bind ordered operand uses to physical inputs and snapshots. */
	#[Migrated('M04')]
	#[Action('input_requirements')]
	#[Consumes(Contract::SEMANTIC_VALUE)]
	#[Produces(Contract::PHYSICAL_VALUE)]
	public function input(ast_expression $value): bool
	{
		++$this->cost;
		if ($value->inputs_published()) return true;
		return $value->publish_use($this);
	}

	/** Observe applied values before their consuming statement. */
	public function owner_use(type_definition $type): void
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof record_type_definition
			|| self::local_storage($type) || !Physical_Storage::owner_offsets($type) || Physical_Storage::binding_position($type, $this->binders) !== null) return;
		if (!$this->record && ($this->collection || $this->edges || $this->vector_output)) return;
		$this->require_projection();
		$this->record->temporary($type, $this->binders);
		$this->record->owner($type, $this->binders);
	}

	/** A projected collection borrows the same physical storage as a direct parameter. */
	private function projected_collection(ast_expression $e): bool
	{
		if (!$this->record || !$e instanceof ast_field_expression) return false;
		$type = $e->type_def();
		if ($e->receiver instanceof ast_this_expression) {
			if (!$this->record->collection($e->field, $type, $this->binders)) return false;
		} elseif (!$type instanceof buffer_type_definition || !$e->receiver instanceof ast_name_expression
			|| !$e->receiver->local_binding() instanceof ast_parameter_declaration
			|| !$e->receiver->type_def() instanceof record_type_definition) return false;
		if (!$this->collection) {
			$this->collection = $type;
			$this->element = $type instanceof native_index_storage_type ? $type->collection_element() : $type->element_type;
		}
		$this->record->read($e->receiver, $e->field);
		return true;
	}

	/** Only direct receiver parameters and exact typed slots use the erased convention. */
	private function receiver_name(ast_expression $e): bool
	{
		if ($e instanceof ast_name_expression && $e->local_binding() instanceof ast_local_declaration
			&& $this->collection instanceof buffer_type_definition && $e->type_def() === $this->collection) return true;
		if (!$e instanceof ast_name_expression || !$e->local_binding() instanceof ast_parameter_declaration) return $this->projected_collection($e);
		return $e->type_def() === $this->collection
			|| ($this->record && ($e->type_def() instanceof native_index_storage_type || $e->type_def() instanceof buffer_type_definition));
	}

	/** Retain the current iteration key only if the body actually indexes with it. */
	private function index(ast_expression $e, ?type_definition $receiver = null): bool
	{
		$receiver ??= $this->collection;
		$key = $receiver instanceof native_index_storage_type ? $receiver->collection_key() : null;
		if ($key === null) return $e->type_def()->signed_word_scalar() && $this->input($e);
		if ($e->type_def() !== $key) return false;
		if ($this->record && $e instanceof ast_field_expression) return $this->input($e);
		if (!$e instanceof ast_name_expression) return false;
		if ($e->local_binding() instanceof ast_parameter_declaration) return true;
		if (!$e->local_binding() instanceof ast_produced_binding) return false;
		$this->key_snapshot = true;
		return true;
	}

	/** Owned iteration materializes one descriptor-sized result for an abstract Element. */
	private function reserve_iteration_result(type_definition $type): bool
	{
		$position = Physical_Storage::binding_position($type, $this->binders);
		if ($position === null || !$this->record->require_type($type, $this->binders)) return false;
		$this->scratch->reserve();
		if (Generic_Policy::projected_locals() && $type instanceof generic_parameter_type
			&& !$type->promises(Generic_Capabilities::INTEGER)) $this->record->snapshot($position);
		return true;
	}

	/** Charge a directly projected field copy at descriptor width. Receiver result fields are counted separately. */
	private function projected_input_snapshot(ast_expression $value, bool $including_receiver = false): bool
	{
		if (!Generic_Policy::projected_locals() || !$this->record || !$value instanceof ast_field_expression
			|| !$value->type_def() instanceof generic_parameter_type
			|| ($slot = Physical_Storage::binding_position($value->type_def(), $this->binders)) === null) return false;
		$receiver = $value->receiver;
		if (!$including_receiver || !$receiver instanceof ast_this_expression) {
			if (!$receiver instanceof ast_name_expression || !($parameter = $receiver->local_binding()) instanceof ast_parameter_declaration
				|| !in_array($parameter->mode, [passing_mode::value, passing_mode::readonly_reference], true)) return false;
		}
		$this->record->snapshot($slot);
		return true;
	}

	/** Bind captures at their declaration so nested lexical scopes can reuse the same identity. */
	public function capture_provider(type_definition $type): ?physical_binder
	{
		$binder = Physical_Storage::symbolic($type, $this->binders);
		if ($binder && !$this->collection && !$this->vector_output) $this->require_projection();
		return $binder;
	}

	/** Preserve already published binder demands when a later local or capture needs a descriptor. */
	private function require_projection(): void
	{
		if ($this->record) return;
		$this->record = new record_projection();
		foreach ($this->relay_slots as $slot) $this->record->snapshot($slot);
		foreach ($this->required as $slot) $this->record->require_type($this->binders[$slot], $this->binders);
		$this->whole = false;
	}

	/** A lexical borrow uses the original header. A snapshot additionally needs
	 * a complete owner descriptor and a bounded place in the enclosing frame. */
	private function capture_owner(ast_lambda_expression $lambda, ast_closure_capture $capture): bool
	{
		$type = $capture->type_def();
		if (!$this->record || !$lambda->inferred_local() || !Generic_Policy::projected_locals()
			|| !Physical_Storage::owner_offsets($type)) return false;
		$source = $capture->initializer->local_def();
		$slots = [];
		foreach ($type->declaration->fields as $field) {
			$element = $field->type_def()->element_type;
			$slot = Physical_Storage::binding_position($element, $this->binders);
			if ($slot === null) return false;
			$slots[$slot] = true;
		}
		if ($source instanceof ast_parameter_declaration) {
			if (!$this->record->capture_input($source, $this->binders, !$capture->by_reference)) return false;
		} elseif (!$source || $source::class !== ast_local_declaration::class
			|| (!$capture->by_reference && !$this->record->snapshot_value($type, $this->binders))) return false;
		if (!$capture->by_reference) $this->scratch->reserve();
		$capture->bind_owner_slots($slots);
		return true;
	}

	/** Publish the owner even when this arm precedes its consuming declaration or call. */
	private function owner_literal(ast_collection_literal $value): bool
	{
		$this->owner_use($value->type_def());
		if (!$this->record->construct_owner($value->type_def(), $this->binders))
			return Generic_Routes::decline($value, 'element.owner_literal', __METHOD__, __LINE__);
		$this->scratch->reserve(count($value->type_def()->declaration->fields));
		foreach ($value->record_call->initializers as $call) if (!$this->input($call)) return false;
		return true;
	}

	/** Projected locals and replacement staging need a separate bounded snapshot for each binder field. */
	private function reserve_fields(record_type_definition $type, ?ast_expression $copy = null, bool $local = false): bool
	{
		// Only direct field copies have a single acquisition immediately followed by a guard.
		// Construction, selection and pending delivery retain their independent reservations.
		$acquired = $copy instanceof ast_name_expression;
		if ($acquired && !$this->scratch->new_backing($type, $local)) return true;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			// Named locals, argument snapshots and replacement all acquire the same fields.
			if ($member instanceof buffer_type_definition || Collection_Roles::mask($member)) {
				$this->owner_use($member);
				if (!$member->supports_value_copy() || !$this->record->owner($member, $this->binders)) return false;
			} elseif (!$this->record->require_type($member, $this->binders)) return false;
			if ($member instanceof generic_parameter_type) {
				$slot = Physical_Storage::binding_position($member, $this->binders);
				if ($slot === null) return false;
				$this->record->snapshot($slot);
			}
			$this->record->backing($member, $this->binders, $acquired);
			$this->scratch->reserve();
		}
		return true;
	}

	/** A result destination is already busy while its arguments are being built. */
	private function reserve_row(record_type_definition $type, bool $local = false): bool
	{
		if (!$this->scratch->new_backing($type, $local, whole: true)) return true;
		$this->scratch->reserve();
		if (!$this->record->snapshot_value($type, $this->binders)) return false;
		$this->record->backing($type, $this->binders);
		return true;
	}

	/** A whole value consumed as separate fields needs each member offset exactly once. */
	private function row_delivery(ast_expression $value): bool
	{
		if (!$this->record || !$value->type_def() instanceof record_type_definition) return true;
		$local = $value instanceof ast_name_expression ? $value->local_binding() : null;
		if ($local instanceof ast_local_declaration && isset($this->row_snapshots[$local->storage_id()]))
			return $this->record->materialize_row($value->type_def(), $this->binders);
		if (!record_projection::whole_row($value)) return true;
		$this->record->bind_product($value->type_def(), $this->binders);
		return $this->reserve_row($value->type_def())
			&& $this->record->materialize_row($value->type_def(), $this->binders);
	}

	/** A collection value needs one complete owner. Its source decides how to acquire it.
	 * The result convention alone can require an extra constructor provider. */
	private function acquire_owner(ast_expression $value, type_definition $type, bool $result = false, bool $argument = false): bool
	{
		if ($value->type_def() !== $type && ($argument || self::projected_payload($value->type_def()) !== $type)) return false;
		if (!$this->record->owner($type, $this->binders)) return false;
		if ($argument) $value->publish_projection(projected_delivery::owner_argument);
		if ($value instanceof ast_collection_literal && $value->record_call) return $this->owner_literal($value);
		if (!$argument && !record_projection::owner_source($value)) return false;
		if ($result && !$this->record->construct_owner($type, $this->binders)) return false;
		if (!$result) $this->scratch->reserve();
		return $this->delivery($value);
	}

	/** Publish the representation consumed by a value destination, including each lazy arm. */
	public function delivery(ast_expression $value): bool
	{
		$this->record?->field_use($value, $this->binders);
		if (!$this->row_delivery($value)) return false;
		$type = $value->type_def();
		if ($this->record && Collection_Roles::mask($type) && !self::local_storage($type)) {
			if ($value instanceof ast_collection_literal && $value->record_call) return $this->owner_literal($value);
			// Each lazy producer has its own acquisition site, even when only one arm executes.
			if ($value instanceof ast_name_expression) {
				if (($binding = $value->local_binding()) instanceof ast_parameter_declaration) $this->record->read_owner($binding);
				$this->scratch->reserve();
			}
		}
		return $this->input($value);
	}

	/** Only reads may use an owned keyed row. A write requires a checked live slot. */
	private function projected_member(ast_field_expression $field, bool $write = false): bool
	{
		$base = $field->receiver;
		if ($write && $base instanceof ast_name_expression && $base->type_def() instanceof record_type_definition
			&& ($origin = $base->local_def()) && ($origin instanceof ast_parameter_declaration || $origin instanceof ast_closure_capture)
			&& $this->record->split_row($base->type_def(), $this->binders))
			return $this->record->writable_receiver_field($field, $this->binders);
		if ($write && $base instanceof ast_this_expression) return $this->record->writable_receiver_field($field, $this->binders);
		if (!$this->record->require_member($field, $this->binders, $write)) return false;
		if ($base instanceof ast_name_expression) return $this->input($base);
		if (!$base instanceof ast_index_expression) return false;
		$receiver = $base->receiver;
		$type = $receiver->type_def();
		if (record_projection::row($type) !== $base->type_def()) return false;
		$probe = $write ? $base->position_probe : null;
		if ($probe || (Collection_Roles::mask($type) & Generic_Capabilities::POSITIONAL)) {
			$projection = $type->collection_projection($receiver->root()->type_availability);
			if (!$projection || !isset($projection['values']) || !$receiver instanceof ast_name_expression) return false;
			$this->record->read($receiver, $projection['values']);
			if ($probe && (!$this->input($probe)
				|| !$this->record->require_type($base->index->type_def(), $this->binders))) return false;
			return $this->record->require_buffer($base->type_def(), $this->binders)
				&& $this->record->require_slot($base->type_def(), $this->binders) && $this->input($base->index);
		}
		if ($write && native_index_layout::of($type) === null) return false;
		if (!$write && native_index_layout::of($type) !== native_index_layout::dense) {
			$this->scratch->reserve();
			if (!$this->record->snapshot_value($base->type_def(), $this->binders)) return false;
		}
		return $this->input($base);
	}

	/** A completed binary operation can require presence, equality or snapshots.
	 * A chained comparison borrows its left operand from the preceding link. */
	public function binary(ast_binary_expression $value): bool
	{
		if ($this->record && $value->operator->lazy()) $this->scratch->lazy_test($value);
		if ($value->operator === binary_operator::coalesce
			&& $value->type_def() instanceof generic_parameter_type && $value->left instanceof ast_index_expression
			&& $value->left->type_def() === $value->type_def() && $value->right->type_def() === $value->type_def()) {
			if ($this->record && !$this->record->require_presence($value->type_def(), $this->binders))
				return Generic_Routes::decline($value, 'element.map_presence', __METHOD__, __LINE__);
			$this->presence = true;
			if ($lookup = prepared_map_lookup::immediate_for($value)) {
				return $this->record && $this->input($lookup->probe) && $this->input($lookup->read) && $this->delivery($value->right);
			}
			if ($value->left->coalescing_lookup && native_index_layout::of($value->left->receiver->type_def()) === native_index_layout::table)
				return $this->input($value->left) && $this->delivery($value->right);
		}
		if (!$value->numeric_execution && ($type = $value->left->type_def()) instanceof generic_parameter_type
			&& $type === $value->right->type_def()
			&& in_array($value->operator, [binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)) {
			// Integer already supplies a width-aware read. Other values need a comparison provider.
			$compare = !$type->promises(Generic_Capabilities::INTEGER);
			if ($this->record) {
				if (!$this->record->require_type($type, $this->binders, $compare)) return Generic_Routes::decline($value, 'element.comparison_provider', __METHOD__, __LINE__);
				if ($compare) $this->scratch->comparison($value);
				if ($compare) foreach ([$value->left, $value->right] as $operand) {
					if ($this->projected_input_snapshot($operand, including_receiver: true)) $this->scratch->reserve();
				}
			} elseif (native_index_layout::of($this->collection) === native_index_layout::table || $type !== $this->element)
				return Generic_Routes::decline($value, 'element.comparison_binding', __METHOD__, __LINE__);
			$this->equality = $this->equality || $compare;
		}
		return ($value instanceof ast_continued_comparison || $this->input($value->left))
			&& $this->input($value->right);
	}

	/** Source preparation has validated output identity, mutability and consumption. */
	public function take_input(ast_take_expression $take): bool
	{
		$type = $take->input->type_def();
		if (self::integer_carrier($type) && $take->slots[0] instanceof ast_parameter_declaration)
			$this->write_parameter($take->slots[0]);
		if ($payload = self::projected_payload($type)) {
			$this->owner_use($payload);
			if (!$this->record || !$this->record->owner($payload, $this->binders)) return false;
			if ($take->outputs[0] instanceof ast_produced_binding) $this->scratch->reserve();
		} elseif (!self::local_storage($type)) return $this->missing_input($take);
		return $this->input($take->input);
	}

	/** A missing publication is never proof that an operand needs no provider. */
	public function missing_input(ast_expression $value): false
	{
		$context = $value->type_def()->diagnostic_name();
		Generic_Routes::unavailable($value, Generic_Capabilities::symbolic($value->type_def())
			? 'element.input_provider' : 'element.unpublished_inputs', __METHOD__, __LINE__, $context);
		return false;
	}

	/** Bind the selected runtime primitive to its prepared storage, field and value operands. */
	public function probe_input(ast_probe_word $value): bool
	{
		if (isset(ast_probe_word::SPARSE[$value->op])) {
			foreach ($value->args as $i => $arg) {
				$role = $value->role($i);
				if ($role === 'f') continue;
				if ($role === 's' || $role === 'p') {
					if (!$this->projected_collection($arg)) return Generic_Routes::decline($arg, 'element.sparse_collection', __METHOD__, __LINE__);
				} elseif (!$this->input($arg)) return false;
			}
			if (!$this->record->sparse_access($value, $this->binders)) return Generic_Routes::decline($value, 'element.sparse_access', __METHOD__, __LINE__);
			if (in_array($value->op, ['__runtime_sparse_insert', '__runtime_sparse_replace', '__runtime_sparse_erase',
				'__runtime_sparse_clear', '__runtime_sparse_reset', '__runtime_sparse_relocate'], true)) $this->record->write_receiver();
			return $value->op !== '__runtime_sparse_read' || $this->record->require_type($value->type_def(), $this->binders)
				|| Generic_Routes::decline($value, 'element.sparse_result', __METHOD__, __LINE__);
		}
		if (in_array($value->op, ['__runtime_group_masks', '__runtime_weak_alive'], true) && $value->args[0] instanceof ast_field_expression
			&& !$this->projected_collection($value->args[0])) return Generic_Routes::decline($value, 'element.probe_collection', __METHOD__, __LINE__);
		if ($value->op === '__runtime_weak_alive'
			&& !$this->record->require_buffer($value->args[0]->type_def()->element_type, $this->binders))
			return Generic_Routes::decline($value, 'element.probe_buffer', __METHOD__, __LINE__);
		foreach ($value->args as $x) if (!$this->input($x)) return false;
		return true;
	}

	public function key_input(ast_key_hash $value): bool
	{
		return ($this->record && $this->record->require_hash($value->operand->type_def(), $this->binders)
			|| Generic_Routes::decline($value, 'element.hash_provider', __METHOD__, __LINE__))
			&& $this->input($value->operand);
	}

	/** Pass the prepared row fields in declaration order. Copy every sibling for a snapshot. */
	private function capture_row(ast_lambda_expression $lambda, ast_closure_capture $capture): bool
	{
		$type = $capture->type_def();
		if (!$this->record || !$lambda->inferred_local() || !$type instanceof record_type_definition
			|| !$this->record->split_row($type, $this->binders)) return false;
		$source = $capture->initializer->local_def();
		if (!$source instanceof ast_parameter_declaration && (!$source instanceof ast_local_declaration
			|| isset($this->row_snapshots[$source->storage_id()]))) return false;
		$slots = [];
		foreach ($type->declaration->fields as $name => $field) {
			$member = $field->type_def();
			$slots[$name] = Physical_Storage::binding_position($member, $this->binders);
			if (!$this->record->require_type($member, $this->binders)) return false;
			if (!$capture->by_reference) {
				$this->record->snapshot($slots[$name]);
				$this->scratch->reserve();
			}
		}
		$this->record->read($capture->initializer);
		$capture->bind_row_slots($slots);
		return true;
	}

	/** Publish frame-bounded snapshots, borrowed destinations and the providers needed by each closure entry. */
	public function environment(ast_lambda_expression $value): bool
	{
		if (Generic_Capabilities::symbolic($value->type_def())) {
			$signature = $value->type_def()->invocation_signature();
			if (!$this->record || !$value->inferred_local() || $signature->reference_origin !== null
				|| $signature->variadic_slot !== null)
				return Generic_Routes::decline($value, 'element.callback_signature', __METHOD__, __LINE__);
			foreach ($signature->inputs + ['result'=>$signature->result] as $index => $type) {
				if (!Generic_Capabilities::symbolic($type)) continue;
				$binder = $value->entry_providers[$index] ?? null;
				// A readonly input borrows its slot. A value input needs an independent snapshot.
				$input = $index !== 'result'
					&& ($signature->input_mode($index) === passing_mode::readonly_reference
						|| ($signature->input_mode($index) === passing_mode::value && $type->supports_value_copy()));
				if (!$binder || (!$binder->element() && !$input) || !$this->record->require_type($type, $this->binders))
					return Generic_Routes::decline($value, 'element.callback_signature', __METHOD__, __LINE__);
				// A declared default must fit every binding, even when a call overrides it.
				if ($index === 'result' || !($default = $value->parameters[$index]->effective_default())) continue;
				$conversion = $value->parameters[$index]->default_conversion();
				if (!$binder->integer() || $conversion !== value_conversion::integer_checked
					|| !$default->constant_known() || !is_int($default->constant()))
					return Generic_Routes::decline($value, 'element.callback_signature', __METHOD__, __LINE__);
				$this->conversion($default, $conversion, $type);
			}
		}
		if ($value->type_def()->borrows_receiver)
			return Generic_Routes::decline($value, 'element.callback_environment', __METHOD__, __LINE__);
		foreach ($value->captures as $capture) {
			if (Generic_Capabilities::symbolic($capture->type_def())) {
				if ($this->capture_owner($value, $capture) || $this->capture_row($value, $capture)) continue;
				$provider = $capture->provider;
				// An owned environment acquires a snapshot. Only a scoped entry can keep the live slot.
				if (!$provider || !$this->record || ($capture->by_reference && !$value->inferred_local())
					|| !$this->record->require_type($provider->parameter, $this->binders))
					return Generic_Routes::decline($capture, 'element.callback_environment', __METHOD__, __LINE__);
				if ($capture->by_reference) {
					$source = $capture->initializer->local_def();
					if ($source instanceof ast_parameter_declaration && $source->mode !== passing_mode::readonly_reference)
						$this->write_parameter($source);
				} else {
					$this->scratch->reserve();
					$this->record->snapshot($provider->slot);
				}
			}
			if (!$this->input($capture->initializer)) return false;
		}
		return true;
	}

	public function mutation_input(prepared_mutation $value): bool
	{
		$this->count_statement();
		return $this->write_operation($value->mutation())
			|| Generic_Routes::decline($value, 'element.destination_provider', __METHOD__, __LINE__);
	}

	/** A read only requests the projected member. Ordinary storage keeps its settled receiver. */
	public function read_input(ast_name_expression|ast_field_expression|ast_this_expression $value): bool
	{
		if ($value->ordinary_storage()) return !$value instanceof ast_field_expression || $this->input($value->receiver);
		if ($this->record) {
			if ($value instanceof ast_field_expression && $value->receiver instanceof ast_index_expression)
				return $this->projected_member($value);
			$base = $value instanceof ast_field_expression ? $value->receiver : $value;
			if (!$base instanceof ast_this_expression && !($base instanceof ast_name_expression && ($binding = $base->local_binding()) instanceof ast_local_binding))
				return Generic_Routes::decline($value, 'element.record_base', __METHOD__, __LINE__);
			if ($value instanceof ast_field_expression && isset($binding) && isset($this->row_snapshots[$binding->storage_id()]))
				return $this->projected_member($value);
			$this->record->read($base, $base !== $value ? $value->field : null);
			return true;
		}
		if ($value instanceof ast_name_expression) {
			$type = $value->type_def();
			$bound = !$type instanceof generic_parameter_type;
			if (!$bound && ($slot = array_search($type, $this->binders, true)) !== false) {
				$this->storage($slot);
				$bound = $this->whole || $type === $this->element;
			}
			return $bound && $value->local_binding() instanceof ast_local_binding
				|| Generic_Routes::decline($value, 'element.name_binding', __METHOD__, __LINE__);
		}
		return $this->missing_input($value);
	}

	/** A projected read needs the selected receiver, key and element storage. */
	public function indexed_input(ast_index_expression $value): bool
	{
		if ($value->ordinary_storage()) return $this->input($value->receiver) && $this->input($value->index);
		if ($value->collection_call) return $this->invocation($value->collection_call);
		if ($this->record) {
			$base = $value->receiver;
			$receiver = $base->type_def();
			$layout = native_index_layout::of($receiver);
			if ($layout === native_index_layout::table) {
				$key = $value->index;
				if (!$key->access->can_borrow(true)) {
					$this->scratch->reserve();
					if (!$this->record->snapshot_value($key->type_def(), $this->binders)) return false;
				}
				if (!$this->record->require_type($receiver->collection_element(), $this->binders))
					return Generic_Routes::decline($value, 'element.table_key_or_element', __METHOD__, __LINE__);
				if ($base instanceof ast_field_expression && $base->receiver instanceof ast_this_expression) {
					if (!$this->projected_collection($base)) return Generic_Routes::decline($base, 'element.table_projection', __METHOD__, __LINE__);
				} elseif (!$base instanceof ast_name_expression || !$base->local_binding() instanceof ast_parameter_declaration)
					return Generic_Routes::decline($base, 'element.table_receiver', __METHOD__, __LINE__);
			} elseif ($layout !== native_index_layout::dense || (!$base instanceof ast_name_expression && !$this->projected_collection($base))
				|| !$this->record->require_slot($receiver->collection_element(), $this->binders))
				return Generic_Routes::decline($value, 'element.indexed_slot', __METHOD__, __LINE__);
			return $this->input($base) && $this->input($value->index);
		}
		if ($this->collection) {
			$this->slot_access = true;
			return $this->receiver_name($value->receiver) && $this->index($value->index)
				|| Generic_Routes::decline($value, 'element.indexed_access', __METHOD__, __LINE__);
		}
		return $this->missing_input($value);
	}
}
