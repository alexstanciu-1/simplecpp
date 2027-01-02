<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/collection_binding.php';

/**
 * Publish the storage and delivery obligations of settled statements and expression writes.
 * Stage 3. Derive generic storage demands from ordinary write facts before physical placement.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
trait Storage_Requirements
{
	/** METHODS */
	/** A later projection may need independent private copies of a plain relay's binder. */
	private function relay_local(ast_local_binding $local): void
	{
		if ($this->record || !Generic_Policy::projected_locals() || !$local->type_def() instanceof generic_parameter_type) return;
		$slot = Physical_Storage::binding_position($local->type_def(), $this->binders);
		if (is_int($slot)) $this->relay($slot);
	}

	/** The nested dense convention supplies only the terminal two-index read. */
	private function nested_collection(): bool
	{
		return native_index_layout::of($this->collection) === native_index_layout::dense
			&& $this->collection->collection_element() !== $this->element;
	}

	private function flat_storage(ast_node $site, ?ast_expression $base = null): bool
	{
		if ($base && $this->record && !$this->collection) $this->projected_collection($base);
		return !$this->nested_collection() || Generic_Routes::decline($site, 'element.nested_index', __METHOD__, __LINE__);
	}

	/** Null leaves a symbolic or projected destination to its own storage convention. */
	private function fixed_input(ast_local_binding $local, ?ast_expression $value, ast_node $site): ?bool
	{
		if ($local->ordinary_storage() || ($local instanceof ast_local_declaration && (Physical_Storage::direct_field_word($local->type_def()) || self::nullable_word($local->type_def())))
			|| ($this->record && $local instanceof ast_parameter_declaration && record_projection::fixed_reference($local) !== null)) {
			if (self::nullable_word($local->type_def()) && (!$value || $value->type_def()->scalar_kind() === value_kind::null)) return true;
			if (!$value) return Generic_Routes::decline($site, 'element.word_initializer', __METHOD__, __LINE__);
			return $this->input($value);
		}
		return null;
	}

	/** Reserve the local snapshot and any independently acquired fields before delivering its initializer. */
	public function local_operation(ast_local_declaration $s, ?ast_lambda_expression $worker = null): bool
	{
		if ($s::class !== ast_local_declaration::class) return false;
		if ($s->initializer instanceof ast_lambda_expression && $s->initializer->entry_providers) return true;
		if ($s->ordinary_storage) return true;
		if ($payload = self::projected_payload($s->type_def())) {
			$this->owner_use($payload);
			if (!$this->record || !$this->record->owner($payload, $this->binders)) return false;
			$this->scratch->reserve();
			return $this->delivery($s->initializer);
		}
		$this->owner_use($s->type_def());
		if ($worker && $this->record && Physical_Storage::owner_offsets($s->type_def())) {
			$slot = Physical_Storage::binding_position($s->type_def(), $this->binders);
			if ($slot === null) return false;
			$slots = record_projection::owner_bindings([$slot=>$s->type_def()]);
			foreach ($s->type_def()->declaration->fields as $field) {
				$child = Physical_Storage::binding_position($field->type_def()->element_type, $this->binders);
				if ($child === null) return false;
				$slots[$child] = true;
			}
			$worker->require_owner_slots(array_fill_keys(array_keys($slots), true));
		}
		$this->relay_local($s);
		if ($s->type_def() instanceof buffer_type_definition
			&& Generic_Policy::projected_locals() && !$this->record && !$this->whole) {
			$type = $s->type_def();
			if ($type->element_type !== $this->element || ($this->collection && $type !== $this->collection)
				|| !$s->initializer instanceof ast_collection_expression || $s->initializer->elements)
				return Generic_Routes::decline($s, 'element.buffer_initializer', __METHOD__, __LINE__);
			$this->collection = $type;
			$this->buffer_layout = true;
			$this->scratch->reserve(shared_scratch::buffer_slots($type));
			return shared_scratch::fits($this->scratch->slots)
				|| Generic_Routes::decline($s, 'element.buffer_scratch', __METHOD__, __LINE__);
		}
		if ($this->vector_output && $s->type_def() === $this->vector_output) {
			$this->scratch->reserve();
			return $s->initializer instanceof ast_collection_expression && !$s->initializer->elements
				|| Generic_Routes::decline($s, 'element.vector_initializer', __METHOD__, __LINE__);
		}
		if ($this->whole) {
			$extract = ($s->initialization() & value_conversion::EXTRACT) && self::integer_carrier($s->initializer->type_def())
				&& $s->type_def() === $s->initializer->type_def()->operand_payload();
			if (!$extract && $s->initialization() !== value_conversion::identity) return Generic_Routes::decline($s, 'element.whole_initialization', __METHOD__, __LINE__);
			if ($s->type_def()->signed_word_scalar()) return $this->storage_input($s->initializer);
			$slot = array_search($s->type_def(), $this->binders, true);
			if ($slot === false) return Generic_Routes::decline($s, 'element.whole_local', __METHOD__, __LINE__);
			$this->storage($slot);
			$this->scratch->reserve();
			return $extract ? $this->input($s->initializer) : $this->storage_input($s->initializer);
		}
		if (!$this->flat_storage($s)) return false;
		if ($this->collection && $s->type_def()->signed_word_scalar()) return $this->input($s->initializer);
		$fixed = $this->fixed_input($s, $s->initializer, $s);
		if ($fixed !== null) return $fixed;
		if ($this->record && $s->type_def() instanceof record_type_definition) {
			if (Collection_Roles::mask($s->type_def())) {
				$init = $s->initializer;
				if (!(($init instanceof ast_struct_default && !$init->deferred)
					|| ($init instanceof ast_keyed_collection_expression && !$init->entries)))
					return $this->acquire_owner($init, $s->type_def())
						|| Generic_Routes::decline($s, 'element.owner_initializer', __METHOD__, __LINE__);
				$this->scratch->reserve(count($s->type_def()->declaration->fields));
				return $this->record->construct_owner($s->type_def(), $this->binders)
					|| Generic_Routes::decline($s, 'element.local_owner', __METHOD__, __LINE__);
			}
			if (!$s->type_def()->declaration->is_data || $s->type_def()->declaration->method('__destruct'))
				return Generic_Routes::decline($s, 'element.record_local', __METHOD__, __LINE__);
			if (!$this->acquire_row($s->initializer, local: true)) return false;
			if ($s->initializer->projection === projected_delivery::whole_row) $this->row_snapshots[$s->storage_id()] = true;
			return true;
		}
		if ($this->record && ($s->type_def() instanceof generic_parameter_type
			|| record_projection::fixed_snapshot_local($s))) {
			$slot = Physical_Storage::binding_position($s->type_def(), $this->binders);
			if ($slot === null) return Generic_Routes::decline($s, 'element.local_binding', __METHOD__, __LINE__);
			$this->record->snapshot($slot);
			if ($s->initialization() === value_conversion::identity && !$s->type_def()->promises(Generic_Capabilities::INTEGER)
				&& shared_scratch::named_stage_source($s->initializer, $this->binders))
				$this->record->backing($s->type_def(), $this->binders, acquired: true);
			$this->scratch->reserve();
			if (!$this->record->require_type($s->type_def(), $this->binders)) return Generic_Routes::decline($s, 'element.local_provider', __METHOD__, __LINE__);
			return $this->delivery($s->initializer);
		}
		if ($s->type_def() !== $this->element) return Generic_Routes::decline($s, 'element.local_type', __METHOD__, __LINE__);
		if (!$this->delivery($s->initializer)) return false;
		$this->scratch->reserve();
		return true;
	}

	/** Publish the destination and preserve a private value when replacing a live binder. */
	private function assignment_operation(ast_assignment_statement $s): bool
	{
		$local = $s->local_def();
		$type = $local->type_def();
		if ($local instanceof ast_local_declaration && $type instanceof nullable_type_definition && self::projected_payload($type)) {
			// Stage the next carrier and retain the detached owner until publication succeeds.
			if (!$this->record || ($s->operator && $s->operator !== binary_operator::coalesce)) return false;
			$this->scratch->reserve(2);
			return $this->delivery($s->value);
		}
		if (!$s->value instanceof ast_name_expression) $this->relay_local($local);
		if ($local instanceof ast_parameter_declaration && $type instanceof generic_parameter_type) {
			if (!$type->promises(Generic_Capabilities::ELEMENT)) return Generic_Routes::decline($s, 'element.write_capability', __METHOD__, __LINE__);
			$this->write_parameter($local);
			if ($this->whole) $this->storage(array_search($type, $this->binders, true));
		}
		if ($this->whole && $type instanceof generic_parameter_type) {
			if ($s->operator || $s->conversion() !== value_conversion::identity
				|| !$type->promises(Generic_Capabilities::ELEMENT))
				return Generic_Routes::decline($s, 'element.whole_assignment', __METHOD__, __LINE__);
			$this->replacement = true;
			if (!$s->value instanceof ast_name_expression) $this->scratch->reserve();
			return $this->storage_input($s->value);
		}
		if (!$this->flat_storage($s)) return false;
		$fixed = $this->fixed_input($local, $s->value, $s);
		if ($fixed !== null) return $fixed;
		if ($this->record && !$s->operator) {
			if (Collection_Roles::mask($type)) {
				// Replace only a complete local owner. Parameter places may be independent borrows.
				return ($local instanceof ast_local_declaration && !$local->ordinary_storage
					&& $s->conversion() === value_conversion::identity && $this->acquire_owner($s->value, $type))
					|| Generic_Routes::decline($s, 'element.collection_assignment', __METHOD__, __LINE__);
			}
			if ($s->conversion() !== value_conversion::identity || ($local instanceof ast_parameter_declaration && !$type instanceof generic_parameter_type))
				return Generic_Routes::decline($s, 'element.record_conversion', __METHOD__, __LINE__);
			if (!$type instanceof record_type_definition && !$type instanceof generic_parameter_type)
				return Generic_Routes::decline($s, 'element.record_assignment', __METHOD__, __LINE__);
			if ($type instanceof generic_parameter_type && !$s->value instanceof ast_name_expression) {
				$slot = Physical_Storage::binding_position($type, $this->binders);
				if ($slot === null) return Generic_Routes::decline($s, 'element.assignment_binding', __METHOD__, __LINE__);
				$this->record->snapshot($slot);
			}
			if ($type instanceof record_type_definition) {
				if (isset($this->row_snapshots[$local->storage_id()]) && !record_projection::whole_row($s->value)) {
					if (!$this->record->materialize_row($type, $this->binders) || !$this->reserve_row($type)) return false;
				}
				if (!$this->reserve_fields($type)) return Generic_Routes::decline($s, 'element.assignment_fields', __METHOD__, __LINE__);
			} else $this->scratch->reserve();
			return $this->delivery($s->value);
		}
		if ($type === $this->element || ($this->record && $type instanceof generic_parameter_type && $s->operator)) {
			$this->replacement = true;
			if ($s->operator) return ($type instanceof generic_parameter_type && $type->supports_compound($s->operator)
				|| Generic_Routes::decline($s, 'element.compound_operator', __METHOD__, __LINE__))
				&& $this->delivery($s->value);
			if (!$this->element->promises(Generic_Capabilities::ELEMENT)) return Generic_Routes::decline($s, 'element.assignment_capability', __METHOD__, __LINE__);
			if (!$this->delivery($s->value)) return false;
			$this->scratch->reserve();
		} else {
			if (!$type->signed_word_scalar()) return Generic_Routes::decline($s, 'element.assignment_type', __METHOD__, __LINE__);
			if (!$this->input($s->value)) return false;
		}
		return true;
	}

	/**
	 * Both expression results and discarded writes consume the prepared destination.
	 * Each provider publishes its own storage and delivery demands before physical placement.
	 */
	#[Migrated('M08')]
	#[Action('storage_write')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	public function write_operation(ast_storage_write|ast_field_assignment|ast_index_assignment $s): bool
	{
		return match (Semantic_Destination::provider($s)) {
			destination_provider::field => $this->field_write($s),
			destination_provider::index => $this->indexed_write($s),
			destination_provider::selected => $this->selected_write($s),
			destination_provider::local => Semantic_Destination::operation($s) === destination_operation::update
				? $this->local_update($s) : $this->assignment_operation($s),
			destination_provider::unsupported => false,
		};
	}

	/** An indexed replacement can insert. A calculation also needs the prepared lookup. */
	private function indexed_write(ast_index_assignment|ast_index_compound|ast_index_update $s): bool
	{
		return Semantic_Destination::operation($s) === destination_operation::replace
			? $this->index_write($s) : $this->indexed_update($s);
	}

	/** The selector is an input once. Continued steps need delivery without another provider acquisition. */
	private function selected_write(ast_assignment_statement|ast_update_statement $s): bool
	{
		if (!$this->input($s->selected)) return false;
		foreach (Semantic_Destination::initial_operations($s) as $leaf => $operation) {
			$provider = Semantic_Destination::provider($operation);
			if ($provider === destination_provider::index) {
				if (!$this->indexed_write($operation)) return false;
			} elseif ($provider === destination_provider::field) {
				if (!$leaf->ordinary_storage() && !($this->record && $this->projected_member($leaf, write: true))) return false;
			} else {
				if (!$leaf instanceof ast_name_expression || !($local = $leaf->local_binding()) instanceof ast_local_binding)
					return Generic_Routes::decline($leaf, 'element.destination_provider', __METHOD__, __LINE__);
				if ($local instanceof ast_parameter_declaration) $this->write_parameter($local);
			}
		}
		$this->replacement = true;
		if (Semantic_Destination::operation($s) === destination_operation::update) return true;
		$this->scratch->reserve();
		return $this->delivery($s->value);
	}

	/** A symbolic local update requires its binder's storage and update capability. */
	private function local_update(ast_update_statement $s): bool
	{
		$local = $s->local_def();
		$type = $local->type_def();
		if ($local->ordinary_storage() || Physical_Storage::direct_field_word($type)) return true;
		if (!$this->whole && $type instanceof generic_parameter_type && $type->supports_update($s->operator)) {
			if ($local instanceof ast_parameter_declaration) $this->write_parameter($local);
			$this->replacement = true;
			$this->storage(array_search($type, $this->binders, true));
			return true;
		}
		return false;
	}

	/** Use the settled receiver or reserve the projected field for replacement. */
	public function field_write(ast_field_assignment|ast_property_compound|ast_property_update $s): bool
	{
		if (!$s->target instanceof ast_field_expression) return false;
		$field = $s->target;
		if ($field->ordinary_storage()) {
			if (!$this->input($field->receiver)) return false;
		} else {
			if (!$this->record || !$this->projected_member($field, write: true)) return false;
			$this->scratch->reserve();
		}
		return $s instanceof ast_property_update || $this->delivery($s->value);
	}

	/** An indexed calculation needs both the selected read and its matching write-back. */
	public function indexed_update(ast_index_compound|ast_index_update $s): bool
	{
		$s = $s->coalescing_write ?? $s;
		if ($s->target->ordinary_storage())
			return $this->input($s->target) && (!isset($s->value) || $this->delivery($s->value));
		if ($s->store_call && $s->target->collection_call && $s->target->type_def() instanceof generic_parameter_type
			&& $s->target->type_def()->promises(Generic_Capabilities::INTEGER)) {
			return (!$s->target->position_probe || $this->input($s->target->position_probe))
				&& $this->input($s->target->collection_call) && $this->input($s->store_call)
				&& ($s instanceof ast_index_update || $this->delivery($s->value));
		}
		if (!$this->flat_storage($s, $s->target->receiver) || !$this->collection) return false;
		$this->replacement = $this->slot_access = true;
		return (native_index_layout::of($s->target->receiver->type_def()) === native_index_layout::dense
			&& ($type = $s->target->type_def()) instanceof generic_parameter_type
			&& ($s instanceof ast_index_update ? $type->supports_update($s->operator) : $type->supports_compound($s->operator))
			|| Generic_Routes::decline($s, 'element.indexed_compound', __METHOD__, __LINE__))
			&& $this->input($s->target) && ($s instanceof ast_index_update || $this->delivery($s->value));
	}

	/** Bind the receiver, optional key and element needed for insertion or replacement. */
	public function index_write(ast_index_assignment|ast_append_statement $s): bool
	{
		if ($s->receiver->ordinary_storage()) {
			if (!$this->input($s->receiver)) return false;
			if (isset($s->index) && !$this->input($s->index)) return false;
			return $this->delivery($s->value);
		}
		if ($s->collection_call) return $this->input($s->collection_call);
		if ($this->vector_output && $s instanceof ast_append_statement && $s->receiver->type_def() === $this->vector_output) {
			$this->scratch->reserve();
			return ($s->receiver instanceof ast_name_expression && $s->receiver->local_binding() instanceof ast_local_declaration
				&& $s->value->type_def() === $this->vector_output->collection_element()
				|| Generic_Routes::decline($s, 'element.vector_append', __METHOD__, __LINE__))
				&& (($s->value instanceof ast_name_expression && $s->value->local_binding() instanceof ast_parameter_declaration
					&& $s->value->local_binding()->mode === passing_mode::value) || $this->input($s->value));
		}
		if (!$this->flat_storage($s, $s->receiver) || !$this->collection) return false;
		$this->scratch->reserve();
		$receiver = $s->receiver->type_def();
		if (!$this->receiver_name($s->receiver)) return Generic_Routes::decline($s->receiver, 'element.write_receiver', __METHOD__, __LINE__);
		$element = $receiver->write_type();
		$layout = native_index_layout::of($receiver);
		if ($s instanceof ast_index_assignment) {
			if (!$this->index($s->index, $receiver)) return Generic_Routes::decline($s->index, 'element.write_key', __METHOD__, __LINE__);
			if ($layout === native_index_layout::table) $this->entries[spl_object_id($receiver)] = true;
			$this->replacement = true;
		} else {
			if ($layout !== native_index_layout::dense) return Generic_Routes::decline($s, 'element.append_layout', __METHOD__, __LINE__);
			$this->insertion = true;
		}
		if ($layout === native_index_layout::dense) {
			if ($this->record && !$this->record->require_slot($element, $this->binders))
				return Generic_Routes::decline($s, 'element.write_slot', __METHOD__, __LINE__);
			$this->slot_access = true;
		}
		return (($s->value->type_def() === $element || ($element instanceof generic_parameter_type && $element->promises(Generic_Capabilities::INTEGER)
				&& $s->value->type_def()->signed_word_scalar()))
			|| Generic_Routes::decline($s->value, 'element.write_type', __METHOD__, __LINE__)) && $this->delivery($s->value);
	}

	/** A borrowed item needs the live collection slot. Owned keys and items need independent snapshots. */
	public function iteration_operation(ast_foreach_statement $s): bool
	{
		if ($s->source_value->ordinary_storage()) return $this->input($s->source_value);
		if ($this->record && $s->item_call) {
			// Project the prepared calls on a stable receiver. Borrowed slots additionally need the live buffer.
			$base = $s->source_value;
			$owner = $base instanceof ast_field_expression ? $base->receiver : $base;
			if (!($owner instanceof ast_this_expression || ($owner instanceof ast_name_expression
				&& $owner->local_binding() instanceof ast_parameter_declaration))
				|| $s->keys_only || $s->value !== $s->destination || $s->conversion !== value_conversion::identity
				|| !Collection_Roles::mask($base->type_def())) return Generic_Routes::decline($s, 'element.projected_iteration', __METHOD__, __LINE__);
			if (!$this->input($s->limit_call)) return false;
			if ($s->key_call && $s->key) {
				if (!$this->reserve_iteration_result($s->key->type_def())) return Generic_Routes::decline($s, 'element.iteration_key', __METHOD__, __LINE__);
				if (!$this->input($s->key_call)) return false;
			}
			$type = $s->value->type_def();
			if (!($read = collection_binding::snapshot_read($s))) {
				return $this->record->require_buffer($type, $this->binders) && $this->record->require_slot($type, $this->binders)
					|| Generic_Routes::decline($s, 'element.iteration_buffer', __METHOD__, __LINE__);
			}
			if (!$this->reserve_iteration_result($type)) return Generic_Routes::decline($s, 'element.iteration_item', __METHOD__, __LINE__);
			return $this->input($read);
		}
		if (!$this->flat_storage($s, $s->source_value) || !$this->collection) return false;
		if (!$this->receiver_name($s->source_value)) return Generic_Routes::decline($s->source_value, 'element.iteration_receiver', __METHOD__, __LINE__);
		$source = $s->source_value->type_def();
		$layout = native_index_layout::of($source);
		if ($layout === native_index_layout::dense) {
			if ($this->record && !$this->record->require_slot($source->collection_element(), $this->binders))
				return Generic_Routes::decline($s, 'element.iteration_slot', __METHOD__, __LINE__);
			$this->traversal = true;
			$this->storage(0);
		} elseif ($this->record && $layout === native_index_layout::table) {
			if (!$this->record->require_type($source->collection_element(), $this->binders))
				return Generic_Routes::decline($s, 'element.iteration_type', __METHOD__, __LINE__);
			if ($s->key) $this->iteration_keys[spl_object_id($s->key)] = $source->collection_key();
		}
		$this->scratch->reserve();
		if ($s->value instanceof ast_writable_element) {
			$this->replacement = true;
			if ($layout === native_index_layout::table) $this->entries[spl_object_id($source)] = true;
		}
		return !$s->keys_only && $s->value === $s->destination && $s->conversion === value_conversion::identity
			|| Generic_Routes::decline($s, 'element.iteration_delivery', __METHOD__, __LINE__);
	}

	/** A pending result must survive its finalizer and remain private until successful completion. */
	public function handler_operation(ast_try_statement $s): bool
	{
		if (!$this->flat_storage($s)) return false;
		if ($s->suspending_handlers) return Generic_Routes::decline($s, 'element.suspending_handler', __METHOD__, __LINE__);
		if (!$s->finalizer) return true;
		if ($s->protected_completion & statement_completion::returns) $this->saved_return = true;
		if (!$this->record) return true;
		// Signature finalization validates the pending result itself. Independent local
		// owners already have cleanup scopes and never determine the result protocol.
		if (($s->protected_completion & statement_completion::returns) && isset($this->binders['result']))
			$this->scratch->reserve(2);
		return !isset($this->binders['result']) || (Generic_Policy::projected_locals()
			&& (!($s->protected_completion & statement_completion::returns) || $this->record->initializes_owner()))
			|| Generic_Routes::decline($s, 'element.protected_owner', __METHOD__, __LINE__);
	}

	/** Named and discarded row results need the same guarded acquisition. */
	private function acquire_row(ast_expression $value, bool $local = false): bool
	{
		if (record_projection::whole_row($value)) {
			$this->record->bind_product($value->type_def(), $this->binders);
			return $this->reserve_row($value->type_def(), $local) && $this->input($value);
		}
		if (!$this->reserve_fields($value->type_def(), $value, $local)) return Generic_Routes::decline($value, 'element.record_fields', __METHOD__, __LINE__);
		return $this->delivery($value);
	}

	/** A discarded call still requires its operands and any storage used by its result. */
	public function call_operation(ast_call_statement $s): bool
	{
		if ($s->value instanceof ast_call_expression
			&& ($s->value->ordinary_dispatch() || $s->value->ordinary_receiver()
				|| ($s->value->callable_binding() instanceof ast_parameter_declaration && $s->value->type_def()->signed_word_scalar())))
			return $this->input($s->value);
		if ($this->whole) {
			if ($s->value->type_def()->return_behavior() !== return_behavior::no_value
				&& !Physical_Storage::direct_field_word($s->value->type_def()))
				return Generic_Routes::decline($s, 'element.whole_call', __METHOD__, __LINE__);
			return $this->storage_input($s->value);
		}
		$type = $s->value->type_def();
		if ($this->record && $s->value->has_direct_signature() && $type instanceof record_type_definition
			&& $type->application && $type->declaration->is_data && !$type->declaration->method('__destruct')
			&& !Collection_Roles::mask($type)) return $this->acquire_row($s->value);
		if ($s->value->has_direct_signature() && ($s->value->type_def()->return_behavior() === return_behavior::no_value
			|| ($this->record && Physical_Storage::direct_field_word($s->value->type_def()))))
			return $this->input($s->value);
		if (!$this->flat_storage($s, $s->value->receiver ?? null) || !$this->collection) return false;
		return $s->value instanceof ast_call_expression && $this->operation($s->value)
			|| Generic_Routes::decline($s, 'element.collection_operation', __METHOD__, __LINE__);
	}

	/** Deliver into the caller's result, retaining the providers needed for a complete owner or projected copies. */
	public function return_operation(ast_return_statement $s, type_definition $destination): bool
	{
		// Closed results use ordinary delivery even when their operands need projected inputs.
		$payload = $this->record ? self::projected_payload($destination) : null;
		if ($payload) {
			if (!$this->record->owner($payload, $this->binders)) return false;
			$this->scratch->reserve();
		}
		if ($this->record && $s->value && self::projected_payload($s->value->type_def()) === $destination) {
			$s->value->publish_projection(projected_delivery::owner);
			return $this->record->construct_owner($destination, $this->binders) && $this->delivery($s->value);
		}
		// The prepared move already consumed an owned source. Bind its exact carrier payload
		// without asking for a second copy of the collection.
		if ($this->record && $destination instanceof carrier_type_definition && $s->value instanceof ast_ownership_expression
			&& $s->value->transfer === move_postcondition::unavailable && $s->value->type_def() === $destination->payload_type
			&& Collection_Roles::mask($destination->payload_type)) return $this->delivery($s->value->operand);
		if ($this->record && $s->value && self::ordinary_result($destination)
			&& $s->value->type_def() !== $payload) return $this->delivery($s->value);
		if ($this->readonly_tail_relay($s)) {
			$this->whole = true;
			return $this->storage_input($s->value);
		}
		if ($this->vector_output) return $s->value instanceof ast_name_expression
			&& $s->value->type_def() === $this->vector_output && $s->value->local_binding() instanceof ast_local_declaration
			|| Generic_Routes::decline($s, 'element.vector_return', __METHOD__, __LINE__);
		if ($this->whole) {
			if (!$s->value) return true;
			if ($s->conversion() !== value_conversion::identity)
				return Generic_Routes::decline($s, 'element.whole_return', __METHOD__, __LINE__);
			return $this->storage_input($s->value);
		}
		if ($this->record && !$s->value) return true;
		if ($this->nested_collection() && !$s->value instanceof ast_call_expression) {
			$this->slot_access = true;
			return $s->value instanceof ast_index_expression
				&& ($inner = $s->value->receiver) instanceof ast_index_expression && $this->receiver_name($inner->receiver)
				&& $this->index($inner->index) && $this->index($s->value->index)
				|| Generic_Routes::decline($s, 'element.nested_index', __METHOD__, __LINE__);
		}
		if (!$s->value) return true;
		if (!$this->collection
			&& $this->element instanceof generic_parameter_type && $this->element->promises(Generic_Capabilities::INTEGER)
			&& $s->conversion() === value_conversion::identity && $s->value instanceof ast_ownership_expression
			&& $s->value->transfer === move_postcondition::unavailable && $s->value->type_def() === $this->element) {
			return ((!$this->record || $this->record->require_type($this->element, $this->binders))
				|| Generic_Routes::decline($s, 'element.transfer_provider', __METHOD__, __LINE__))
				&& $this->delivery($s->value->operand);
		}
		if ($this->record && Collection_Roles::mask($s->value->type_def())) {
			if ($s->value->type_def() !== ($payload ?? $destination)
				|| (!$payload && $s->conversion() !== value_conversion::identity))
				return Generic_Routes::decline($s, 'element.owner_return', __METHOD__, __LINE__);
			return $this->acquire_owner($s->value, $s->value->type_def(), result: true)
				|| Generic_Routes::decline($s, 'element.return_owner', __METHOD__, __LINE__);
		}
		if (!$this->delivery($s->value)) return false;
		// The constructor already reserved a place per argument. Charge the projected copies at their actual convention.
		if ($this->record && ($constructor = $s->value->record_call ?? null)) {
			foreach ($constructor->arguments as $argument) $this->projected_input_snapshot($argument);
		}
		return true;
	}

	/** The relay passes its existing readonly slots and returns through the caller's fresh result. */
	private function readonly_tail_relay(ast_return_statement $statement): bool
	{
		$body = $statement->parent;
		$call = $statement->value;
		if (!Generic_Policy::projected_locals() || $this->record || $this->collection
			|| !$this->element instanceof generic_parameter_type || !$this->element->promises(Generic_Capabilities::ELEMENT)
			|| $this->element->promises(Generic_Capabilities::INTEGER)
			|| !$body instanceof ast_function_body || !$body->parent->exported || count($body->statements) !== 1
			|| !$call instanceof ast_call_expression || $call->receiver !== null || isset($call->named)
			|| $statement->conversion() !== value_conversion::identity || !$call->has_direct_signature()
			|| !($callee = $call->function_def()) instanceof generic_call_binding) return false;
		$parameters = $callee->generic_family->declaration()->parameters;
		if (count($call->arguments) !== count($parameters)) return false;
		foreach ($call->arguments as $i => $argument) {
			if ($parameters[$i]->mode !== passing_mode::readonly_reference || $argument::class !== ast_name_expression::class
				|| !($local = $argument->local_binding()) instanceof ast_parameter_declaration
				|| $local->mode !== passing_mode::readonly_reference) return false;
		}
		return true;
	}
}
