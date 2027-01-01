<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/record_projection.php';
require_once __DIR__ . '/operation_requirements.php';

/** Store ordered substitutions independently of the declarations owned by this generation. */
final class generic_call_edge
{
	/** PROPERTIES */
	/** @var array<int|string,true> Closed types without a physical position in the caller. */
	public private(set) array $unbound = [];
	/** A fully bound free call obtains its own providers, independent of the enclosing binders. */
	public private(set) bool $closed;
	/** @var array<int,type_definition> Concrete integer arguments discharge the callee's range checks locally. */
	public private(set) array $integers = [];
	/** @var ?array<int,array<int,integer_range_requirement>> Archive requirements located at this call. */
	public private(set) ?array $imported_ranges = null;
	/** @var array<int|string,int|string> Binder positions or canonical closed and composed arguments. */
	public private(set) array $arguments;
	public private(set) string $target;
	/** Borrowed only while resolving the local summary. Published edges retain positions alone. */
	public private(set) ?generic_call_binding $binding;

	/** CONSTRUCTOR */
	/** @param list<type_definition> $binders @param list<int|string|null> $inputs
	 * @param array<int,int|string> $tables Callee argument positions mapped to caller parameters or receiver fields. */
	public function __construct(ast_call_expression $site, generic_call_binding|ast_function_declaration $call, array $binders, public private(set) bool $collection, public private(set) array $inputs = [], public private(set) bool $same_receiver = false,
		public private(set) array $tables = [])
	{
		$this->closed = $call instanceof generic_call_binding && $call->closed();
		$this->binding = Generic_Policy::projected_locals() && $call instanceof generic_call_binding ? $call : null;
		$this->target = $call instanceof generic_call_binding ? $call->name()
			: ($call->generic_method_origin ?? $call->generic_origin)->name();
		$arguments = [];
		foreach (record_projection::body_binders($call) as $key => $type) {
			$slot = Physical_Storage::binding_position($type, $binders);
			if ($slot === null) $this->unbound[$key] = true;
			if (is_int($key) && !is_int($slot) && type_registry::is_integer_provider($type)) $this->integers[$key] = $type;
			$arguments[$key] = $slot ?? $type->name;
		}
		$this->arguments = $arguments;
		if ($call instanceof generic_call_binding && $call->generic_family->declaration() instanceof library_generic) {
			foreach ($call->shared_plan->ranges as $slot => $requirements) {
				foreach ($requirements as $value => $requirement)
					$this->imported_ranges[$slot][$value] = $requirement->at($site);
			}
		}
	}

	/** METHODS */
	/** Freeze the ordered mapping on the generation's copy of this edge.
	 * @param array<int|string,type_definition> $binders */
	public function settle(array $binders): bool
	{
		foreach ($this->binding?->temporary_types ?? [] as $key => $type) {
			$position = Physical_Storage::binding_position($type, $binders);
			if ($position === null) return false;
			$this->arguments[$key] = $position;
		}
		$this->binding = null;
		return true;
	}
}

/** Check physical obligations without building a second executable representation. */
final class Element_Contract implements prepared_input_collector
{
	/** PROPERTIES */
	private ?native_index_storage_type $vector_output = null;
	private bool $whole = false;
	private bool $worker_values = true;
	/** @var array<int,true> Body-local ordinals whose complete row lives in a descriptor snapshot. */
	private array $row_snapshots = [];
	private operation_requirements $requirements;
	private int $cost = 0;
	private bool $replacement = false;
	/** @var array<int,true> Symbolic table types with writes in this body. */
	private array $entries = [];
	private bool $insertion = false;
	private bool $slot_access = false;
	private bool $buffer_layout = false;
	private bool $traversal = false;
	private bool $removal = false;
	private bool $key_snapshot = false;
	/** @var array<int,type_definition> Hash iteration keys in this preparation. */
	private array $iteration_keys = [];
	private bool $equality = false;
	private bool $presence = false;
	private bool $saved_return = false;

	/** CONSTRUCTOR */
	/** @param list<type_definition> $binders */
	private function __construct(private type_definition $element, private array $binders, private ?type_definition $collection, private ?record_projection $record = null)
	{
		$this->requirements = new operation_requirements();
	}

