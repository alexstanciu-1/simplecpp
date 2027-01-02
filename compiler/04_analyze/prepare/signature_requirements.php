<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select the initial binder positions and finalize the ordered obligations of a prepared body.
 * Stage 3. Collect demands from settled callable signatures and defer convention selection to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OPERATIONS)]
#[MigrationPending('M04')]
trait Signature_Requirements
{
	/** METHODS */
	/** Only top-level statements can participate in these frame optimizations. */
	public function scratch_statement(ast_statement $statement): void
	{
		if (Generic_Policy::projected_locals()) $this->scratch->statement($statement, $this->binders);
	}

	/** Prove the address convention before any concrete use. */
	public function summary(ast_function_declaration $fn): ?shared_generic_plan
	{
		$table = native_index_layout::of($this->collection) === native_index_layout::table;
		$ranges = $this->ranges($this->binders, $fn->return_type_def());
		// A cast may be the only use of a binder. Bind its descriptor after the
		// body has settled the record, whole-value or single-provider convention.
		foreach ($this->cast_providers as [$type, $cast]) {
			$binder = $type ? Physical_Storage::symbolic($type, $this->binders) : null;
			if (!$binder?->integer() || !is_int($binder->slot)
				|| ($this->record ? !$this->record->require_type($binder->parameter, $this->binders)
					: !$this->whole && $binder->parameter !== $this->element))
				return Generic_Routes::unavailable($cast, 'element.cast_provider', __METHOD__, __LINE__);
			if (!$this->record) $this->storage($binder->slot);
		}
		// A cancelling finalizer needs a guarded pending result before the caller can own it.
		$ordinary = $this->record && operation_requirements::ordinary_result($fn->return_type_def(), $this->saved_return);
		if ($this->saved_return && !$ordinary && !$this->record?->initializes_owner() && !$fn->return_type_def()->has_scalar_storage_effects()
			&& $fn->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::unavailable($fn, 'element.pending_result', __METHOD__, __LINE__);
		$writes = $this->writes;
		$destinations = [];
		foreach ($fn->parameters as $i => $p) {
			if (!isset($writes[$i])) continue;
			if ($this->record && $p->ordinary_storage()) {
				unset($writes[$i]);
				continue;
			}
			if ($p->mode !== passing_mode::reference) continue;
			if ($this->record && record_projection::fixed_reference($p) !== null) {
				unset($writes[$i]);
				continue;
			}
			$slot = array_search($p->type_def(), $this->binders, true);
			if ($slot === false) return Generic_Routes::unavailable($p, 'element.destination_binding', __METHOD__, __LINE__);
			// Free hash bodies bind their value descriptor first regardless of generic argument order.
			$destinations[$i] = !$this->record && $table ? 0 : $slot;
			unset($writes[$i]);
		}
		if ($this->record) {
			foreach ($this->iteration_keys as $id => $_) {
				if ($this->record->reads_binding($id)) $this->key_snapshot = true;
			}
			if (($this->insertion || $this->replacement) && Generic_Policy::compact_buffers() && ($tail = Last_Use_Transfer::terminal_buffer_write($fn->body()))) {
				$tail->parent->prepare_delivery($this->record->request_transfer($tail->receiver->type_def()->element_type, $this->binders));
			}
			if ($this->key_snapshot) foreach ($this->iteration_keys as $type) {
				if (!$this->record->require_type($type, $this->binders)) return Generic_Routes::unavailable($fn, 'element.iteration_key_snapshot', __METHOD__, __LINE__);
			}
			foreach ($writes as $i => $_) {
				$type = $fn->parameters[$i]->type_def();
				if (!$type instanceof generic_parameter_type) continue;
				$slot = Physical_Storage::binding_position($type, $this->binders);
				if ($slot === null) return Generic_Routes::unavailable($fn->parameters[$i], 'element.parameter_snapshot', __METHOD__, __LINE__);
				$this->record->snapshot($slot);
				$this->scratch->reserve();
			}
			if ($fn->is_async || $fn->returns_reference || !$this->record->finish($fn, $this->binders, $this->entries, $ordinary))
				return Generic_Routes::unavailable($fn, 'element.record_signature', __METHOD__, __LINE__);
			$places = $this->scratch->slots;
			if (Generic_Policy::projected_locals() && !$this->record->initializes_owner()) {
				$places -= $this->scratch->reusable_receiver_places();
			}
			if (!shared_scratch::fits($places)) {
				$bytes = $places * shared_scratch::SLOT_BYTES;
				$context = "$places scratch slots require at least $bytes bytes, exceeding the " . shared_scratch::FRAME_BYTES . '-byte shared frame';
				return Generic_Routes::unavailable($fn, 'element.record_scratch', __METHOD__, __LINE__, $context);
			}
			$this->record->reserve_snapshots($places, $this->scratch->staged_iteration && $fn->return_type_def()->return_behavior() === return_behavior::no_value);
			$index = array_search($fn->return_type_def(), $this->binders, true);
			return new shared_generic_plan(($fn->generic_method_origin ?? $fn)->name(), array_fill(0, count($this->record->places), 0),
				is_int($index) ? $index : null, false, [], edges: $this->edges, cost: $this->cost, replacement: $this->replacement, writes: $writes, destinations: $destinations,
				collection: match (true) {
					$table => generic_collection_projection::table,
					$this->collection instanceof sparse_buffer_type_definition => generic_collection_projection::sparse,
					$this->collection instanceof dense_storage_type => generic_collection_projection::dense,
					default => null,
				}, removal: $this->removal, insert: $this->insertion, key_snapshot: $this->key_snapshot,
				equality: $this->equality, fixed_result: Physical_Storage::direct_field_word($fn->return_type_def()), record: $this->record, ranges: $ranges,
				ordinary_result: $ordinary ? $fn->return_type_def()->name : null);
		}
		if ($this->whole) {
			if ($fn->is_async || $fn->returns_reference || $this->equality
				|| !shared_scratch::fits($this->scratch->slots, shared_scratch::ALIGNMENT_PADDING))
				return Generic_Routes::unavailable($fn, 'element.whole_signature', __METHOD__, __LINE__);
			$inputs = $shapes = [];
			foreach ($fn->parameters as $parameter) {
				$i = array_search($parameter->type_def(), $this->binders, true);
				if ($i === false && $parameter->mode === passing_mode::value
					&& Physical_Storage::direct_field_word($parameter->type_def())) {
					$inputs[] = -1;
					continue;
				}
				if ($i === false || ($parameter->mode === passing_mode::reference && !$parameter->type_def() instanceof generic_parameter_type))
					return Generic_Routes::unavailable($parameter, 'element.whole_parameter', __METHOD__, __LINE__);
				$inputs[] = $i;
				if ($i >= count($fn->generic_arguments)) $shapes[$i] = $parameter->type_def()->name;
			}
			$result = array_search($fn->return_type_def(), $this->binders, true);
			if ($result === false && !$fn->return_type_def()->signed_word_scalar() && $fn->return_type_def()->return_behavior() !== return_behavior::no_value)
				return Generic_Routes::unavailable($fn, 'element.whole_result', __METHOD__, __LINE__);
			if ($shapes && $this->writes) return Generic_Routes::unavailable($fn, 'element.whole_write', __METHOD__, __LINE__);
			// A single binder used only for copies can retain the ordinary Element convention.
			$single = !$shapes && !$this->edges && $result !== false && array_all($this->required, static fn($i) => $i === $result);
			$plan = new shared_generic_plan($fn->name(), $inputs, $result === false ? null : $result,
				$this->worker_values && array_all($fn->parameters, static fn($p) => $p->mode === passing_mode::value), $shapes,
				$this->required, $this->scratch->slots, $this->edges, $this->cost, storage_only: !$this->replacement, fixed_result: $result === false, replacement: $this->replacement, writes: $writes, whole: !$single, destinations: $destinations, relay_slots: $this->relay_slots, ranges: $ranges);
			$this->scratch->prepare_named_staging($fn, $plan, $this->binders);
			return $plan;
		}
		$type = $this->element;
		$binders = array_values($fn->generic_arguments);
		$result = array_search($type, $binders, true);
		if ($result === false && $table && $type === $this->collection->collection_element()) $result = count($binders) + 1;
		if ($result === false || !$type->supports_value_copy()) return Generic_Routes::unavailable($fn, 'element.copy_binding', __METHOD__, __LINE__);
		$inputs = $callbacks = [];
		$worker = $this->worker_values;
		foreach ($fn->parameters as $index => $p) {
			$callback = $p->type_def();
			if ($callback instanceof callback_type_definition) {
				if ($p->mode !== passing_mode::value || count($callback->inputs) !== 1 || $callback->reference_origin !== null
					|| $callback->variadic_slot !== null || (!$callback->result instanceof generic_parameter_type && !$callback->result->signed_word_scalar()))
					return Generic_Routes::unavailable($p, 'element.callback_signature', __METHOD__, __LINE__);
				$borrow = $callback->input_mode(0) !== passing_mode::value;
				if ($borrow && $this->collection ? $callback->inputs[0] !== $this->collection
					: !in_array($callback->inputs[0], $binders, true))
					return Generic_Routes::unavailable($p, 'element.callback_input', __METHOD__, __LINE__);
				$callbacks[$index] = $borrow;
				$inputs[] = count($binders) + 1 + $index;
				continue;
			}
			if ($this->collection && $p->type_def() === $this->collection && $p->mode !== passing_mode::value) {
				$inputs[] = count($binders);
				$worker = false;
				continue;
			}
			if ($p->mode === passing_mode::reference
				&& $p->type_def() !== $type && !self::has_callback($fn)) return Generic_Routes::unavailable($p, 'element.reference_parameter', __METHOD__, __LINE__);
			if ($p->mode !== passing_mode::value) $worker = false;
			$slot = array_search($p->type_def(), $binders, true);
			// A fixed text key travels by address, just like a symbolic key. Scalar controls stay words.
			if ($slot === false && $table
				&& $p->type_def() === $this->collection->collection_key() && $p->type_def()->scalar_kind() === value_kind::string) $slot = count($binders) + 1;
			if ($slot === false && ($p->mode !== passing_mode::value ||
				!Physical_Storage::direct_field_word($p->type_def()))) return Generic_Routes::unavailable($p, 'element.parameter_type', __METHOD__, __LINE__);
			$inputs[] = $slot === false ? -1 : $slot;
		}
		if ($callbacks || $this->vector_output) {
			$output = $this->vector_output?->collection_element() ?? $fn->return_type_def();
			$slot = array_search($output, $binders, true);
			$fixed = $callbacks && !$this->vector_output && $output->signed_word_scalar();
			if (($slot === false && !$fixed) || ($this->edges && (!$callbacks || $this->collection || $this->vector_output))
				|| $this->replacement || $this->equality || $this->slot_access || $this->removal
				|| ($this->vector_output && $output->promises(Generic_Capabilities::INTEGER))
				|| !shared_scratch::fits($this->scratch->slots) || $table) return Generic_Routes::unavailable($fn, 'element.callback_or_vector_plan', __METHOD__, __LINE__);
			foreach ($callbacks as $i => $_) if ($fn->parameters[$i]->type_def()->result !== $output)
				return Generic_Routes::unavailable($fn->parameters[$i], 'element.callback_result', __METHOD__, __LINE__);
			$kind = $this->collection ? ($this->scratch->slots === 0 ? generic_collection_projection::header : generic_collection_projection::dense) : null;
			return new shared_generic_plan($fn->name(), $inputs, $this->vector_output ? count($binders) : ($fixed ? null : $slot),
				false, [], fixed_result: $fixed, required: $this->required, edges: $this->edges, cost: $this->cost, collection: $kind, callbacks: $callbacks, vector_output: $this->vector_output !== null, ranges: $ranges);
		}
		// Header operations never materialize an element. Isolated stores can still use a retained slot provider.
		$observation = !$this->slot_access && !$this->scratch->slots && !in_array($result, $inputs, true) && $fn->return_type_def() !== $type;
		$header = $this->collection instanceof dense_storage_type && $observation;
		$return = $fn->return_type_def();
		$optional = value_projection::resolve($return) === value_projection::nullable && $return->operand_payload()->signed_word_scalar();
		if ($this->collection && !$optional && $return !== $type && !Physical_Storage::direct_field_word($return)
			&& $return->return_behavior() !== return_behavior::no_value) return Generic_Routes::unavailable($fn, 'element.collection_result', __METHOD__, __LINE__);
		if (!shared_scratch::fits($this->scratch->slots)) return Generic_Routes::unavailable($fn, 'element.scratch_limit', __METHOD__, __LINE__);
		$plan = new shared_generic_plan($fn->name(), $inputs, $result, $worker, [],
			ranges: $ranges, relay_slots: $this->relay_slots, snapshots: $this->collection ? 0 : $this->scratch->slots, edges: $this->edges, cost: $this->cost,
			buffer: $this->buffer_layout, inline_buffer: Generic_Policy::projected_locals()
				&& $this->collection instanceof buffer_type_definition && $this->collection->inline > 0, stride: $this->slot_access || $this->traversal, entry: (bool)$this->entries,
			equality: $this->equality, optional: $optional, presence: $this->presence, table_only: $table && $observation && !$this->edges,
			storage_only: !$this->collection && !$this->replacement && !$type->promises(Generic_Capabilities::INTEGER),
			fixed_result: $fn->return_type_def() !== $type, removal: $this->removal, insert: $this->insertion, replacement: $this->replacement, writes: $writes, destinations: $destinations, key_snapshot: $this->key_snapshot,
			collection: match (true) {
				$header => generic_collection_projection::header,
				$table => generic_collection_projection::table,
				$this->collection instanceof dense_storage_type => $this->collection->element_type === $type ? generic_collection_projection::dense : generic_collection_projection::rows,
				default => null,
			});
		$this->scratch->prepare_named_staging($fn, $plan, $this->binders);
		return $plan;
	}

	/** STATIC METHODS */
	private static function nullable_word(type_definition $type): bool
	{
		return Resolved_Value::implicit_nullable_payload($type)?->signed_word_scalar() ?? false;
	}

	public static function has_destination(ast_function_declaration $fn): bool
	{
		return array_any($fn->parameters, static fn($p) => $p->mode === passing_mode::reference && $p->type_def() instanceof generic_parameter_type);
	}

	/**
	 * Keep binder identity while the ordinary body is being prepared.
	 * Stage 3. Collect demands from settled callable signatures and defer convention selection to lowering.
	 */
	#[Action('signature_requirements')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_SIGNATURE)]
	public static function begin(ast_function_declaration $fn): ?self
	{
		$collection = self::receiver($fn);
		$callback = self::has_callback($fn);
		$result = $fn->return_type_def();
		if ($callback ? !self::compact_callbacks($fn, $collection) : record_projection::applies($fn, $collection)) {
			$binders = record_projection::body_binders($fn);
			foreach ($fn->parameters as $parameter) {
				$type = $parameter->type_def();
				if ($parameter->mode === passing_mode::value) continue;
				if (native_index_layout::of($type) === native_index_layout::table && Generic_Capabilities::symbolic($type))
					return new self($type->collection_element(), $binders, $type, new record_projection());
				if ($type instanceof dense_storage_type && $type->element_type instanceof generic_parameter_type)
					return new self($type->element_type, $binders, $type, new record_projection());
			}
			return new self($result, $binders, null, new record_projection());
		}
		$binders = array_values($fn->generic_arguments);
		$layout = native_index_layout::of($collection);
		// Nested vectors operate on the inner binder. A table instead binds its actual value position.
		$element = match (true) {
			$collection instanceof buffer_type_definition => $collection->element_type,
			$layout === native_index_layout::table => $collection->collection_element(),
			$collection !== null, $result->signed_word_scalar() && $callback => $binders[0],
			count($binders) === 1 && ($result->scalar_kind() === value_kind::boolean || $result->return_behavior() === return_behavior::no_value
				|| ($result->signed_word_scalar() && $binders[0]->promises(Generic_Capabilities::INTEGER))) => $binders[0],
			default => $result,
		};
		$contract = new self($element, $binders, $collection);
		if ($layout === native_index_layout::dense && native_index_layout::of($result) === native_index_layout::dense
			&& in_array($result->collection_element(), $binders, true) && ($result !== $collection || $callback)) {
			$contract->vector_output = $result;
			return $contract;
		}
		$contract->whole = generic_call_binding::collection($result)
			|| (!$collection && count($binders) > 1 && self::has_destination($fn) && !$callback)
			|| (!$collection && $result->signed_word_scalar() && !$element instanceof generic_parameter_type)
			|| (!$collection && $result instanceof generic_parameter_type && !$result->promises(Generic_Capabilities::INTEGER)
				&& array_all($fn->parameters, static fn($p) => $p->type_def() instanceof generic_parameter_type
					|| Physical_Storage::direct_field_word($p->type_def()))
				&& array_any($fn->parameters, static fn($p) => $p->mode === passing_mode::value && $p->type_def() instanceof generic_parameter_type && $p->type_def() !== $result));
		if ($contract->whole) {
			foreach ($fn->parameters as $p) {
				$type = $p->type_def();
				if (generic_call_binding::collection($type) && !in_array($type, $contract->binders, true)) $contract->binders[] = $type;
			}
			return $contract;
		}
		// A compact copy worker cannot relay independent comparison providers.
		// Integer comparisons already use the binder's width-aware read.
		$compact = $element instanceof generic_parameter_type && $element->supports_value_copy()
			&& (!$element->promises(Generic_Capabilities::EQUALITY) || $element->promises(Generic_Capabilities::INTEGER));
		if (!$collection && !$callback && Generic_Policy::projected_locals() && !$compact)
			return new self($result, $binders, null, new record_projection());
		return $collection || $element instanceof generic_parameter_type ? $contract
			: Generic_Routes::unavailable($fn, 'element.no_element', __METHOD__, __LINE__);
	}

	/** A compact adapter shares its result convention with the body and cannot carry independent fixed places. */
	private static function compact_callbacks(ast_function_declaration $fn, ?type_definition $collection): bool
	{
		foreach ($fn->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($type instanceof callback_type_definition) {
				if ($type->result !== $fn->return_type_def() || record_projection::fixed_reference($parameter)) return false;
			} elseif ($type !== $collection && !$type instanceof generic_parameter_type
				&& !Physical_Storage::direct_field_word($type)) return false;
			elseif ($type instanceof generic_parameter_type && !$type->supports_value_copy()) return false;
		}
		return true;
	}

	private static function has_callback(ast_function_declaration $fn): bool
	{
		return array_any($fn->parameters, static fn($p) => $p->type_def() instanceof callback_type_definition
			&& !record_projection::fixed_reference($p));
	}

	/** Only the single-collection convention fixes its borrowed header at input zero.
	 * Method receivers and independent collection inputs use declaration-ordered places. */
	public static function receiver(ast_function_declaration $fn): ?type_definition
	{
		$first = $fn->parameters[0] ?? null;
		if (!$first || $first->mode === passing_mode::value) return null;
		$type = $first->type_def();
		$args = array_values($fn->generic_arguments);
		if ($type instanceof buffer_type_definition && in_array($type->element_type, $args, true)) return $type;
		if ($type instanceof dense_storage_type && $type->element_type === ($args[0] ?? null)
			&& (count($args) === 1 || self::has_callback($fn) || native_index_layout::of($fn->return_type_def()) === native_index_layout::dense)) return $type;
		$layout = native_index_layout::of($type);
		if ($layout === native_index_layout::dense) {
			$row = $type->collection_element();
			return native_index_layout::of($row) === native_index_layout::dense && $args === [$row->collection_element()] ? $type : null;
		}
		if ($layout === native_index_layout::table && $type->supports_standard_projection()) {
			$key = $type->collection_key();
			$value = $type->collection_element();
			$bound_key = in_array($key, $args, true);
			$bound_value = in_array($value, $args, true);
			if (($bound_key && ($bound_value || !Generic_Capabilities::symbolic($value)))
				|| ($bound_value && !Generic_Capabilities::symbolic($key))) return $type;
		}
		return null;
	}
}
