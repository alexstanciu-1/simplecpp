<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks traversal sources and scoped iteration bindings.
 * Stage 3. Bind ordinary and symbolic loop elements under the same source stability proof.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::BORROWING)]
#[MigrationPending('M12')]
trait Preparation_Iteration
{
	/**
	 * Resolve produced types and ordinary assignments once; no iteration-dependent analysis or snapshots.
	 * Stage 3. Bind ordinary and symbolic loop elements under the same source stability proof.
	 */
	#[Migrated('M12')]
	#[Action('iterate')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_COLLECTION)]
	private function foreach_loop(ast_foreach_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function): int /** uint8 */
	{
		$this->value($statement->source_value);
		$this->retain_member_place($statement->source_value);
		$source_type = $statement->source_value->type_def();
		if ($source->flavor === flavor::php && !$statement->value instanceof ast_writable_element
			&& (($payload = Resolved_Value::implicit_nullable_payload($source_type)) instanceof native_sequence_type
				|| ($payload && (Collection_Roles::mask($payload) & Generic_Capabilities::COLLECTION))
				|| ($source_type instanceof nullable_owner_collection_type && $payload?->iteration() !== null)
				|| ($payload instanceof native_index_storage_type && $payload->collection_key() !== null && !$payload instanceof application_collection_type && $payload instanceof iterable_type))) {
			$statement->source_value->prepare_member_borrow();
			$source_type = $statement->source_value->member_type();
		}
		if ($source_type instanceof weak_identity_provider && $this->dependencies !== null) {
			$this->dependencies->use_weak_identity($this->owner);
		}
		$contract = Collection_Roles::methods($source_type);
		$weak_cache = $source_type instanceof record_type_definition && $source_type->application?->weak_cache;
		$projected = $weak_cache ? Collection_Roles::standard($source_type, Generic_Capabilities::ELEMENT_ACCESS)
			: $contract?->allows_element_access() === true;
		$positional = $contract?->supports(collection_operation::positional);
		$keyed = $weak_cache || $contract?->supports(collection_operation::keyed);
		$suspended = $function->is_async || ast_function_declaration::produces_iterator($function);
		$collection = null;
		$field_loop = false;
		if ($statement->value instanceof ast_writable_element) {
			$input = $statement->source_value;
			$field_loop = ($input instanceof ast_field_expression) && ($input->field_access === record_access::checked_shared)
				&& ($input->receiver instanceof ast_name_expression) && ($input->collection_output === null)
				&& self::checked_collection($source_type, $projected);
			$root = $field_loop ? $input->receiver : $input;
			$collection = $root instanceof ast_name_expression ? $root->local_binding() : null;
			$writable = $weak_cache ? Collection_Roles::standard($source_type, Generic_Capabilities::WRITABLE_ITERATION)
				: $contract?->allows_writable_iteration();
			if (!($collection instanceof ast_local_declaration || $collection instanceof ast_parameter_declaration)
				|| ast_writable_element::origin($collection) !== null || (!($source_type instanceof writable_iteration_type)
					&& !$writable) || $suspended) {
				throw new diagnostic($source, $statement->byte_start(), 'Writable foreach requires a named local or parameter of vector or hash type in a synchronous body');
			}
			if ($field_loop) Readonly_Access::write($input);
			else Readonly_Access::require_writable($input, $collection);
			$this->require_collection_available($statement, $collection);
		}
		$segment = $source_type instanceof segment_type && $source_type->key !== null;
		$type = $source_type->iteration();
		if ($source_type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()) {
			$capture = $suspended && $statement->source_value instanceof ast_name_expression
				? $statement->source_value->local_binding() : null;
			$producer = $capture instanceof ast_parameter_declaration && $function instanceof ast_function_declaration
				&& ast_function_declaration::produces_iterator($function) && ($iterator = $function->return_type_def()) instanceof generator_type_definition
				&& $iterator->admits_boxed_capture($function, $capture, $source_type)
				&& $statement->value::class === ast_produced_binding::class && !$statement->keys_only
				&& ($statement->key === null || $iterator->iteration_key_type()?->scalar_kind() === value_kind::string);
			if ($source->flavor !== flavor::php || ($suspended && !$producer) || !$statement->source_value instanceof ast_name_expression) {
				throw new diagnostic($source, $statement->byte_start(), 'Private boxed table traversal requires a named synchronous PHP-flavor collection');
			}
			if (inline_box_type_definition::has_private_string_keys() && !inline_box_type_definition::has_private_owned_text()
				&& $statement->key !== null) {
				throw new diagnostic($source, $statement->byte_start(), 'Boxed string-key profile currently supports value-only traversal');
			}
		}
		$statement->traversal(null, null, null);
		if ($weak_cache && ($suspended || $statement->value instanceof ast_writable_element)) {
			throw new diagnostic($source, $statement->byte_start(), 'Live weak-hash traversal requires synchronous by-value delivery');
		}
		if ($source_type instanceof record_type_definition && Collection_Roles::sparse_cursor($source_type)) {
			$input = $statement->source_value;
			if ($suspended) {
				$capture = $function->parameters[0] ?? null;
				$named = $input instanceof ast_name_expression && $input->local_binding() === $capture;
				$pinned = $input instanceof ast_field_expression && $input->receiver instanceof ast_name_expression
					&& $input->receiver->local_binding() === $capture && $capture?->type_def() instanceof shared_record_type_definition;
				if ($source->flavor !== flavor::php || !ast_function_declaration::produces_iterator($function) || $capture === null
					|| $capture->mode !== passing_mode::value || count($function->parameters) !== 1 || (!$named && !$pinned)) {
					throw new diagnostic($source, $input->byte_start(), 'Sparse cursor traversal requires a by-value input or its pinned shared field');
				}
			} elseif ($source->flavor !== flavor::php) {
				throw new diagnostic($source, $input->byte_start(), 'Sparse traversal requires the verified PHS provider');
			}

			$position = static function () use ($statement, $input): ast_collection_position {
				$position = new ast_collection_position($input->start, $input->end);
				$position->attach($statement);
				return $position;
			};
			$statement->traversal($this->collection_call($statement, $input, 'iteration_capacity', []),
				$this->collection_call($statement, $input, 'value_at', [$position()]),
				$statement->key === null ? null : $this->collection_call($statement, $input, 'key_at', [$position()]),
				$this->collection_call($statement, $input, 'next_live', [$position()]));
			$projected = true;
		} elseif ($weak_cache || $contract?->supports(collection_operation::iterate)) {
			$input = $statement->source_value;
			$standard = $projected && Collection_Roles::standard($source_type, 0);
			$pinned = $standard && ast_function_declaration::produces_iterator($function)
				&& $this->pinnable_collection($contract) && $input instanceof ast_field_expression
				&& $input->receiver instanceof ast_name_expression && $input->receiver->type_def() instanceof shared_record_type_definition
				&& isset($function->parameters[0]) && $input->receiver->local_binding() === $function->parameters[0];
			$named = $input instanceof ast_name_expression && $input->local_binding();
			if ((!$projected && (!$named || $source->flavor !== flavor::php))
				|| ($suspended && (!$standard || (!$pinned && !$named) || $input->type_def() !== $source_type))) {
				if ($function->is_async && $input instanceof ast_field_expression) {
					throw new diagnostic($source, $input->byte_start(),
						'This compiler version does not support foreach directly over collection field ' . $input->diagnostic_field() . ' in an async function');
				}
				throw new diagnostic($source, $input->byte_start(), 'Static traversal requires a synchronous named PHS collection');
			}
			$position = new ast_collection_position($input->start, $input->end);
			$position->attach($statement);
			$second = new ast_collection_position($input->start, $input->end);
			$second->attach($statement);
			$limit = $this->collection_call($statement, $input, $weak_cache ? 'cache_limit' : 'size', []);
			$item = $this->collection_call($statement, $input, $positional ? 'at' : 'value_at', [$position]);
			$key = ($statement->key || $statement->requires_key || $source->flavor === flavor::python) && $keyed ? $this->collection_call($statement, $input, 'key_at', [$second]) : null;
			if (ast_function_declaration::produces_iterator($function)) {
				foreach ([$item, $key] as $read) {
					if ($read && !Collection_Transport::matches('generator', 'reads', $read->type_def())) {
						throw new diagnostic($source, $input->byte_start(), 'Suspended collection traversal requires supported frame values');
					}
				}
			}
			$cursor = null;
			if ($weak_cache) {
				$after = new ast_collection_position($input->start, $input->end);
				$after->attach($statement);
				$selected = new ast_collection_position($input->start, $input->end);
				$selected->attach($statement);
				$cursor = new weak_cache_cursor_plan(
					$this->collection_call($statement, $input, 'cache_next', [$after]),
					$this->collection_call($statement, $input, 'cache_ordinal', [$selected]));
			}
			$statement->traversal($limit, $item, $key, cache_cursor: $cursor);
		}
		$python = $source->flavor === flavor::python;
		$paired = $python && $statement->key !== null;
		$hash = ($python || $statement->requires_key) && ($type instanceof key_iterable_type || $segment || $keyed);
		$statement->keys_only = $hash && !$paired;
		if (!$hash && ($paired || $statement->requires_key)) {
			throw new diagnostic($source, $statement->source_value->byte_start(),
				$paired ? 'Python items traversal requires a typed hash' : 'JS for-in requires a typed hash');
		}
		if ($python && !$hash && !$positional && !($source_type instanceof native_sequence_type || $source_type instanceof fixed_array_type || $source_type instanceof boxed_type_definition)) {
			throw new diagnostic($source, $statement->source_value->byte_start(), 'Python for requires a typed vector or hash, or a boxed collection');
		}
		if ($type === null && !$segment && !$statement->item_call) throw new diagnostic($source, $statement->source_value->byte_start(), 'Foreach requires an iterable collection');
		if ($suspended) {
			$receiver = $statement->source_value;
			if ($source_type instanceof generator_type_definition) {
				throw new diagnostic($source, $receiver->byte_start(), 'Nested cursor traversal is deferred');
			}
			while ($receiver instanceof ast_field_expression) $receiver = $receiver->receiver;
			if (!(($receiver instanceof ast_name_expression && $receiver->local_binding() !== null)
				|| $receiver instanceof ast_call_expression || $receiver instanceof ast_construction_expression
				|| ($function->is_async && $receiver instanceof ast_await_expression))) {
				throw new diagnostic($source, $receiver->byte_start(), 'Suspended foreach requires local storage, a temporary or a retained shared field');
			}
		}
		if (($method = $type?->iteration_method()) !== null) {
			Readonly_Access::write($statement->source_value, true);
			$this->dependencies?->watch($this->symbols->entry($method->symbol_key()), $this->owner);
		}
		$destination = $this->find_local($statement->value->short_name);
		if ($destination !== null) {
			$this->require_take_ready($statement, $destination);
			$this->require_collection_available($statement, $destination);
			if ($collection !== null || ast_writable_element::origin($destination) !== null) {
				throw new diagnostic($source, $statement->value->byte_start(), 'Writable foreach requires a fresh element binding');
			}
		}
		if ($segment && $destination !== null) throw new diagnostic($source, $statement->value->byte_start(), 'Hash segment traversal requires a fresh loop binding');
		Readonly_Access::require_writable($statement->value, $destination);
		if ($statement->item_call && !$projected && $destination) throw new diagnostic($source, $statement->value->byte_start(), 'Static traversal requires a fresh value binding');
		$output = ($statement->keys_only ? $statement->key_call : $statement->item_call)?->type_def() ?? ($segment ? ($statement->keys_only ? $source_type->key : $source_type->element)
			: ($statement->keys_only ? $type->iteration_key_type() : $type->iteration_value_type()));
		if ($weak_cache && !$statement->keys_only) $output = $output->payload->required;
		if ($output instanceof record_type_definition) {
			$this->dependencies?->watch($this->symbols->entry($output->declaration->symbol_key()), $this->owner);
			$this->reserve_array_bytes($output->array_bytes(), $statement->value);
		}
		if ($output instanceof fixed_array_type && $destination === null) $this->reserve_array_bytes($output->bytes, $statement->value);
		if ($collection === null && !$source_type instanceof generator_type_definition) $output->require_value_copy($statement->value);
		$statement->value->settle_type($output);
		$statement->destination = $destination ?? $statement->value;
		$statement->conversion = $statement->destination->type_def()->prepare_conversion($statement->value,
			$destination === null ? conversion_context::inference : conversion_context::assignment);
		if ($statement->item_call && $destination) $statement->prepare_delivery($destination);
		$storage_entry = $this->unavailable;
		if ($destination !== null) unset($this->unavailable[$destination->storage_id()]);
		$this->forget_values();
		$this->local_frames[] = [];
		try {
			if ($destination === null) $this->local_frames[count($this->local_frames) - 1][$statement->value->short_name] = $statement->value;
			if ($statement->key !== null) {
				$key_type = $statement->item_call ? ($statement->key_call?->type_def() ?? ($positional ? $contract->key : null))
					: ($segment ? $source_type->key : $type->iteration_key_type());
				if ($key_type === null) throw new diagnostic($source, $statement->key->byte_start(), 'Foreach key binding is unavailable for this traversal');
				$key_type->require_value_copy($statement->key);
				$statement->key->settle_type($key_type);
				$this->local_frames[count($this->local_frames) - 1][$statement->key->short_name] = $statement->key;
			}
			$this->local_frames[] = [];
			$outer_loop = $this->loop;
			$this->loop = $statement;
			if ($collection !== null) {
				$outer_collections = $this->iterated_collections;
				$this->guard_iteration_source($collection, $function);
			}
			try {
				$completion = $this->sequence($statement->body->statements, $source, $target, $function);
				if ($field_loop) Iteration_Observation::protect_field($statement, $this->owner, $this->dependencies);
				if ($projected && !$weak_cache && !$suspended
					&& Iteration_Observation::eligible($statement)) $statement->borrow_read();
			}
			finally {
				if ($collection !== null) $this->iterated_collections = $outer_collections;
				$this->loop = $outer_loop;
				array_pop($this->local_frames);
			}
		}
		finally {
			array_pop($this->local_frames);
		}
		$this->forget_values();
		if ($this->outward !== []) $this->arriving($statement);
		$this->unavailable = $storage_entry;
		$this->storage_transfer_state($statement);
		$this->storage_transfer_state($statement, true);
		return ($completion & (statement_completion::returns | statement_completion::throws)) | statement_completion::fallthrough;
	}

	/** A caller can supply the same slot through multiple reference parameters or lexical captures. */
	private function guard_iteration_source(ast_local_binding $source, statement_return_target $function): void
	{
		$this->iterated_collections[$source->storage_id()] = true;
		if (!Storage_Origin::borrows_mutably($source)) return;
		$inputs = $function instanceof ast_lambda_expression ? [...$function->parameters, ...$function->captures] : $function->parameters;
		foreach ($inputs as $peer) {
			if ($peer instanceof ast_parameter_declaration && $peer->mode === passing_mode::readonly_reference) continue;
			if (Storage_Origin::relation($source, $peer) !== storage_relation::disjoint && $peer->type_def() === $source->type_def()) {
				$this->iterated_collections[$peer->storage_id()] = true;
			}
		}
	}
}