	/** METHODS */
	/** Observe applied values during ordinary preparation, before their consuming statement. */
	public function owner_use(type_definition $type): void
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof record_type_definition
			|| !Physical_Storage::owner_offsets($type) || Physical_Storage::binding_position($type, $this->binders) !== null) return;
		if (!$this->record && ($this->collection || $this->requirements->edges || $this->vector_output)) return;
		$this->whole = false;
		$this->record ??= new record_projection();
		$this->record->temporary($type, $this->binders);
		$this->record->owner($type, $this->binders);
	}

	/** Track storage obligations on canonical binders and composed parameter types. */
	private function storage(ast_expression $value): bool
	{
		$type = $value->type_def();
		if ($type->signed_word_scalar() && !$value instanceof ast_call_expression) return $this->expression($value);
		if ($value instanceof ast_name_expression) {
			$slot = array_search($type, $this->binders, true);
			if ($slot === false || !$value->local_binding() instanceof ast_local_binding)
				return Generic_Routes::decline($value, 'element.storage_binding', __METHOD__, __LINE__);
			$this->requirements->storage($slot);
			return true;
		}
		if (!$value instanceof ast_call_expression) return Generic_Routes::decline($value, 'element.storage_value', __METHOD__, __LINE__);
		if ($value->ordinary_dispatch() || $value->ordinary_receiver()) return $this->expression($value);
		if (!$value->has_direct_signature()
			|| !($call = $value->implementation()) instanceof generic_call_binding) return Generic_Routes::decline($value, 'element.storage_value', __METHOD__, __LINE__);
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($value->arguments) !== count($parameters)) return Generic_Routes::decline($value, 'element.storage_arity', __METHOD__, __LINE__);
		$inputs = [];
		foreach ($value->arguments as $i => $argument) {
			$j = $value->named->slots[$i] ?? $i;
			if ($call->closed() || ($parameters[$j]->mode === passing_mode::value && Physical_Storage::direct_field_word($parameters[$j]->type_def())
				&& $argument->type_def() === $parameters[$j]->type_def() && $value->conversion($i) === value_conversion::identity)) {
				if (!$this->expression($argument)) return false;
				$inputs[$j] = -1;
				continue;
			}
			$slot = array_search($argument->type_def(), $this->binders, true);
			if ($slot === false || $argument->type_def() !== $call->parameter_type($j)
				|| $value->conversion($i) !== value_conversion::identity || !$argument instanceof ast_name_expression
				|| !$argument->local_binding() instanceof ast_local_binding) return Generic_Routes::decline($argument, 'element.storage_argument', __METHOD__, __LINE__);
			if ($parameters[$j]->mode === passing_mode::reference) {
				if (!$argument->type_def() instanceof generic_parameter_type) return Generic_Routes::decline($argument, 'element.storage_reference', __METHOD__, __LINE__);
				if ($argument->local_binding() instanceof ast_parameter_declaration) $this->requirements->write_parameter($argument->local_binding());
			}
			$inputs[$j] = $slot;
			if ($parameters[$j]->mode === passing_mode::value) {
				$this->requirements->relay($slot);
				$this->requirements->storage($slot);
				$this->requirements->scratch->reserve();
			}
		}
		ksort($inputs);
		$this->requirements->call(new generic_call_edge($value, $call, $this->binders, false, $inputs));
		return true;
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
		if ($key === null) return $e->type_def()->signed_word_scalar() && $this->expression($e);
		if ($e->type_def() !== $key) return false;
		if ($this->record && $e instanceof ast_field_expression) return $this->expression($e);
		if (!$e instanceof ast_name_expression) return false;
		if ($e->local_binding() instanceof ast_parameter_declaration) return true;
		if (!$e->local_binding() instanceof ast_produced_binding) return false;
		$this->key_snapshot = true;
		return true;
	}

	/** Restrict physical operations to prepared collection members and exact value transfers. */
	private function operation(ast_call_expression $call): bool
	{
		if (!$this->collection || isset($call->named)) return false;
		if (!$call->runtime_binding() && !$call->cardinality) return false;
		if (!$call->receiver) {
			if (!$call->cardinality || count($call->arguments) !== 1) return false;
			return $this->receiver_name($call->arguments[0]);
		}
		if (!$this->receiver_name($call->receiver)) return false;
		$receiver = $call->receiver->type_def();
		$args = $call->arguments;
		if ($call->name === 'remove') $this->removal = true;
		if (in_array($call->name, ['has', 'remove'], true)) return count($args) === 1 && $this->index($args[0], $receiver);
		if ($receiver instanceof buffer_type_definition) {
			if ($this->record && $call->runtime_binding()?->is_reference(0)) $this->record->write_receiver();
			if (in_array($call->name, ['capacity', 'initialized_count'], true)) {
				if (!$receiver->inline) return !$args;
				if ($this->record) return !$args && $this->record->require_buffer($receiver->element_type, $this->binders, Generic_Policy::projected_locals());
				$this->buffer_layout = true;
				return !$args;
			}
			if ($call->name === 'compare_range') {
				return $this->index($args[0], $receiver) && $this->receiver_name($args[1])
					&& $this->index($args[2], $receiver) && $this->index($args[3], $receiver);
			}
			if (Generic_Policy::compact_buffers()) {
				if ($this->record) {
					if (!$this->record->require_buffer($receiver->element_type, $this->binders,
						Generic_Policy::projected_locals() && $receiver->inline > 0)) return false;
				} else $this->buffer_layout = true;
			}
			if ($call->name === 'clear' || $call->name === 'reset') return !$args;
			if ($call->name === 'copy_from' || $call->name === 'grow_and_copy_from') {
				$i = $call->name === 'copy_from' ? 0 : 1;
				return (!$i || $this->index($args[0], $receiver)) && $this->index($args[$i], $receiver)
					&& $this->receiver_name($args[$i + 1]) && $this->index($args[$i + 2], $receiver)
					&& $this->index($args[$i + 3], $receiver);
			}
			$append = $call->name === 'construct_next';
			if (!$append && !$this->index($args[0], $receiver)) return false;
			if (in_array($call->name, ['grow_to', 'compact', 'truncate', 'erase'], true)) return true;
			$this->slot_access = true;
			if ($this->record && !$this->record->require_slot($receiver->element_type, $this->binders)) return false;
			if ($call->name === 'read_initialized') return true;
			if ($append || $call->name === 'construct_repeated') $this->insertion = true;
			else $this->replacement = true;
			$input = $args[$append ? 0 : 1];
			return $input->type_def() === $receiver->element_type && $this->delivery($input);
		}
		if (native_index_layout::of($receiver) !== native_index_layout::dense) return false;
		if ($call->name === 'resize') {
			$this->insertion = true;
			if ($this->record && !$this->record->require_slot($receiver->collection_element(), $this->binders)) return false;
			$this->slot_access = true;
		}
		return match ($call->name) {
			'capacity', 'clear', 'compact' => !$args,
			'reserve' => count($args) === 1 && $this->index($args[0], $receiver),
			'resize' => count($args) === 2 && $this->index($args[0], $receiver) && $args[1]->type_def() === $receiver->collection_element() && $this->delivery($args[1]),
			default => false,
		};
	}

	/** Owned iteration materializes one descriptor-sized result for an abstract Element. */
	private function reserve_iteration_result(type_definition $type): bool
	{
		$position = Physical_Storage::binding_position($type, $this->binders);
		if ($position === null || !$this->record->require_type($type, $this->binders)) return false;
		$this->requirements->scratch->reserve();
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

	/** Consume a settled statement in the original preparation traversal. */
	public function observe(ast_statement $s): bool
	{
		++$this->cost;
		if ($s instanceof ast_discard_statement) return $this->expression($s->value);
		if ($s instanceof ast_storage_write && isset($s->selected)) {
			$selection = $s->selected;
			if (!$this->expression($selection)) return false;
			if (isset($s->branches) && !$selection instanceof prepared_mutation) {
				foreach (Preparation::destination_leaves($selection) as $leaf) {
					if ($leaf instanceof ast_field_expression) {
						if (!$leaf->ordinary_storage() && !($this->record && $this->projected_member($leaf, write: true))) return false;
						continue;
					}
					if (!$leaf instanceof ast_name_expression || !($local = $leaf->local_binding()) instanceof ast_local_binding)
						return Generic_Routes::decline($leaf, 'element.destination_provider', __METHOD__, __LINE__);
					if ($local instanceof ast_parameter_declaration) $this->requirements->write_parameter($local);
				}
			}
			$this->replacement = true;
			if ($s instanceof ast_update_statement) return true;
			$this->requirements->scratch->reserve();
			return $this->delivery($s->value);
		}
		if ($s instanceof ast_return_statement && $s->value && $s->conversion() === value_conversion::integer_checked)
			$this->requirements->constant_range($s->value, null);
		if ($s::class === ast_local_declaration::class && $s->initialization() === value_conversion::integer_checked)
			$this->requirements->constant_range($s->initializer, $s->type_def());
		if ($s instanceof ast_return_statement && $this->readonly_tail_relay($s)) {
			$this->whole = true;
			return $this->storage($s->value);
		}
		if ($s::class === ast_local_declaration::class) {
			if ($s->ordinary_storage) {
				if (!Mt_Rules::worker_local($s)) $this->worker_values = false;
				return !$s->collect_initializer || $this->delivery($s->initializer);
			}
			$this->owner_use($s->type_def());
		}
		if (!$this->record && Generic_Policy::projected_locals()) {
			$local = match (true) {
				$s::class === ast_local_declaration::class => $s,
				$s::class === ast_assignment_statement::class && !$s->value instanceof ast_name_expression => $s->local_def(),
				default => null,
			};
			if ($local?->type_def() instanceof generic_parameter_type) {
				$slot = Physical_Storage::binding_position($local->type_def(), $this->binders);
				if (is_int($slot)) $this->requirements->relay($slot);
			}
		}
		if ($s::class === ast_local_declaration::class && $s->type_def() instanceof buffer_type_definition
			&& Generic_Policy::projected_locals() && !$this->record && !$this->whole) {
			$type = $s->type_def();
			if ($type->element_type !== $this->element || ($this->collection && $type !== $this->collection)
				|| !$s->initializer instanceof ast_collection_expression || $s->initializer->elements)
				return Generic_Routes::decline($s, 'element.buffer_initializer', __METHOD__, __LINE__);
			$this->collection = $type;
			$this->buffer_layout = true;
			$this->requirements->scratch->reserve(shared_scratch::buffer_slots($type));
			return shared_scratch::fits($this->requirements->scratch->slots)
				|| Generic_Routes::decline($s, 'element.buffer_scratch', __METHOD__, __LINE__);
		}
		if ($s instanceof ast_throw_statement) return $this->expression($s->operation);
		if (($s instanceof ast_field_assignment || $s instanceof ast_property_compound || $s instanceof ast_property_update)
			&& $s->target instanceof ast_field_expression) {
			$field = $s->target;
			if ($field->ordinary_storage()) {
				if (!$this->expression($field->receiver)) return false;
			} else {
				if (!$this->record || !$this->projected_member($field, write: true)) return false;
				$this->requirements->scratch->reserve();
			}
			return $s instanceof ast_property_update || $this->delivery($s->value);
		}
		if ($s instanceof ast_foreach_statement && $s->source_value->ordinary_storage()) return $this->expression($s->source_value);
		if ($s instanceof ast_index_compound || $s instanceof ast_index_update) {
			if ($s->target->ordinary_storage())
				return $this->expression($s->target) && (!isset($s->value) || $this->delivery($s->value));
			if ($s->store_call && $s->target->collection_call && $s->target->type_def() instanceof generic_parameter_type
				&& $s->target->type_def()->promises(Generic_Capabilities::INTEGER)
				&& (Collection_Roles::mask($s->target->receiver->type_def()) & Generic_Capabilities::POSITIONAL)) {
				return $this->expression($s->target->collection_call) && $this->expression($s->store_call)
					&& ($s instanceof ast_index_update || $this->delivery($s->value));
			}
		}
		if ($s instanceof ast_index_assignment || $s instanceof ast_append_statement) {
			if ($s->receiver->ordinary_storage()) {
				if (!$this->expression($s->receiver)) return false;
				if (isset($s->index) && !$this->expression($s->index)) return false;
				return $this->delivery($s->value);
			}
			if ($s->collection_call) return $this->expression($s->collection_call);
		}
		if ($this->vector_output) {
			if ($s::class === ast_local_declaration::class && $s->type_def() === $this->vector_output) {
				$this->requirements->scratch->reserve();
				return $s->initializer instanceof ast_collection_expression && !$s->initializer->elements
					|| Generic_Routes::decline($s, 'element.vector_initializer', __METHOD__, __LINE__);
			}
			if ($s instanceof ast_append_statement && $s->receiver->type_def() === $this->vector_output) {
				$this->requirements->scratch->reserve();
				return ($s->receiver instanceof ast_name_expression && $s->receiver->local_binding() instanceof ast_local_declaration
					&& $s->value->type_def() === $this->vector_output->collection_element()
					|| Generic_Routes::decline($s, 'element.vector_append', __METHOD__, __LINE__))
					&& (($s->value instanceof ast_name_expression && $s->value->local_binding() instanceof ast_parameter_declaration
						&& $s->value->local_binding()->mode === passing_mode::value) || $this->expression($s->value));
			}
			if ($s instanceof ast_return_statement) return $s->value instanceof ast_name_expression
				&& $s->value->type_def() === $this->vector_output && $s->value->local_binding() instanceof ast_local_declaration
				|| Generic_Routes::decline($s, 'element.vector_return', __METHOD__, __LINE__);
		}
		if ($s::class === ast_update_statement::class && !$s->selected && !$s->branches) {
			$local = $s->local_def();
			$type = $local->type_def();
			if (Physical_Storage::direct_field_word($type)) return true;
			if (!$this->whole && $type instanceof generic_parameter_type && $type->supports_update($s->operator)) {
				if ($local instanceof ast_parameter_declaration) $this->requirements->write_parameter($local);
				$this->replacement = true;
				$this->requirements->storage(array_search($type, $this->binders, true));
				return true;
			}
		}
		if ($s::class === ast_assignment_statement::class && ($parameter = $s->local_def()) instanceof ast_parameter_declaration
			&& $parameter->type_def() instanceof generic_parameter_type) {
			if (!$parameter->type_def()->promises(Generic_Capabilities::ELEMENT)) return Generic_Routes::decline($s, 'element.write_capability', __METHOD__, __LINE__);
			$this->requirements->write_parameter($parameter);
			if ($this->whole) $this->requirements->storage(array_search($parameter->type_def(), $this->binders, true));
		}
		if ($this->whole && $s::class === ast_assignment_statement::class && $s->local_def()->type_def() instanceof generic_parameter_type) {
			if ($s->operator || $s->conversion() !== value_conversion::identity
				|| !$s->local_def()->type_def()->promises(Generic_Capabilities::ELEMENT))
				return Generic_Routes::decline($s, 'element.whole_assignment', __METHOD__, __LINE__);
			$this->replacement = true;
			if (!$s->value instanceof ast_name_expression) $this->requirements->scratch->reserve();
			return $this->storage($s->value);
		}
		if ($s instanceof ast_call_statement && $s->value instanceof ast_call_expression
			&& ($s->value->ordinary_dispatch() || $s->value->ordinary_receiver())) return $this->expression($s->value);
		if ($this->whole && $s instanceof ast_call_statement) {
			if ($s->value->type_def()->return_behavior() !== return_behavior::no_value)
				return Generic_Routes::decline($s, 'element.whole_call', __METHOD__, __LINE__);
			return $this->storage($s->value);
		}
		if ($this->whole && ($s instanceof ast_return_statement || $s::class === ast_local_declaration::class)) {
			if ($s instanceof ast_return_statement) {
				if (!$s->value) return true;
				if ($s->conversion() !== value_conversion::identity)
					return Generic_Routes::decline($s, 'element.whole_return', __METHOD__, __LINE__);
				return $this->storage($s->value);
			}
			if ($s->initialization() !== value_conversion::identity) return Generic_Routes::decline($s, 'element.whole_initialization', __METHOD__, __LINE__);
			if ($s->type_def()->signed_word_scalar()) return $this->storage($s->initializer);
			$slot = array_search($s->type_def(), $this->binders, true);
			if ($slot === false) return Generic_Routes::decline($s, 'element.whole_local', __METHOD__, __LINE__);
			$this->requirements->storage($slot);
			$this->requirements->scratch->reserve();
			return $this->storage($s->initializer);
		}
		if ($s instanceof ast_call_statement
			&& $s->value->has_direct_signature() && ($s->value->type_def()->return_behavior() === return_behavior::no_value
				|| ($this->record && Physical_Storage::direct_field_word($s->value->type_def()))))
			return $this->expression($s->value);
		if ($this->record && $s instanceof ast_foreach_statement && $s->item_call) {
			// Project the prepared calls on a stable receiver. Borrowed slots additionally need the live buffer.
			$base = $s->source_value;
			$owner = $base instanceof ast_field_expression ? $base->receiver : $base;
			if (!($owner instanceof ast_this_expression || ($owner instanceof ast_name_expression
				&& $owner->local_binding() instanceof ast_parameter_declaration))
				|| $s->keys_only || $s->value !== $s->destination || $s->conversion !== value_conversion::identity
				|| !Collection_Roles::mask($base->type_def())) return Generic_Routes::decline($s, 'element.projected_iteration', __METHOD__, __LINE__);
			if (!$this->expression($s->limit_call)) return false;
			if ($s->key_call && $s->key) {
				if (!$this->reserve_iteration_result($s->key->type_def())) return Generic_Routes::decline($s, 'element.iteration_key', __METHOD__, __LINE__);
				if (!$this->expression($s->key_call)) return false;
			}
			$type = $s->value->type_def();
			if ($s->mode !== iteration_delivery::owned) {
				return $this->record->require_buffer($type, $this->binders) && $this->record->require_slot($type, $this->binders)
					|| Generic_Routes::decline($s, 'element.iteration_buffer', __METHOD__, __LINE__);
			}
			if (!$this->reserve_iteration_result($type)) return Generic_Routes::decline($s, 'element.iteration_item', __METHOD__, __LINE__);
			return $this->expression($s->item_call);
		}
		if ($this->record && $s instanceof ast_return_statement && !$s->value) return true;
		if ($this->record && !$this->collection) {
			$base = match (true) {
				$s instanceof ast_foreach_statement => $s->source_value,
				$s instanceof ast_index_assignment, $s instanceof ast_append_statement => $s->receiver,
				$s instanceof ast_index_compound, $s instanceof ast_index_update => $s->target->receiver,
				$s instanceof ast_call_statement => $s->value->receiver ?? null,
				default => null,
			};
			if ($base) $this->projected_collection($base);
		}
		if ($this->collection) {
			if (native_index_layout::of($this->collection) === native_index_layout::dense && $this->collection->collection_element() !== $this->element
				&& !($s instanceof ast_return_statement && $s->value instanceof ast_call_expression)) {
				$this->slot_access = true;
				return $s instanceof ast_return_statement && $s->value instanceof ast_index_expression
					&& ($inner = $s->value->receiver) instanceof ast_index_expression && $this->receiver_name($inner->receiver)
					&& $this->index($inner->index) && $this->index($s->value->index)
					|| Generic_Routes::decline($s, 'element.nested_index', __METHOD__, __LINE__);
			}
			if ($s instanceof ast_call_statement) return $s->value instanceof ast_call_expression
				&& $this->operation($s->value)
				|| Generic_Routes::decline($s, 'element.collection_operation', __METHOD__, __LINE__);
			if ($s instanceof ast_index_compound || $s instanceof ast_index_update) {
				$this->replacement = $this->slot_access = true;
				return (native_index_layout::of($s->target->receiver->type_def()) === native_index_layout::dense
					&& ($type = $s->target->type_def()) instanceof generic_parameter_type
					&& ($s instanceof ast_index_update ? $type->supports_update($s->operator) : $type->supports_compound($s->operator))
					|| Generic_Routes::decline($s, 'element.indexed_compound', __METHOD__, __LINE__))
					&& $this->expression($s->target) && ($s instanceof ast_index_update || $this->delivery($s->value));
			}
			if ($s instanceof ast_index_assignment || $s instanceof ast_append_statement) {
				$this->requirements->scratch->reserve();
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
			if ($s instanceof ast_foreach_statement) {
				if (!$this->receiver_name($s->source_value)) return Generic_Routes::decline($s->source_value, 'element.iteration_receiver', __METHOD__, __LINE__);
				$source = $s->source_value->type_def();
				$layout = native_index_layout::of($source);
				if ($layout === native_index_layout::dense) {
					if ($this->record && !$this->record->require_slot($source->collection_element(), $this->binders))
						return Generic_Routes::decline($s, 'element.iteration_slot', __METHOD__, __LINE__);
					$this->traversal = true;
					$this->requirements->storage(0);
				} elseif ($this->record && $layout === native_index_layout::table) {
					if (!$this->record->require_type($source->collection_element(), $this->binders))
						return Generic_Routes::decline($s, 'element.iteration_type', __METHOD__, __LINE__);
					if ($s->key) $this->iteration_keys[spl_object_id($s->key)] = $source->collection_key();
				}
				$this->requirements->scratch->reserve();
				if ($s->value instanceof ast_writable_element) {
					$this->replacement = true;
					if ($layout === native_index_layout::table) $this->entries[spl_object_id($source)] = true;
				}
				return !$s->keys_only && $s->value === $s->destination && $s->conversion === value_conversion::identity
					|| Generic_Routes::decline($s, 'element.iteration_delivery', __METHOD__, __LINE__);
			}
			if ($s::class === ast_local_declaration::class && $s->type_def()->signed_word_scalar())
				return $this->expression($s->initializer);
			if ($s instanceof ast_return_statement && !$s->value) return true;
		}
		// Prepared loop transfers and fixed scalar locals use the ordinary control-flow and storage paths.
		if ($s instanceof ast_loop_transfer || $s instanceof ast_rethrow_statement) return true;
		// Nested statements were checked individually by ordinary preparation.
		if ($s instanceof ast_try_statement) {
			$this->worker_values = false;
			if ($s->suspending_handlers) return Generic_Routes::decline($s, 'element.suspending_handler', __METHOD__, __LINE__);
			if (!$s->finalizer) return true;
			if ($s->protected_completion & statement_completion::returns) $this->saved_return = true;
			if (!$this->record) return true;
			if ($s->protected_completion & statement_completion::returns) {
				if ($this->record->temporaries && !isset($this->binders['result'])) return Generic_Routes::decline($s, 'element.protected_return', __METHOD__, __LINE__);
				if (isset($this->binders['result'])) $this->requirements->scratch->reserve(2);
			}
			return !isset($this->binders['result']) || (Generic_Policy::projected_locals()
				&& (!($s->protected_completion & statement_completion::returns) || $this->record->initializes_owner()))
				|| Generic_Routes::decline($s, 'element.protected_owner', __METHOD__, __LINE__);
		}
		if ($s instanceof ast_echo_statement) {
			foreach ($s->values as $value) {
				$this->worker_values = false;
				if (!$this->expression($value)) return false;
			}
			return true;
		}
		if ($s::class === ast_local_declaration::class || $s::class === ast_assignment_statement::class) {
			$local = $s instanceof ast_local_declaration ? $s : $s->local_def();
			if ($local->ordinary_storage() || ($local instanceof ast_local_declaration && (Physical_Storage::direct_field_word($local->type_def()) || self::nullable_word($local->type_def())))
				|| ($this->record && $local instanceof ast_parameter_declaration && record_projection::fixed_reference($local) !== null)) {
				$value = $s instanceof ast_local_declaration ? $s->initializer : $s->value;
				if (self::nullable_word($local->type_def()) && (!$value || $value->type_def()->scalar_kind() === value_kind::null)) return true;
				if (!$value) return Generic_Routes::decline($s, 'element.word_initializer', __METHOD__, __LINE__);
				return $this->expression($value);
			}
		}
		if ($s instanceof ast_for_statement) {
			foreach ($s->conditions as $test) if (!$this->expression($test)) return false;
		} elseif ($s instanceof ast_if_statement) {
			foreach ($s->arms as $arm) {
				if ($arm->condition && !$this->expression($arm->condition)) return false;
			}
		} elseif ($s instanceof ast_while_statement) {
			if (!$this->expression($s->condition)) return false;
		} elseif ($s::class === ast_local_declaration::class) {
			if ($this->record && $s->type_def() instanceof record_type_definition) {
				if (Collection_Roles::mask($s->type_def())) {
					$init = $s->initializer;
					if ($init instanceof ast_collection_expression && $init->record_call) return $this->owner_literal($init);
					if ($init instanceof ast_call_expression && $init->has_direct_signature()) {
						$this->requirements->scratch->reserve();
						if (!$this->record->construct_owner($s->type_def(), $this->binders)) return Generic_Routes::decline($s, 'element.local_owner', __METHOD__, __LINE__);
						return $this->delivery($init);
					}
					if (!(($init instanceof ast_struct_default && !$init->deferred)
						|| ($init instanceof ast_keyed_collection_expression && !$init->entries)))
						return Generic_Routes::decline($s, 'element.owner_initializer', __METHOD__, __LINE__);
					$this->requirements->scratch->reserve(count($s->type_def()->declaration->fields));
					return $this->record->construct_owner($s->type_def(), $this->binders)
						|| Generic_Routes::decline($s, 'element.local_owner', __METHOD__, __LINE__);
				}
				if (!$s->type_def()->declaration->is_data || $s->type_def()->declaration->method('__destruct'))
					return Generic_Routes::decline($s, 'element.record_local', __METHOD__, __LINE__);
				if ($s->initializer instanceof ast_index_expression && record_projection::row($s->initializer->receiver->type_def()) === $s->type_def()) {
					$this->requirements->scratch->reserve();
					$this->row_snapshots[$s->storage_id()] = true;
					return $this->record->snapshot_value($s->type_def(), $this->binders) && $this->delivery($s->initializer);
				}
				if (!$this->reserve_fields($s->type_def())) return Generic_Routes::decline($s, 'element.record_fields', __METHOD__, __LINE__);
				return $this->expression($s->initializer);
			}
			if ($this->record && ($s->type_def() instanceof generic_parameter_type
				|| record_projection::fixed_snapshot_local($s))) {
				$slot = Physical_Storage::binding_position($s->type_def(), $this->binders);
				if ($slot === null) return Generic_Routes::decline($s, 'element.local_binding', __METHOD__, __LINE__);
				$this->record->snapshot($slot);
				$this->requirements->scratch->reserve();
				if (!$this->record->require_type($s->type_def(), $this->binders)) return Generic_Routes::decline($s, 'element.local_provider', __METHOD__, __LINE__);
				return $this->delivery($s->initializer);
			}
			if ($s->type_def() !== $this->element) return Generic_Routes::decline($s, 'element.local_type', __METHOD__, __LINE__);
			if (!$this->delivery($s->initializer)) return false;
			$this->requirements->scratch->reserve();
		} elseif ($s::class === ast_assignment_statement::class) {
			$type = $s->local_def()->type_def();
			if ($this->record && !$s->operator) {
				if (Collection_Roles::mask($type)) return Generic_Routes::decline($s, 'element.collection_assignment', __METHOD__, __LINE__);
				if ($s->conversion() !== value_conversion::identity || ($s->local_def() instanceof ast_parameter_declaration && !$type instanceof generic_parameter_type))
					return Generic_Routes::decline($s, 'element.record_conversion', __METHOD__, __LINE__);
				if (!$type instanceof record_type_definition && !$type instanceof generic_parameter_type)
					return Generic_Routes::decline($s, 'element.record_assignment', __METHOD__, __LINE__);
				if ($type instanceof generic_parameter_type && !$s->value instanceof ast_name_expression) {
					$slot = Physical_Storage::binding_position($type, $this->binders);
					if ($slot === null) return Generic_Routes::decline($s, 'element.assignment_binding', __METHOD__, __LINE__);
					$this->record->snapshot($slot);
				}
				if ($type instanceof record_type_definition) {
					if (!$this->reserve_fields($type)) return Generic_Routes::decline($s, 'element.assignment_fields', __METHOD__, __LINE__);
				} else $this->requirements->scratch->reserve();
				return $this->delivery($s->value);
			}
			if ($type === $this->element || ($this->record && $type instanceof generic_parameter_type && $s->operator)) {
				$this->replacement = true;
				if ($s->operator) return ($type instanceof generic_parameter_type && $type->supports_compound($s->operator)
					|| Generic_Routes::decline($s, 'element.compound_operator', __METHOD__, __LINE__))
					&& $this->delivery($s->value);
				if (!$this->element->promises(Generic_Capabilities::ELEMENT)) return Generic_Routes::decline($s, 'element.assignment_capability', __METHOD__, __LINE__);
				if (!$this->delivery($s->value)) return false;
				$this->requirements->scratch->reserve();
			} else {
				if (!$type->signed_word_scalar()) return Generic_Routes::decline($s, 'element.assignment_type', __METHOD__, __LINE__);
				if (!$this->expression($s->value)) return false;
			}
		} elseif ($s instanceof ast_return_statement) {
			if (!$s->value) return true;
			if ($s->value->type_def()->scalar_kind() === value_kind::null) return $this->collection !== null
				|| Generic_Routes::decline($s, 'element.null_return', __METHOD__, __LINE__);
			if (!$this->collection && !$this->whole
				&& $this->element instanceof generic_parameter_type && $this->element->promises(Generic_Capabilities::INTEGER)
				&& $s->conversion() === value_conversion::identity && $s->value instanceof ast_ownership_expression
				&& $s->value->transfer === move_postcondition::unavailable && $s->value->type_def() === $this->element) {
				return ((!$this->record || $this->record->require_type($this->element, $this->binders))
					|| Generic_Routes::decline($s, 'element.transfer_provider', __METHOD__, __LINE__))
					&& $this->delivery($s->value->operand);
			}
			if ($this->record && Collection_Roles::mask($s->value->type_def())) {
				if ($s->value instanceof ast_collection_expression && $s->value->record_call) return $this->owner_literal($s->value);
				if ($s->value instanceof ast_name_expression && ($parameter = $s->value->local_binding()) instanceof ast_parameter_declaration) {
					$this->record->read_owner($parameter);
					return $this->record->construct_owner($s->value->type_def(), $this->binders)
						|| Generic_Routes::decline($s, 'element.return_owner', __METHOD__, __LINE__);
				}
				if ($s->value instanceof ast_call_expression && $s->value->has_direct_signature()) {
					if (!$this->record->construct_owner($s->value->type_def(), $this->binders))
						return Generic_Routes::decline($s, 'element.return_owner', __METHOD__, __LINE__);
					return $this->delivery($s->value);
				}
				return $s->value instanceof ast_name_expression && $s->value->local_binding() instanceof ast_local_declaration
					&& $this->record->initializes_owner()
					|| Generic_Routes::decline($s, 'element.owner_return', __METHOD__, __LINE__);
			}
			if (!$this->delivery($s->value)) return false;
			// The constructor already reserved a place per argument. Charge the projected copies at their actual convention.
			if ($this->record && ($constructor = $s->value->record_call ?? null)) {
				foreach ($constructor->arguments as $argument) $this->projected_input_snapshot($argument);
			}
		} else return Generic_Routes::decline($s, 'element.statement_form', __METHOD__, __LINE__);
		return true;
	}

	private function owner_literal(ast_collection_expression $value): bool
	{
		if (!$this->record->construct_owner($value->type_def(), $this->binders))
			return Generic_Routes::decline($value, 'element.owner_literal', __METHOD__, __LINE__);
		$this->requirements->scratch->reserve(count($value->type_def()->declaration->fields));
		foreach ($value->record_call->initializers as $call) if (!$this->expression($call)) return false;
		return true;
	}

	/** Projected locals and replacement staging need a separate bounded snapshot for each binder field. */
	private function reserve_fields(record_type_definition $type): bool
	{
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			if (!$this->record->require_type($member, $this->binders)) return false;
			if ($member instanceof generic_parameter_type) {
				$slot = Physical_Storage::binding_position($member, $this->binders);
				if ($slot === null) return false;
				$this->record->snapshot($slot);
			}
			$this->requirements->scratch->reserve();
		}
		return true;
	}

	public function delivery(ast_expression $value): bool
	{
		$this->record?->field_use($value, $this->binders);
		return $this->expression($value);
	}

	/** Only reads may use an owned keyed row. A write requires a checked live slot. */
	private function projected_member(ast_field_expression $field, bool $write = false): bool
	{
		$base = $field->receiver;
		if ($write && $base instanceof ast_this_expression) return $this->record->writable_receiver_field($field, $this->binders);
		if (!$this->record->require_member($field, $this->binders, $write)) return false;
		if ($base instanceof ast_name_expression) return $this->expression($base);
		if (!$base instanceof ast_index_expression) return false;
		$receiver = $base->receiver;
		$type = $receiver->type_def();
		if (record_projection::row($type) !== $base->type_def()) return false;
		$probe = $write ? $base->position_probe : null;
		if ($probe || (Collection_Roles::mask($type) & Generic_Capabilities::POSITIONAL)) {
			$projection = $type->collection_projection($receiver->root()->type_availability);
			if (!$projection || !isset($projection['values']) || !$receiver instanceof ast_name_expression) return false;
			$this->record->read($receiver, $projection['values']);
			if ($probe && (!$this->expression($probe)
				|| !$this->record->require_type($base->index->type_def(), $this->binders))) return false;
			return $this->record->require_buffer($base->type_def(), $this->binders)
				&& $this->record->require_slot($base->type_def(), $this->binders) && $this->expression($base->index);
		}
		if ($write && native_index_layout::of($type) === null) return false;
		if (!$write && native_index_layout::of($type) !== native_index_layout::dense) {
			$this->requirements->scratch->reserve();
			if (!$this->record->snapshot_value($base->type_def(), $this->binders)) return false;
		}
		return $this->expression($base);
	}

	/** Collect same-binder edges and reject operations without a physical provider. */
	public function expression(ast_expression $value): bool
	{
		++$this->cost;
		if ($value instanceof prepared_mutation) return $this->observe($value->mutation());
		if ($value instanceof ast_throw_expression) {
			$this->worker_values = false;
			return $this->expression($value->operand);
		}
		if ($value->ordinary_storage()) {
			if ($value instanceof ast_field_expression) return $this->expression($value->receiver);
			if ($value instanceof ast_index_expression) return $this->expression($value->receiver) && $this->expression($value->index);
			return true;
		}
		if ($value instanceof ast_collection_position) return true;
		if ($value instanceof ast_probe_word) {
			if (isset(ast_probe_word::SPARSE[$value->op])) {
				foreach ($value->args as $i => $arg) {
					$role = $value->role($i);
					if ($role === 'f') continue;
					if ($role === 's' || $role === 'p') {
						if (!$this->projected_collection($arg)) return Generic_Routes::decline($arg, 'element.sparse_collection', __METHOD__, __LINE__);
					} elseif (!$this->expression($arg)) return false;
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
			foreach ($value->args as $x) if (!$this->expression($x)) return false;
			return true;
		}
		if ($value instanceof ast_key_hash) {
			return ($this->record && $this->record->require_hash($value->operand->type_def(), $this->binders)
				|| Generic_Routes::decline($value, 'element.hash_provider', __METHOD__, __LINE__))
				&& $this->expression($value->operand);
		}
		if ($value instanceof ast_lambda_expression) {
			$this->worker_values = false;
			if (Generic_Capabilities::symbolic($value->type_def()) || $value->type_def()->borrows_receiver)
				return Generic_Routes::decline($value, 'element.callback_environment', __METHOD__, __LINE__);
			foreach ($value->captures as $capture) {
				if (Generic_Capabilities::symbolic($capture->type_def()))
					return Generic_Routes::decline($capture, 'element.callback_environment', __METHOD__, __LINE__);
				if (!$this->expression($capture->initializer)) return false;
			}
			return true;
		}
		if (($value instanceof ast_call_expression && $value->ordinary_dispatch())
			|| ($value instanceof ast_construction_expression && !Generic_Capabilities::symbolic($value->type_def()))) {
			$this->worker_values = false;
			$arguments = $value instanceof ast_call_expression && $value->runtime_binding() ? $value->runtime_operands() : $value->arguments;
			foreach ($arguments as $argument) if (!$this->delivery($argument)) return false;
			return true;
		}
		if ($value instanceof ast_call_expression && $value->receiver?->ordinary_storage()) {
			$this->worker_values = false;
			if (!$this->expression($value->receiver)) return false;
			foreach ($value->arguments as $argument) if (!$this->delivery($argument)) return false;
			return true;
		}
		if (($value instanceof ast_index_expression || $value instanceof ast_call_expression) && $value->collection_call) {
			return $this->expression($value->collection_call);
		}
		if ($value instanceof ast_call_expression && ($callback = $value->callable_binding()) instanceof ast_parameter_declaration) {
			$type = $callback->type_def();
			if (!$type instanceof callback_type_definition || count($value->arguments) !== 1 || $this->record)
				return Generic_Routes::decline($value, 'element.callback_shape', __METHOD__, __LINE__);
			$arg = $value->arguments[0];
			if ($arg->type_def() !== $type->inputs[0] || $value->conversion(0) !== value_conversion::identity)
				return Generic_Routes::decline($arg, 'element.callback_argument', __METHOD__, __LINE__);
			if ($type->input_mode(0) === passing_mode::value) {
				$slot = array_search($arg->type_def(), $this->binders, true);
				if ($slot === false) return Generic_Routes::decline($arg, 'element.callback_binding', __METHOD__, __LINE__);
				$this->requirements->storage($slot);
				$this->requirements->scratch->reserve();
				if (!$arg instanceof ast_name_expression) return $this->delivery($arg);
			}
			if (!$arg instanceof ast_name_expression || !($source = $arg->local_binding()) instanceof ast_local_binding)
				return Generic_Routes::decline($arg, 'element.callback_argument', __METHOD__, __LINE__);
			return $type->input_mode(0) !== passing_mode::reference
				|| ($source instanceof ast_parameter_declaration && $source->mode === passing_mode::reference)
				|| Generic_Routes::decline($arg, 'element.callback_reference', __METHOD__, __LINE__);
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& $value->type_def() instanceof generic_parameter_type && $value->left instanceof ast_index_expression
			&& $value->left->type_def() === $value->type_def() && $value->right->type_def() === $value->type_def()) {
			if ($this->record && !$this->record->require_presence($value->type_def(), $this->binders))
				return Generic_Routes::decline($value, 'element.map_presence', __METHOD__, __LINE__);
			$this->presence = true;
			if ($lookup = prepared_map_lookup::immediate_for($value)) {
				return $this->record && $this->expression($lookup->probe) && $this->expression($lookup->read) && $this->delivery($value->right);
			}
			if ($value->left->coalescing_lookup && native_index_layout::of($value->left->receiver->type_def()) === native_index_layout::table)
				return $this->expression($value->left) && $this->delivery($value->right);
		}
		if ($value instanceof ast_binary_expression && !$value->numeric_execution && ($type = $value->left->type_def()) instanceof generic_parameter_type
			&& $type === $value->right->type_def()
			&& in_array($value->operator, [binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)) {
			// Integer already supplies a width-aware read. Other values need a comparison provider.
			$compare = !$type->promises(Generic_Capabilities::INTEGER);
			if ($this->record) {
				if (!$this->record->require_type($type, $this->binders, $compare)) return Generic_Routes::decline($value, 'element.comparison_provider', __METHOD__, __LINE__);
				if ($compare) foreach ([$value->left, $value->right] as $operand) {
					if ($this->projected_input_snapshot($operand, including_receiver: true)) $this->requirements->scratch->reserve();
				}
			} elseif (native_index_layout::of($this->collection) === native_index_layout::table || $type !== $this->element)
				return Generic_Routes::decline($value, 'element.comparison_binding', __METHOD__, __LINE__);
			$this->equality = $this->equality || $compare;
			return $this->expression($value->left) && $this->expression($value->right);
		}
		$collected = $value->collect_inputs($this);
		if ($collected !== null) return $collected;
		if ($value instanceof ast_cast_expression) {
			$target = $value->type_def();
			$source = $value->operand->type_def();
			if (!Generic_Capabilities::symbolic($source) && !Generic_Capabilities::symbolic($target))
				return $this->expression($value->operand);
			$binder = $target instanceof generic_parameter_type ? $target : $source;
			if (!$binder instanceof generic_parameter_type || !$binder->promises(Generic_Capabilities::INTEGER)
				|| (!$this->record && !$this->whole && $binder !== $this->element)
				|| !match ($value->conversion()) {
					value_conversion::identity => $target === $source,
					value_conversion::integer_checked => $target === $binder,
					value_conversion::integer_widen => $source === $binder,
					default => false,
				}) return Generic_Routes::decline($value, 'element.cast', __METHOD__, __LINE__);
			if ($value->conversion() === value_conversion::integer_checked) $this->requirements->constant_range($value->operand, $target);
			return $target === $binder ? $this->delivery($value->operand) : $this->expression($value->operand);
		}
		if ($value instanceof ast_call_expression) {
			if ($this->whole && $value->has_direct_signature() && $value->implementation() instanceof generic_call_binding)
				return $this->storage($value);
			$base = $value->receiver ?? $value->arguments[0] ?? null;
			if ($base && !$this->collection && $this->record) $this->projected_collection($base);
			if ($this->collection && $this->operation($value)) return true;
		}
		if ($this->record) {
			if ($value instanceof ast_field_expression && $value->receiver instanceof ast_index_expression)
				return $this->projected_member($value);
			if ($value instanceof ast_field_expression || $value instanceof ast_name_expression || $value instanceof ast_this_expression) {
				$base = $value instanceof ast_field_expression ? $value->receiver : $value;
				if (!$base instanceof ast_this_expression && !($base instanceof ast_name_expression && ($binding = $base->local_binding()) instanceof ast_local_binding))
					return Generic_Routes::decline($value, 'element.record_base', __METHOD__, __LINE__);
				if ($value instanceof ast_field_expression && isset($binding) && isset($this->row_snapshots[$binding->storage_id()]))
					return $this->projected_member($value);
				$this->record->read($base, $base !== $value ? $value->field : null);
				return true;
			}
			if ($value instanceof ast_index_expression) {
				$base = $value->receiver;
				$receiver = $base->type_def();
				$layout = native_index_layout::of($receiver);
				if ($layout === native_index_layout::table) {
					$key = $value->index;
					if (!$key->access->can_borrow(true)) {
						$this->requirements->scratch->reserve();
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
				return $this->expression($base) && $this->expression($value->index);
			}
			$constructor = $call = $value->record_call ?? null;
			if ($call) {
				if (count($call->named->slots) !== count($value->type_def()->declaration->fields))
					return Generic_Routes::decline($value, 'element.constructor_arity', __METHOD__, __LINE__);
			} elseif ($value instanceof ast_call_expression && $value->has_direct_signature()) {
				$call = $value;
				$target = $call->implementation();
				if (!$target instanceof generic_call_binding && !($target instanceof ast_function_declaration && ($target->generic_method_origin || $target->generic_origin)))
					return Generic_Routes::decline($value, 'element.record_call_target', __METHOD__, __LINE__);
				if ($call->receiver && !$this->expression($call->receiver)) return false;
				if (($call->receiver instanceof ast_index_expression && $call->receiver->collection_call)
					|| ($call->receiver instanceof ast_call_expression && Collection_Roles::mask($call->receiver->type_def()))) {
					$type = $call->receiver->type_def();
					if (!$this->record->owner($type, $this->binders)) return Generic_Routes::decline($value, 'element.receiver_owner', __METHOD__, __LINE__);
					$this->requirements->scratch->reserve(count($type->declaration->fields));
				}
				$forward = false;
				$container = null;
				$tables = [];
				if ($this->collection) {
					foreach ($call->arguments as $i => $argument) {
						$param = $target instanceof generic_call_binding ? $target->parameter_type($i) : $target->parameters[$i]->type_def();
						if ($param !== $argument->type_def() || !$this->receiver_name($argument)) continue;
						$forward = true;
						$container = native_index_layout::of($param) === native_index_layout::table ? $param : null;
						if ($container)
							$tables[$i] = $argument instanceof ast_field_expression ? $argument->field : $argument->local_binding()->id;
					}
				}
				$roles = [];
				if ($container) {
					// Table providers use physical value/key order independently of declaration order.
					$roles = [Physical_Storage::binding_position($container->collection_element(), $this->binders),
						Physical_Storage::binding_position($container->collection_key(), $this->binders)];
				}
				$this->requirements->call(new generic_call_edge($call, $target, $this->binders, $forward, $roles, $call->receiver instanceof ast_this_expression, $tables));
			} else return Generic_Routes::decline($value, 'element.value_form', __METHOD__, __LINE__);
			foreach ($call->arguments as $i => $arg) {
				if ($value instanceof ast_call_expression) {
					$this->record->field_use($arg, $this->binders);
					$fn = $target instanceof generic_call_binding ? $target->generic_family->declaration() : $target;
					$slot = $call->named->slots[$i] ?? $i;
					if ($fn->parameters[$slot]->mode === passing_mode::value && $arg->type_def() instanceof generic_parameter_type) {
						$position = Physical_Storage::binding_position($arg->type_def(), $this->binders);
						if ($position === null) return Generic_Routes::decline($arg, 'element.argument_binding', __METHOD__, __LINE__);
						$this->record->snapshot($position);
					}
					if (Collection_Roles::mask($arg->type_def()) && Collection_Roles::mask($call->type_def())
						&& $fn->parameters[$slot]->mode !== passing_mode::value) {
						if (!$arg instanceof ast_name_expression) return Generic_Routes::decline($arg, 'element.borrowed_owner', __METHOD__, __LINE__);
						if (($input = $arg->local_binding()) instanceof ast_parameter_declaration) $this->record->read_owner($input);
					}
					// An opaque binder requires a contiguous value. Field projections supply independent addresses.
					if ($arg->type_def() instanceof record_type_definition && $fn->parameters[$slot]->type_def() instanceof generic_parameter_type
						&& !($arg instanceof ast_name_expression && $arg->local_binding() instanceof ast_local_declaration
							&& $arg->local_binding()->initializer instanceof ast_index_expression && $this->record->require_type($arg->type_def(), $this->binders)))
						return Generic_Routes::decline($arg, 'element.contiguous_argument', __METHOD__, __LINE__);
					// An owning call needs a whole snapshot. Independent addresses alone cannot supply it.
					if ($fn->parameters[$slot]->mode === passing_mode::value && $arg->type_def() instanceof record_type_definition) {
						foreach ($arg->type_def()->declaration->fields as $field) {
							if ($field->type_def() instanceof buffer_type_definition || Collection_Roles::mask($field->type_def()))
								return Generic_Routes::decline($arg, 'element.owning_argument', __METHOD__, __LINE__);
						}
					}
					if ($fn->parameters[$slot]->mode === passing_mode::reference && $arg instanceof ast_field_expression
						&& $arg->receiver instanceof ast_this_expression) $this->record->write_receiver();
					if ($fn->parameters[$slot]->mode === passing_mode::reference && $arg->type_def() instanceof generic_parameter_type
						&& $arg instanceof ast_name_expression && $arg->local_binding() instanceof ast_parameter_declaration)
						$this->requirements->write_parameter($arg->local_binding());
					if ($fn->parameters[$slot]->mode === passing_mode::value && $arg instanceof ast_ownership_expression
						&& $arg->transfer === move_postcondition::unavailable && $arg->type_def() instanceof generic_parameter_type
						&& $arg->type_def()->promises(Generic_Capabilities::INTEGER)) $arg = $arg->operand;
				}
				if ($call->conversion($i) !== value_conversion::identity) return Generic_Routes::decline($arg, 'element.argument_conversion', __METHOD__, __LINE__);
				if (!$this->expression($arg)) return false;
				$this->requirements->scratch->reserve();
			}
			// Named construction places defaults after all written operands.
			if ($constructor && count($call->arguments) < count($call->named->slots)) {
				$fields = array_values($value->type_def()->declaration->fields);
				foreach (array_slice($call->named->slots, count($call->arguments)) as $slot) {
					$field = $fields[$slot];
					if (!$field->initializer) return Generic_Routes::decline($value, 'element.constructor_arity', __METHOD__, __LINE__);
					if ($field->conversion !== value_conversion::identity)
						return Generic_Routes::decline($field->initializer, 'element.argument_conversion', __METHOD__, __LINE__);
					if (!$this->expression($field->initializer)) return false;
					$this->requirements->scratch->reserve();
				}
			}
			return true;
		}
		if ($this->collection && $value instanceof ast_index_expression) {
			$this->slot_access = true;
			return $this->receiver_name($value->receiver) && $this->index($value->index)
				|| Generic_Routes::decline($value, 'element.indexed_access', __METHOD__, __LINE__);
		}
		if ($value instanceof ast_name_expression) {
			$type = $value->type_def();
			$bound = !$type instanceof generic_parameter_type;
			if (!$bound && ($slot = array_search($type, $this->binders, true)) !== false) {
				$this->requirements->storage($slot);
				$bound = $this->whole || $type === $this->element;
			}
			return $bound && $value->local_binding() instanceof ast_local_binding
				|| Generic_Routes::decline($value, 'element.name_binding', __METHOD__, __LINE__);
		}
		if (!$value instanceof ast_call_expression || !$value->has_direct_signature())
			return Generic_Routes::decline($value, 'element.value_form', __METHOD__, __LINE__);
		$target = $value->function_def();
		if (!$target instanceof generic_call_binding) return Generic_Routes::decline($value, 'element.call_target', __METHOD__, __LINE__);
		$fn = $target->generic_family->declaration();
		$forward = $this->collection && $value->arguments && $target->parameter_type(0) === $this->collection;
		// An untouched container can also be forwarded as a single value.
		if ($forward && $fn->parameters[0]->type_def() instanceof generic_parameter_type) {
			if ($this->requirements->scratch->slots || $this->requirements->edges || $this->slot_access || $this->removal || $this->replacement || $this->equality)
				return Generic_Routes::decline($value, 'element.collection_relay', __METHOD__, __LINE__);
			$this->whole = true;
			$this->binders[] = $this->collection;
			return $this->storage($value);
		}
		if (!$forward && $target->return_type_def() !== $this->element && !Physical_Storage::direct_field_word($target->return_type_def())
			&& $target->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::decline($value, 'element.call_result', __METHOD__, __LINE__);
		if ($forward && $target->return_type_def() !== $this->element && !$target->return_type_def()->signed_word_scalar()
			&& $target->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::decline($value, 'element.forward_result', __METHOD__, __LINE__);
		if (count($value->arguments) !== count($fn->parameters)) return Generic_Routes::decline($value, 'element.call_arity', __METHOD__, __LINE__);
		$forwarded_key = $forward && $this->collection instanceof native_index_storage_type ? $this->collection->collection_key() : null;
		$direct_integer = !$this->collection && !$this->whole
			&& count($value->arguments) === 1 && $this->element instanceof generic_parameter_type
			&& $this->element->promises(Generic_Capabilities::INTEGER);
		foreach ($value->arguments as $i => $argument) {
			$slot = $value->named->slots[$i] ?? $i;
			$type = $target->parameter_type($slot);
			$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
			$parameter = $local instanceof ast_parameter_declaration;
			if ($parameter && $type instanceof pointer_callable_source && $type->matches($argument->type_def())
				&& $value->conversion($i) === value_conversion::identity) continue;
			if ($type !== $argument->type_def() || $value->conversion($i) !== value_conversion::identity)
				return Generic_Routes::decline($argument, 'element.argument_conversion', __METHOD__, __LINE__);
			if ($direct_integer && $type === $this->element && $fn->parameters[$slot]->mode === passing_mode::value) {
				$source = $argument instanceof ast_ownership_expression && $argument->transfer === move_postcondition::unavailable
					? $argument->operand : $argument;
				// With one argument there is no later call-site effect to snapshot around.
				if ($source instanceof ast_name_expression && $this->expression($source)) continue;
			}
			if ($forward && $type === $this->collection) {
				$mode = $fn->parameters[$slot]->mode;
				if (!$this->receiver_name($argument) || ($mode !== passing_mode::readonly_reference
					&& $mode !== passing_mode::reference))
					return Generic_Routes::decline($argument, 'element.forward_receiver', __METHOD__, __LINE__);
				continue;
			}
			if ($fn->parameters[$slot]->mode === passing_mode::reference) {
				$private = $local instanceof ast_local_declaration;
				if (!$this->collection && Physical_Storage::direct_field_word($type) && record_projection::fixed_reference($fn->parameters[$slot]) !== null
					&& ($private || ($parameter && $local->mode === passing_mode::value))) continue;
				if (!$local || $type !== $this->element)
					return Generic_Routes::decline($argument, 'element.reference_argument', __METHOD__, __LINE__);
				if ($parameter) $this->requirements->write_parameter($local);
				elseif (!$private && !$local instanceof ast_writable_element)
					return Generic_Routes::decline($argument, 'element.reference_binding', __METHOD__, __LINE__);
			}
			if (!$forward && $type !== $this->element && $type instanceof generic_parameter_type
				&& $parameter
				&& $fn->parameters[$slot]->mode === passing_mode::readonly_reference) continue;
			if ($forward && ($this->collection instanceof buffer_type_definition || native_index_layout::of($this->collection) === native_index_layout::dense)
				&& $fn->parameters[$slot]->type_def() === $type && $type->signed_word_scalar()
				&& $fn->parameters[$slot]->mode === passing_mode::value && $this->index($argument)) continue;
			// A fixed control argument has no element descriptor, including on recursive edges.
			if (!$this->collection && Physical_Storage::direct_field_word($type) && $fn->parameters[$slot]->type_def() === $type
				&& $fn->parameters[$slot]->mode === passing_mode::value) {
				if (!$this->expression($argument)) return false;
				continue;
			}
			if ($type === $forwarded_key) {
				if (!$this->index($argument)) return Generic_Routes::decline($argument, 'element.forward_key', __METHOD__, __LINE__);
				if ($fn->parameters[$slot]->mode === passing_mode::value) $this->key_snapshot = true;
			} else {
				if ($type !== $this->element && self::has_callback($fn) && $type instanceof generic_parameter_type
					&& $parameter
					&& ($input = array_search($type, $this->binders, true)) !== false) {
					$this->requirements->storage($input);
				} else {
					if ($type !== $this->element) return Generic_Routes::decline($argument, 'element.argument_type', __METHOD__, __LINE__);
					if (!$this->expression($argument)) return false;
				}
			}
			if ($fn->parameters[$slot]->mode === passing_mode::value && $type instanceof generic_parameter_type) {
				$position = Physical_Storage::binding_position($type, $this->binders);
				if (is_int($position)) $this->requirements->relay($position);
			}
			$this->requirements->scratch->reserve();
		}
		$this->requirements->call(new generic_call_edge($value, $target, $this->binders, $forward));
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
			|| !($callee = $call->implementation()) instanceof generic_call_binding) return false;
		$parameters = $callee->generic_family->declaration()->parameters;
		if (count($call->arguments) !== count($parameters)) return false;
		foreach ($call->arguments as $i => $argument) {
			if ($parameters[$i]->mode !== passing_mode::readonly_reference || $argument::class !== ast_name_expression::class
				|| !($local = $argument->local_binding()) instanceof ast_parameter_declaration
				|| $local->mode !== passing_mode::readonly_reference) return false;
		}
		return true;
	}

	/** Prove the address convention before any concrete use. */
	public function summary(ast_function_declaration $fn): ?shared_generic_plan
	{
		$table = native_index_layout::of($this->collection) === native_index_layout::table;
		$ranges = $this->requirements->ranges($this->binders, $fn->return_type_def());
		// A cancelling finalizer needs a guarded pending result before the caller can own it.
		if ($this->saved_return && !$this->record?->initializes_owner() && !$fn->return_type_def()->has_scalar_storage_effects()
			&& $fn->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::unavailable($fn, 'element.pending_result', __METHOD__, __LINE__);
		$writes = $this->requirements->writes;
		$destinations = [];
		foreach ($fn->parameters as $i => $p) {
			if (!isset($writes[$i]) || $p->mode !== passing_mode::reference) continue;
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
				$this->requirements->scratch->reserve();
			}
			if ($fn->is_async || $fn->returns_reference || !$this->record->finish($fn, $this->binders, $this->entries))
				return Generic_Routes::unavailable($fn, 'element.record_signature', __METHOD__, __LINE__);
			$places = $this->requirements->scratch->slots;
			if (Generic_Policy::projected_locals() && !$this->record->initializes_owner()) {
				$places -= self::reusable_receiver_places($fn->body());
			}
			if (!shared_scratch::fits($places)) return Generic_Routes::unavailable($fn, 'element.record_scratch', __METHOD__, __LINE__);
			$this->record->reserve_snapshots($places, $this->can_stage_owned_map_row($fn));
			$index = array_search($fn->return_type_def(), $this->binders, true);
			return new shared_generic_plan(($fn->generic_method_origin ?? $fn)->name(), array_fill(0, count($this->record->places), 0),
				is_int($index) ? $index : null, false, [], edges: $this->requirements->edges, cost: $this->cost, replacement: $this->replacement, writes: $writes, destinations: $destinations,
				collection: match (true) {
					$table => generic_collection_projection::table,
					$this->collection instanceof sparse_buffer_type_definition => generic_collection_projection::sparse,
					$this->collection instanceof dense_storage_type => generic_collection_projection::dense,
					default => null,
				}, removal: $this->removal, insert: $this->insertion, key_snapshot: $this->key_snapshot,
				equality: $this->equality, fixed_result: Physical_Storage::direct_field_word($fn->return_type_def()), record: $this->record, ranges: $ranges);
		}
		if ($this->whole) {
			if ($fn->is_async || $fn->returns_reference || $this->equality
				|| !shared_scratch::fits($this->requirements->scratch->slots, shared_scratch::ALIGNMENT_PADDING))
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
			if ($shapes && $this->requirements->writes) return Generic_Routes::unavailable($fn, 'element.whole_write', __METHOD__, __LINE__);
			// A single binder used only for copies can retain the ordinary Element convention.
			$single = !$shapes && !$this->requirements->edges && $result !== false && array_all($this->requirements->required, static fn($i) => $i === $result);
			$plan = new shared_generic_plan($fn->name(), $inputs, $result === false ? null : $result,
				$this->worker_values && array_all($fn->parameters, static fn($p) => $p->mode === passing_mode::value), $shapes,
				$this->requirements->required, $this->requirements->scratch->slots, $this->requirements->edges, $this->cost, storage_only: !$this->replacement, fixed_result: $result === false, replacement: $this->replacement, writes: $writes, whole: !$single, destinations: $destinations, relay_slots: $this->requirements->relay_slots, ranges: $ranges);
			$this->prepare_named_staging($fn, $plan);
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
			if (($slot === false && !$fixed) || ($this->requirements->edges && (!$callbacks || $this->collection || $this->vector_output))
				|| $this->replacement || $this->equality || $this->slot_access || $this->removal
				|| ($this->vector_output && $output->promises(Generic_Capabilities::INTEGER))
				|| !shared_scratch::fits($this->requirements->scratch->slots) || $table) return Generic_Routes::unavailable($fn, 'element.callback_or_vector_plan', __METHOD__, __LINE__);
			foreach ($callbacks as $i => $_) if ($fn->parameters[$i]->type_def()->result !== $output)
				return Generic_Routes::unavailable($fn->parameters[$i], 'element.callback_result', __METHOD__, __LINE__);
			$kind = $this->collection ? ($this->requirements->scratch->slots === 0 ? generic_collection_projection::header : generic_collection_projection::dense) : null;
			return new shared_generic_plan($fn->name(), $inputs, $this->vector_output ? count($binders) : ($fixed ? null : $slot),
				false, [], fixed_result: $fixed, required: $this->requirements->required, edges: $this->requirements->edges, cost: $this->cost, collection: $kind, callbacks: $callbacks, vector_output: $this->vector_output !== null, ranges: $ranges);
		}
		// Header operations never materialize an element. Isolated stores can still use a retained slot provider.
		$observation = !$this->slot_access && !$this->requirements->scratch->slots && !in_array($result, $inputs, true) && $fn->return_type_def() !== $type;
		$header = $this->collection instanceof dense_storage_type && $observation;
		$return = $fn->return_type_def();
		$optional = value_projection::resolve($return) === value_projection::nullable && $return->operand_payload()->signed_word_scalar();
		if ($this->collection && !$optional && $return !== $type && !Physical_Storage::direct_field_word($return)
			&& $return->return_behavior() !== return_behavior::no_value) return Generic_Routes::unavailable($fn, 'element.collection_result', __METHOD__, __LINE__);
		if (!shared_scratch::fits($this->requirements->scratch->slots)) return Generic_Routes::unavailable($fn, 'element.scratch_limit', __METHOD__, __LINE__);
		$plan = new shared_generic_plan($fn->name(), $inputs, $result, $worker, [],
			ranges: $ranges, relay_slots: $this->requirements->relay_slots, snapshots: $this->collection ? 0 : $this->requirements->scratch->slots, edges: $this->requirements->edges, cost: $this->cost,
			buffer: $this->buffer_layout, inline_buffer: Generic_Policy::projected_locals()
				&& $this->collection instanceof buffer_type_definition && $this->collection->inline > 0, stride: $this->slot_access || $this->traversal, entry: (bool)$this->entries,
			equality: $this->equality, optional: $optional, presence: $this->presence, table_only: $table && $observation && !$this->requirements->edges,
			storage_only: !$this->collection && !$this->replacement && !$type->promises(Generic_Capabilities::INTEGER),
			fixed_result: $fn->return_type_def() !== $type, removal: $this->removal, insert: $this->insertion, replacement: $this->replacement, writes: $writes, destinations: $destinations, key_snapshot: $this->key_snapshot,
			collection: match (true) {
				$header => generic_collection_projection::header,
				$table => generic_collection_projection::table,
				$this->collection instanceof dense_storage_type => $this->collection->element_type === $type ? generic_collection_projection::dense : generic_collection_projection::rows,
				default => null,
			});
		$this->prepare_named_staging($fn, $plan);
		return $plan;
	}

	/** A selected row has two owned results and two identity snapshots inside the sink call. */
	private function can_stage_owned_map_row(ast_function_declaration $fn): bool
	{
		if (!Generic_Policy::projected_locals() || $fn->return_type_def()->return_behavior() !== return_behavior::no_value) return false;
		$statements = $fn->body()->statements;
		$loop = $statements[0] ?? null;
		if (count($statements) !== 1 || !$loop instanceof ast_foreach_statement || $loop->mode !== iteration_delivery::owned
			|| $loop->keys_only || $loop->delivery || $loop->destination !== $loop->value
			|| $loop->conversion !== value_conversion::identity || !$loop->key || !$loop->item_call || !$loop->key_call) return false;
		$statements = $loop->body->statements;
		$write = $statements[0] ?? null;
		if (count($statements) !== 1 || !$write instanceof ast_index_assignment || !($sink = $write->collection_call)
			|| $sink->type_def()->return_behavior() !== return_behavior::no_value || !$sink->has_direct_signature()
			|| !($call = $sink->implementation()) instanceof generic_call_binding) return false;
		$source = $loop->source_value;
		$target = $sink->receiver;
		if (!$source instanceof ast_name_expression || !$source->local_binding() instanceof ast_parameter_declaration
			|| !$target instanceof ast_name_expression || !$target->local_binding() instanceof ast_parameter_declaration
			|| $target->local_binding()->mode !== passing_mode::reference || $target->type_def() !== $source->type_def()) return false;
		$roles = Collection_Roles::of($source->type_def());
		if (!isset($roles['Map'], $roles['IndexInsertable'])) return false;
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($parameters) !== 2 || count($sink->arguments) !== 2) return false;
		foreach ([[$loop->key, $loop->key_call], [$loop->value, $loop->item_call]] as $i => [$binding, $read]) {
			$operand = $sink->arguments[$i];
			$type = $binding->type_def();
			if (!$type instanceof generic_parameter_type || !$this->staged_binder($type) || !$read->has_direct_signature()
				|| !$read->implementation() instanceof generic_call_binding || $read->type_def() !== $type
				|| $read->receiver !== $source || count($read->arguments) !== 1 || !$read->arguments[0] instanceof ast_collection_position
				|| !$operand instanceof ast_name_expression || $operand->local_binding() !== $binding
				|| $parameters[$i]->mode !== passing_mode::value || $call->parameter_type($i) !== $type
				|| $sink->conversion($i) !== value_conversion::identity) return false;
		}
		return true;
	}

	/** Straight-line binder values have one cleanup for each independently reached acquisition. */
	private function prepare_named_staging(ast_function_declaration $fn, shared_generic_plan $plan): void
	{
		if (!Generic_Policy::projected_locals() || $plan->scratch_limit === null || !$plan->storage_only
			|| $plan->collection || $plan->shapes || $plan->writes || $plan->destinations || $plan->uses
			|| $plan->fixed_result || !$this->staged_binder($fn->return_type_def())) return;
		foreach ($fn->parameters as $parameter) {
			if ($parameter->mode === passing_mode::reference || !$this->staged_binder($parameter->type_def())) return;
		}
		$statements = $fn->body()->statements;
		$tail = array_pop($statements);
		if (!$tail instanceof ast_return_statement || $tail->value?->type_def() !== $fn->return_type_def()
			|| $tail->conversion() !== value_conversion::identity || !$this->named_stage_source($tail->value)) return;
		foreach ($statements as $local) {
			if ($local::class !== ast_local_declaration::class || !$this->staged_binder($local->type_def())
				|| $local->initialization() !== value_conversion::identity || $local->initializer->type_def() !== $local->type_def()
				|| !$this->named_stage_source($local->initializer)) return;
		}
		$plan->allow_staged_scratch();
	}

	private function staged_binder(type_definition $type): bool
	{
		$binder = Physical_Storage::symbolic($type, $this->binders);
		return $binder && $binder->element() && !$binder->integer();
	}

	/** A direct call may construct the slot after evaluating its named operands in source order. */
	private function named_stage_source(ast_expression $value): bool
	{
		if ($value::class === ast_name_expression::class) return $value->local_binding() instanceof ast_local_binding;
		if ($value::class !== ast_call_expression::class || $value->receiver !== null || !$value->has_direct_signature()
			|| !($call = $value->implementation()) instanceof generic_call_binding) return false;
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($value->arguments) !== count($parameters)) return false;
		foreach ($value->arguments as $i => $argument) {
			if ($argument::class !== ast_name_expression::class || !$argument->local_binding() instanceof ast_local_binding
				|| !$this->staged_binder($argument->type_def()) || $argument->type_def() !== $call->parameter_type($i)
				|| $parameters[$i]->mode === passing_mode::reference || $value->conversion($i) !== value_conversion::identity) return false;
		}
		return true;
	}

	/** STATIC METHODS */
	private static function nullable_word(type_definition $type): bool
	{
		return Resolved_Value::implicit_nullable_payload($type)?->signed_word_scalar() ?? false;
	}

	/** Only direct receiver-field copies participate in the scoped lowering pool. */
	private static function receiver_scratch_field(ast_expression $value): bool
	{
		return $value instanceof ast_field_expression && $value->receiver instanceof ast_this_expression
			&& $value->type_def() instanceof generic_parameter_type;
	}

	/** Count the independently guarded fixed field copies in a side-effect-free test. */
	private static function receiver_test_scratch(ast_expression $value): ?int
	{
		if ($value instanceof ast_not_expression) return self::receiver_test_scratch($value->operand);
		if ($value instanceof ast_name_expression || $value instanceof ast_keyword_expression) return 0;
		if (!$value instanceof ast_binary_expression) return null;
		if ($value->operator->lazy()) {
			$left = self::receiver_test_scratch($value->left);
			$right = self::receiver_test_scratch($value->right);
			return $left === null || $right === null ? null : $left + $right;
		}
		if (!in_array($value->operator, [binary_operator::identical, binary_operator::not_identical,
			binary_operator::equal, binary_operator::not_equal], true)
			|| !self::receiver_scratch_field($value->left) || !self::receiver_scratch_field($value->right)
			|| $value->left->type_def() !== $value->right->type_def()
			|| $value->left->type_def()->promises(Generic_Capabilities::INTEGER)) return null;
		return 2;
	}

	/** Complete receiver tests retire before the terminal literal acquires its receiver fields. */
	private static function reusable_receiver_places(ast_function_body $body): int
	{
		$terminal = $body->statements[array_key_last($body->statements)] ?? null;
		$value = $terminal instanceof ast_return_statement ? $terminal->value : null;
		if (!$value?->type_def() instanceof record_type_definition || !($constructor = $value->record_call ?? null)
			|| !array_all($constructor->arguments, self::receiver_scratch_field(...))) return 0;
		$copies = 0;
		foreach ($body->statements as $statement) {
			if (!$statement instanceof ast_if_statement) continue;
			foreach ($statement->arms as $arm) {
				if ($arm->condition) $copies += self::receiver_test_scratch($arm->condition) ?? 0;
			}
		}
		// A comparison holds two operands. Each short-circuit leaf retires before the next leaf or the result.
		return max(0, $copies - max(0, 2 - count($constructor->arguments)));
	}

	public static function has_destination(ast_function_declaration $fn): bool
	{
		return array_any($fn->parameters, static fn($p) => $p->mode === passing_mode::reference && $p->type_def() instanceof generic_parameter_type);
	}

	/** Keep binder identity while the ordinary body is being prepared. */
	public static function begin(ast_function_declaration $fn): ?self
	{
		if (!self::has_callback($fn) && record_projection::applies($fn)) {
			$binders = record_projection::body_binders($fn);
			foreach ($fn->parameters as $parameter) {
				$type = $parameter->type_def();
				if ($parameter->mode === passing_mode::value) continue;
				if (native_index_layout::of($type) === native_index_layout::table) return new self($type->collection_element(), $binders, $type, new record_projection());
				if ($type instanceof dense_storage_type && $type->element_type instanceof generic_parameter_type)
					return new self($type->element_type, $binders, $type, new record_projection());
			}
			return new self($fn->return_type_def(), $binders, null, new record_projection());
		}
		$collection = self::receiver($fn);
		$binders = array_values($fn->generic_arguments);
		$result = $fn->return_type_def();
		$layout = native_index_layout::of($collection);
		// Nested vectors operate on the inner binder. A table instead binds its actual value position.
		$element = match (true) {
			$collection instanceof buffer_type_definition => $collection->element_type,
			$layout === native_index_layout::table => $collection->collection_element(),
			$collection !== null, $result->signed_word_scalar() && self::has_callback($fn) => $binders[0],
			count($binders) === 1 && ($result->scalar_kind() === value_kind::boolean || $result->return_behavior() === return_behavior::no_value
				|| ($result->signed_word_scalar() && $binders[0]->promises(Generic_Capabilities::INTEGER))) => $binders[0],
			default => $result,
		};
		$contract = new self($element, $binders, $collection);
		if ($layout === native_index_layout::dense && native_index_layout::of($result) === native_index_layout::dense
			&& in_array($result->collection_element(), $binders, true) && ($result !== $collection || self::has_callback($fn))) {
			$contract->vector_output = $result;
			return $contract;
		}
		$contract->whole = generic_call_binding::collection($result)
			|| (!$collection && count($binders) > 1 && self::has_destination($fn) && !self::has_callback($fn))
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
		return $collection || $element instanceof generic_parameter_type ? $contract
			: Generic_Routes::unavailable($fn, 'element.no_element', __METHOD__, __LINE__);
	}

	private static function has_callback(ast_function_declaration $fn): bool
	{
		return array_any($fn->parameters, static fn($p) => $p->type_def() instanceof callback_type_definition);
	}

	/** Qualify a receiver by its declared binders, independently of the concrete application. */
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
