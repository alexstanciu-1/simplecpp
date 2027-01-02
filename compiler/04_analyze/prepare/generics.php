<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/element_provider.php';
require_once __DIR__ . '/generic_routes.php';

/**
 * Symbolic element with only the operations promised by its binder.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class generic_parameter_type extends type_definition
{
	use stored_value_type;
	use hash_family_cache;

	/** PROPERTIES */
	private ?type_definition $positional = null;
	private int $flags /** uint32 */;

	/** CONSTRUCTOR */
	public function __construct(string $name, int $flags /** int64 */)
	{
		parent::__construct($name);
		$this->flags = Generic_Capabilities::closure($flags);
	}

	/** METHODS */
	public function promises(int $flag /** uint32 */): bool
	{
		return ($this->flags & $flag) === $flag;
	}

	/** An Integer binder supplies scalar operations even when its physical word is unknown. */
	public function has_scalar_storage_effects(): bool
	{
		return $this->promises(Generic_Capabilities::INTEGER);
	}

	public function has_hash_policy(): bool
	{
		return $this->promises(Generic_Capabilities::HASH_KEY);
	}

	public function promises_default(): bool
	{
		return $this->promises(Generic_Capabilities::DEFAULT_INIT);
	}

	/** Symbolic delivery obligation. The substituted body checks the concrete slot again. */
	public function supports_move_assignment(): bool
	{
		return $this->supports_value_move();
	}

	public function supports_value_move(): bool
	{
		return $this->promises(Generic_Capabilities::MOVE);
	}

	public function supports_value_copy(): bool
	{
		return $this->promises(Generic_Capabilities::COPY);
	}

	public function supports_compound(binary_operator $operator): bool
	{
		return $this->promises(Generic_Capabilities::INTEGER)
			&& (type_registry::integer_guarantee($operator, true, true, true) !== null
				|| type_registry::integer_guarantee($operator, true, false, true) !== null);
	}

	public function integer_operation(binary_operator $operator): bool
	{
		return $this->promises(Generic_Capabilities::INTEGER)
			&& type_registry::integer_guarantee($operator, true, true) === 'binder';
	}

	/** Integer predicates and calculations carry the same effects as concrete operations. */
	public function numeric_execution_strategy(binary_operator $operator): ?numeric_execution
	{
		if (!$this->promises(Generic_Capabilities::INTEGER)) return null;
		return match (type_registry::integer_guarantee($operator, true, true)) {
			'boolean' => numeric_execution::predicate,
			'binder' => numeric_execution::native_word,
			default => null,
		};
	}

	/** Only same-binder results reach this point after promotion. Equatable alone grants strict identity. */
	public function binary_result(binary_operator $operator, type_definition $right): ?type_definition
	{
		if ($right !== $this) return null;
		if ($this->integer_operation($operator)) return $this;
		$predicate = $this->promises(Generic_Capabilities::INTEGER)
			? type_registry::integer_guarantee($operator, true, true) === 'boolean'
			: $this->promises(Generic_Capabilities::EQUALITY)
				&& ($operator === binary_operator::identical || $operator === binary_operator::not_identical);
		return $predicate ? type_registry::boolean() : null;
	}

	public function supports_update(update_operator $operator): bool
	{
		return $this->promises(Generic_Capabilities::INTEGER) && in_array($operator, type_registry::INTEGER_UPDATES, true);
	}

	public function unary_result(unary_operator $operator): ?type_definition
	{
		return $this->promises(Generic_Capabilities::INTEGER) && in_array($operator, type_registry::INTEGER_UNARY, true) ? $this : null;
	}

	public function supports_scalar_condition(): bool
	{
		return $this->promises(Generic_Capabilities::INTEGER) && type_registry::INTEGER_CONDITION;
	}

	public function collection_type(string $family, ?type_definition $key): ?type_definition
	{
		if ($key !== null || !$this->promises(Generic_Capabilities::ELEMENT)) return null;
		if ($this->positional?->collection_family() === $family) return $this->positional;
		$collection = type_registry::application_collection($family, $this, null);
		if (native_index_layout::of($collection) !== native_index_layout::dense) return null;
		return $this->positional = $collection;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function cpp_type(): string
	{
		throw new \LogicException('An abstract generic argument has no native representation');
	}
}

/**
 * Stable callable slot and private implementation of one requested specialization.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class generic_function_instance
{
	public private(set) symbol_entry $target;
	public private(set) ?ast_function_declaration $origin = null;
	public private(set) ?ast_function_declaration $function = null;

	/** @param type_definition[] $arguments Ordered concrete bindings for this specialization. */
	public function __construct(public private(set) symbol_entry $family,
		public private(set) array $arguments /** list<type_definition> */, public private(set) string $family_key)
	{
		$this->target = new symbol_entry();
	}

	/** Replace the callable only after its concrete signature is settled. */
	public function replace(ast_function_declaration $origin, ast_function_declaration $function): void
	{
		$this->origin = $origin;
		$this->function = $function;
		$this->target->publish($function);
	}
}

/**
 * A closed value can supply storage directly or through its managed element operations.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class generic_storage_provider
{
	public private(set) string $slot;
	public private(set) bool $element;

	public function __construct(string $slot, bool $element = false)
	{
		$this->slot = $slot;
		$this->element = $element;
	}
}

/**
 * A direct substitution borrows the family signature. Only a typed target or a record bridge needs a private declaration.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class generic_call_binding implements prepared_call_target, callable_signature
{
	/** PROPERTIES */
	public private(set) ?shared_generic_plan $shared_plan = null;
	private ?symbol_entry $typed_target = null;
	/** @var array<int,true> By-value inputs requiring physical snapshots. */
	public private(set) array $physical_inputs = [];

	/** @var list<type_definition> Bound canonical input types, including repeated nested applications. */
	private array $parameters = [];
	private type_definition $output;
	/** @var array<string,record_type_definition> Physical owners local to the bound algorithm. */
	public private(set) array $temporary_types = [];

	/** CONSTRUCTOR */
	/** @param list<type_definition> $generic_arguments */
	private function __construct(public private(set) symbol_entry $generic_family, public private(set) array $generic_arguments,
		public private(set) ?record_type_definition $receiver = null)
	{
	}

	/** METHODS */
	/** An explicit child with a fully bound free signature can use its ordinary ABI. */
	public function closed(): bool
	{
		return !$this->receiver
			&& !array_any($this->generic_arguments, Generic_Capabilities::symbolic(...));
	}

	public function closed_specialization(): bool
	{
		return $this->generic_family->declaration()->physical_specialization && $this->closed();
	}

	public function direct_signature(): callable_signature
	{
		return $this->typed_target?->direct_signature() ?? $this;
	}

	public function name(): string
	{
		$fn = $this->generic_family->declaration();
		return ($fn->generic_method_origin ?? $fn)->name();
	}

	public function parameter_type(int $index): type_definition
	{
		return $this->parameters[$index];
	}

	public function return_type_def(): type_definition
	{
		return $this->output;
	}

	public function clear_temporaries(): void
	{
		$this->temporary_types = [];
	}

	/** Rebind only demanded owner applications after the symbolic body has settled. */
	public function bind_temporaries(record_projection $record, scope $symbols, Dependency_Watches $dependencies): bool
	{
		$binders = record_projection::binders($this->generic_family->declaration());
		$types = [];
		foreach ($record->temporaries as $key => $type) {
			$bound = $this->substitute($binders, $type, $symbols, $dependencies);
			if (!$bound instanceof record_type_definition) return false;
			if (Collection_Roles::mask($type) ? !Physical_Storage::owner_offsets($bound)
				: !Element_Provider::writable_product($bound)) return false;
			$types[$key] = $bound;
		}
		$this->temporary_types = $types;
		return true;
	}

	/** Rebuild open applications with the same canonical factory used for explicit source types.
	 * @param list<type_definition> $binders
	 */
	private function substitute(array $binders, type_definition $type, ?scope $symbols = null, ?Dependency_Watches $dependencies = null): ?type_definition
	{
		if ($type instanceof generic_parameter_type) {
			$index = array_search($type, $binders, true);
			return $index === false ? null : $this->generic_arguments[$index];
		}
		if ($type instanceof carrier_type_definition && ($open = operation_requirements::projected_payload($type))) {
			$payload = $this->substitute($binders, $open, $symbols, $dependencies);
			if (!$payload instanceof record_type_definition) return null;
			if ($type instanceof nullable_record_type_definition) {
				return Type_Resolution::open_vector_carrier($payload) || nullable_record_type_definition::reserved_owner($payload)
					? $payload->nullable_type() : null;
			}
			$syntax = $this->generic_family->declaration()->return_type_reference;
			return aggregate_result_type_definition::eligible($payload) && Type_Resolution::collection_result($type->family, $payload, $syntax)
				? aggregate_result_type_definition::of($type->family, $payload) : null;
		}
		if ($type instanceof record_type_definition && ($application = $type->application) && $symbols) {
			$arguments = [];
			foreach ($application->arguments as $child) {
				$value = $this->substitute($binders, $child, $symbols, $dependencies);
				if (!$value) return null;
				$arguments[] = $value;
			}
			$family = $application->origin;
			$result = $family->specialize($arguments, $symbols->entry($family->symbol_key()), $dependencies);
			if (!$result->layout_ready()) {
				$active = $failed = [];
				$result->prepare_layout($symbols, $active, null, $failed);
			}
			return $result;
		}
		if ($type instanceof stored_callable_source) {
			$original = $type->invocation_signature();
			if (!array_any([$original->result, ...$original->inputs], Generic_Capabilities::symbolic(...))) return $type;
			$signature = $this->substitute($binders, $original, $symbols, $dependencies);
			return $signature instanceof callback_type_definition ? callable_signature_index::element($signature) : null;
		}
		if ($type instanceof callback_type_definition) {
			$result = $this->substitute($binders, $type->result, $symbols, $dependencies);
			if (!Type_Resolution::callback_component($result)) return null;
			$inputs = $modes = [];
			foreach ($type->inputs as $i => $input) {
				$value = $this->substitute($binders, $input, $symbols, $dependencies);
				$mode = $type->input_mode($i);
				if (!Type_Resolution::callback_component($value, $mode) || $value->result_protocol()) return null;
				$inputs[] = $value;
				if ($mode !== passing_mode::value) $modes[$i] = $mode;
			}
			return new callback_type_definition($result, $inputs, $modes, $type->reference_origin, $type->variadic_slot);
		}
		if ($type instanceof buffer_type_definition) {
			$element = $this->substitute($binders, $type->element_type, $symbols, $dependencies);
			if (!$element || (Generic_Policy::compact_buffers() && !Element_Provider::range($element))) return null;
			$owner = $element->buffer_type($type->wide, $type->inline);
			return $owner->storage_bound() <= Generic_Capabilities::FRAME_BYTES ? $owner : null;
		}
		if ($type instanceof native_index_storage_type && $type->supports_standard_projection()) {
			$value = $this->substitute($binders, $type->collection_element(), $symbols, $dependencies);
			$key = $type->collection_key();
			if ($key !== null) {
				$key = $this->substitute($binders, $key, $symbols, $dependencies);
				if ($key === null) return null;
			}
			return $value === null ? null : Type_Resolution::collection($type->collection_family(), $value, $key);
		}
		return $type;
	}

	/** A transitive by-value copy can need more than the direct borrow. */
	public function supplies(shared_generic_plan $plan): bool
	{
		$actuals = Generic_Requirements::actuals($plan, $this);
		// One shared activation can own several simultaneous snapshots. If their
		// maximum charge exceeds the shared frame, reject this descriptor binding.
		foreach ($actuals as $argument) {
			if (!$plan->fits_inline_argument($argument)) return false;
		}
		// Record member projections cannot stand in for the independent vector result.
		if ($plan->vector_output && $this->generic_arguments[0] instanceof record_type_definition) return false;
		if ($plan->vector_output && !in_array(generic_collection_layout::of($this->output),
			[generic_collection_layout::vector, generic_collection_layout::vector_bool], true)) return false;
		if (!$plan->record && $plan->equality && self::equality_provider($this->generic_arguments[$plan->result]) === null) return false;
		if (!$plan->whole || !$plan->shapes) {
			if ($plan->collection === generic_collection_projection::table) {
				if (!self::table_policy($this->parameters[0])) return false;
				if (isset($plan->uses['presence']) && Element_Provider::presence($this->parameters[0]->collection_element()) === null) return false;
			}
			if ($plan->collection === generic_collection_projection::rows) return Element_Provider::fixed_slot($this->generic_arguments[0]) && in_array(vector_storage_kind::of($this->parameters[0]), [vector_storage_kind::sequence, vector_storage_kind::text_rows], true)
				&& in_array(generic_collection_layout::of($this->parameters[0]->element_type), [generic_collection_layout::vector, generic_collection_layout::vector_string, generic_collection_layout::sequence], true);
			if (in_array($plan->collection, [generic_collection_projection::dense, generic_collection_projection::header], true)) {
				// A local owner has no receiver parameter. Its result binder supplies the heap or inline range.
				if (Generic_Policy::projected_locals() && (isset($plan->uses['buffer']) || isset($plan->uses['inline-buffer']))
					&& !in_array(count($this->generic_arguments), $plan->inputs, true)) {
					if (!Element_Provider::range($this->generic_arguments[$plan->result])) return false;
				} elseif (!self::vector_operations($this->parameters[0], $plan->uses, $plan->collection === generic_collection_projection::dense)) return false;
				if ($plan->collection === generic_collection_projection::header) return true;
			}
			// Whole-value replacement stages both the incoming and displaced records.
			// Its range descriptor supplies commit and drop without exposing any collection operation.
			$replace = $plan->replacement_snapshots;
			foreach ($actuals as $type) {
				if ($plan->storage_only ? Element_Provider::borrow($type) : Element_Provider::fixed_slot($type)) continue;
				if ($replace === null || !Element_Provider::staged_replacement($type, $replace)) return false;
			}
			return true;
		}
		// A borrowed container can copy its retained storage without exposing any element.
		if (!self::collection($this->output) && array_any($actuals, static fn($type): bool => !self::addressable($type))) return false;
		// An intermediate composed binding may have no independent descriptor at the call boundary.
		foreach ($plan->value_projections() as $reference) {
			if ($reference->kind !== generic_projection::storage) continue;
			$slot = $reference->slot;
			if (!isset($this->generic_arguments[$slot]) && !in_array($slot, $plan->inputs, true)) return false;
			$type = Generic_Requirements::source($plan, $this, $reference);
			if (!self::copy_provider($type)) return false;
		}
		return true;
	}

	/** Only changes to the caller's private convention require new delivery code. */
	public function publish(?shared_generic_plan $plan, ?symbol_entry $typed_target): bool
	{
		$physical = [];
		if (!$this->receiver && $plan && !$plan->record && (!$plan->whole || !$plan->shapes)) foreach ($plan->inputs as $i => $slot) {
			if ($slot >= 0 && !$this->parameters[$i] instanceof callback_type_definition && !self::collection($this->parameters[$i]) && $this->parameters[$i]->scalar_kind() !== value_kind::string) $physical[$i] = true;
		}
		$changed = $this->shared_plan?->convention() !== $plan?->convention() || $this->typed_target !== $typed_target || $physical !== $this->physical_inputs;
		$this->physical_inputs = $physical;
		$this->shared_plan = $plan;
		$this->typed_target = $typed_target;
		return $changed;
	}

	/** Resolve canonical applied types once for method and free collection signatures. */
	private function bind_application(ast_function_declaration $fn, scope $symbols, Dependency_Watches $dependencies): ?self
	{
		$binders = record_projection::binders($fn);
		foreach ($fn->parameters as $parameter) {
			$type = $this->substitute($binders, $parameter->type_def(), $symbols, $dependencies);
			if (!$type) return Generic_Routes::unavailable($parameter, 'binding.parameter_substitution', __METHOD__, __LINE__);
			if ($type instanceof callback_type_definition && Generic_Capabilities::symbolic($parameter->type_def()) && !self::callback_provider($type))
				return Generic_Routes::unavailable($parameter, 'binding.callback_provider', __METHOD__, __LINE__);
			$this->parameters[] = $type;
		}
		$result = $this->substitute($binders, $fn->return_type_def(), $symbols, $dependencies);
		if (!$result) return Generic_Routes::unavailable($fn, 'binding.result_substitution', __METHOD__, __LINE__);
		$this->output = $result;
		return $this;
	}

	/** STATIC METHODS */
	/** Bind the receiver first, then the method arguments. Only the abstract header owns parameter syntax. */
	public static function method(symbol_entry $template, record_type_definition $receiver, ?type_definition $element,
		scope $symbols, Dependency_Watches $dependencies): ?self
	{
		require_once __DIR__ . '/shared_generics.php';
		$fn = $template->declaration();
		$arguments = $receiver->application->arguments;
		if ($element) $arguments[] = $element;
		$binding = new self($template, $arguments, $receiver);
		return $binding->bind_application($fn, $symbols, $dependencies);
	}

	/** @param list<type_definition> $arguments */
	public static function bind(symbol_entry $family, ast_function_declaration $fn, array $arguments, ?scope $symbols = null, ?Dependency_Watches $dependencies = null): ?self
	{
		if ($fn->returns_reference || $fn->is_async || $fn->variadic_slot() !== null) return Generic_Routes::unavailable($fn, 'binding.signature', __METHOD__, __LINE__);
		$binders = array_values($fn->generic_arguments);
		$binding = new self($family, $arguments);
		require_once __DIR__ . '/shared_generics.php';
		if ($symbols && $dependencies && (Collection_Roles::mask($fn->return_type_def())
			|| operation_requirements::projected_payload($fn->return_type_def())
			|| array_any($fn->parameters, static fn($p) => $p->effective_default() !== null
				|| record_projection::row($p->type_def()) !== null || record_projection::fixed_reference($p) !== null
				|| (Resolved_Value::record_layout($p->type_def()) === $p->type_def() && $p->type_def()->application)))) {
			return $binding->bind_application($fn, $symbols, $dependencies);
		}
		$collection = operation_requirements::receiver($fn);
		$reference = operation_requirements::has_destination($fn);
		$ordinary = ($collection || ($reference && $fn->return_type_def()->return_behavior() === return_behavior::no_value) || Physical_Storage::direct_field_word($fn->return_type_def()) || in_array($fn->return_type_def(), $binders, true))
			&& (array_all($arguments, Element_Provider::borrow(...))
				|| ($collection instanceof buffer_type_definition && Generic_Policy::compact_buffers()
					&& array_all($arguments, Element_Provider::range(...))));
		$receiver = ($fn->parameters[0] ?? null)?->type_def();
		$vector = count($binders) === 1 && native_index_layout::of($receiver) === native_index_layout::dense && $receiver->collection_element() === $binders[0];
		// Header observations borrow the receiver. Its element never crosses the call boundary.
		if (!$vector && !$ordinary) foreach ($arguments as $type) if (!self::addressable($type)) return Generic_Routes::unavailable($fn, 'binding.argument_storage', __METHOD__, __LINE__);
		foreach ($fn->parameters as $i => $p) {
			if (($p->mode === passing_mode::reference && !($ordinary && $reference && $p->type_def() instanceof generic_parameter_type)
				&& !($vector && $i === 0) && !($collection && $p->type_def() === $collection)) || $p->effective_default() !== null) return Generic_Routes::unavailable($p, 'binding.parameter_mode', __METHOD__, __LINE__);
			$input = $p->type_def();
			if ($ordinary && $input instanceof callback_type_definition) {
				$concrete = $binding->substitute($binders, $input, $symbols, $dependencies);
				if (!$concrete || !self::callback_provider($concrete)) return Generic_Routes::unavailable($p, 'binding.callback_provider', __METHOD__, __LINE__);
				$binding->parameters[] = $concrete;
				continue;
			}
			if ($collection && $input === $collection) {
				$concrete = $binding->substitute($binders, $input, $symbols, $dependencies);
				if (!$concrete || (native_index_layout::of($concrete) === native_index_layout::dense && !vector_storage_kind::of($concrete))) return Generic_Routes::unavailable($p, 'binding.collection_provider', __METHOD__, __LINE__);
				$binding->parameters[] = $concrete;
				continue;
			}
			$key = native_index_layout::of($collection) === native_index_layout::table && $input === $collection->collection_key();
			if ($ordinary && ($input instanceof generic_parameter_type || ($p->mode === passing_mode::value
				&& ($key || Physical_Storage::direct_field_word($input))))) {
				$binding->parameters[] = $binding->substitute($binders, $input, $symbols, $dependencies);
				continue;
			}
			if (!$input instanceof generic_parameter_type && !Generic_Capabilities::symbolic($input)
				&& !($vector && $input->signed_word_scalar())) return Generic_Routes::unavailable($p, 'binding.parameter_type', __METHOD__, __LINE__);
			$type = $binding->substitute($binders, $input, $symbols, $dependencies);
			if ($type === null) return Generic_Routes::unavailable($p, 'binding.parameter_substitution', __METHOD__, __LINE__);
			if ($vector && $i === 0) {
				if (vector_storage_kind::of($type) === null && !self::addressable($type)) return Generic_Routes::unavailable($p, 'binding.dense_storage', __METHOD__, __LINE__);
			} elseif (!self::addressable($type) && !($vector && $input === $binders[0] && $p->mode === passing_mode::value
				&& vector_storage_kind::transferable($type))) return Generic_Routes::unavailable($p, 'binding.parameter_storage', __METHOD__, __LINE__);
			if ($p->mode === passing_mode::value && self::collection($type) && !self::copy_provider($type)
				&& !($vector && $i > 0 && $input === $binders[0] && $fn->parameters[0]->mode === passing_mode::reference)) return Generic_Routes::unavailable($p, 'binding.collection_copy', __METHOD__, __LINE__);
			$binding->parameters[] = $type;
		}
		$result = $fn->return_type_def();
		$fixed = ($vector || $collection || $reference) && ($result->scalar_kind() === value_kind::boolean || $result->return_behavior() === return_behavior::no_value)
			|| ($ordinary && ($result->scalar_kind() === value_kind::boolean || (value_projection::resolve($result) === value_projection::nullable && $result->operand_payload()->signed_word_scalar())));
		if (!$fixed && !(native_index_layout::of($collection) === native_index_layout::table && $result === $collection->collection_element()) && !$result->signed_word_scalar() && !Generic_Capabilities::symbolic($result)) return Generic_Routes::unavailable($fn, 'binding.result_type', __METHOD__, __LINE__);
		$output = $binding->substitute($binders, $result, $symbols, $dependencies);
		if ($output === null || (!$ordinary && !$fixed && !self::addressable($output) && !($vector && $output->scalar_kind() === value_kind::boolean))) return Generic_Routes::unavailable($fn, 'binding.result_storage', __METHOD__, __LINE__);
		if (self::collection($output) && !self::copy_provider($output) && !($ordinary && Element_Provider::borrow($output))) return Generic_Routes::unavailable($fn, 'binding.result_copy', __METHOD__, __LINE__);
		$binding->output = $output;
		return $binding;
	}

	/** One synchronous input, with an addressable borrow or a private value snapshot. */
	public static function callback_provider(callback_type_definition $type): bool
	{
		if ($type->reference_origin !== null || $type->variadic_slot !== null || count($type->inputs) !== 1
			|| (!Physical_Storage::direct_field_word($type->result) && !Physical_Storage::byte_member($type->result)
				&& !$type->result instanceof generic_parameter_type)) return false;
		$input = $type->inputs[0];
		if ($input instanceof generic_parameter_type) return true;
		return match ($type->input_mode(0)) {
			passing_mode::reference => Physical_Storage::normalized_word_slot($input),
			passing_mode::readonly_reference => Physical_Storage::normalized_word_slot($input)
				|| (native_index_layout::of($input) === native_index_layout::dense && vector_storage_kind::of($input) !== null),
			passing_mode::value => Physical_Storage::direct_field_word($input) || Physical_Storage::byte_member($input)
				|| Resolved_Value::storage_mode($input) === value_storage_mode::shared,
			default => false,
		};
	}

	/** A vector can widen a compact tag on delivery. Other elements need a compatible physical transfer.
	 * @param array<string,true> $uses */
	public static function vector_operations(type_definition $receiver, array $uses, bool $slots): bool
	{
		if (!vector_storage_kind::of($receiver)) return false;
		$element = $receiver->element_type;
		if ($receiver instanceof buffer_type_definition && Generic_Policy::compact_buffers()) return Element_Provider::range($element);
		if (isset($uses['remove']) && !vector_storage_kind::removable($element)) return false;
		if (!$slots && !isset($uses['insert'])) return true;
		if (isset($uses['replace'])) return vector_storage_kind::replaceable($element);
		return vector_storage_kind::transferable($element);
	}

	/** Only representations with established exact equality use this projection. */
	public static function equality_provider(type_definition $type): ?string
	{
		if ($type->scalar_kind() === value_kind::string) return 'text';
		if (Resolved_Value::storage_mode($type) === value_storage_mode::shared) return 'word';
		if ($type->scalar_kind() === value_kind::boolean) return '8';
		if ($type->scalar_kind() === value_kind::floating) return 'f64';
		if (value_projection::resolve($type) === value_projection::nullable && Physical_Storage::normalized_word_slot($type->operand_payload())) return 'optional';
		if ($type instanceof enum_type_definition) $type = $type->storage();
		if ($type->integer_value_bits() !== null) {
			$bits = 8 * Physical_Storage::integer_stride($type);
			return $bits === 64 ? 'word' : (string)$bits;
		}
		return null;
	}

	/** Use the native key policy only for layouts with published entry and traversal operations. */
	public static function table_policy(type_definition $type): ?string
	{
		if (!$type instanceof hash_type_definition) return null;
		$element = $type->collection_element();
		$key = $type->collection_key();
		if ($element->signed_word_scalar() && Resolved_Value::storage_mode($key) === value_storage_mode::shared) return 'hash_owner';
		if ($key->signed_word_scalar() || $key->scalar_kind() === value_kind::string) {
			if (Element_Provider::presence($element) === 'word')
				return $key->signed_word_scalar() ? 'hash_optional_word' : 'hash_string_optional_word';
			if (Resolved_Value::shared_payload($element) !== null)
				return $key->signed_word_scalar() ? 'hash_integer_owner' : 'hash_callable';
			if (Element_Provider::writable_product($element) && $element->declaration->is_data
				&& vector_storage_kind::plain_slot($element, true))
				return $key->signed_word_scalar() ? 'hash_record' : 'hash_record_string';
		}
		return (generic_collection_layout::of($type) ?? $type->normalized_word_table())?->table_policy();
	}

	public static function collection(type_definition $type): bool
	{
		return $type instanceof dense_storage_type || (native_index_layout::of($type) === native_index_layout::table && $type->supports_standard_projection());
	}

	/** Borrowed collection addresses are opaque. Preserve specialization outside the qualified providers. */
	private static function addressable(type_definition $type): bool
	{
		return self::copy_provider($type) || (native_index_layout::of($type) === native_index_layout::dense
			&& native_index_layout::of($type->collection_element()) === native_index_layout::dense && self::copy_provider($type->collection_element()));
	}

	/** Independent copy and drop for a closed call value. Physical word slots still require their own width. */
	public static function storage_provider(type_definition $type): ?generic_storage_provider
	{
		// Exact storage and identity preserve all bits even outside the arithmetic domain.
		if (type_registry::is_numeric_scalar($type) || $type->integer_value_bits() === 64) return new generic_storage_provider('word');
		if ($slot = Element_Provider::managed_slot($type)) return new generic_storage_provider($slot, element: true);
		$slot = $type->scalar_kind() === value_kind::string ? 'string' : generic_collection_layout::of($type)?->value;
		return $slot === null ? null : new generic_storage_provider($slot);
	}

	private static function copy_provider(type_definition $type): bool
	{
		return Generic_Capabilities::symbolic($type) || self::storage_provider($type) !== null;
	}
}

/**
 * Own concrete generic instances and prepare only those demanded by current bodies.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class Generic_Functions
{
	/** PROPERTIES */
	/** @var array<string,generic_function_instance> Concrete argument identities joined with family identity. */
	private array $instances /** array<string,generic_function_instance> */ = [];
	/** @var array<int,array<string,array{ast_node,?string}>> Live caller edges to interned instances. */
	private array $demands /** array<int,array<string,array{ast_node,?string}>> */ = [];
	/** @var array<int,list<string>> Reachable instance keys, including calls resolved through a record bridge. */
	private array $resolved_instances = [];
	/** @var array<string,ast_function_declaration> Implementations published by the preceding successful preparation. */
	private array $published /** array<string,ast_function_declaration> */ = [];
	/** @var array<string,ast_function_declaration> Live shared algorithm owners. */
	public private(set) array $shared = [];
	/** @var array<int,string> Source owning each live direct call edge. */
	private array $caller_sources = [];
	/** @var array<int,list<array{generic_call_binding,ast_node}>> */
	private array $bindings = [];
	/** @var array<int,ast_function_declaration> Explicit closed callees wait for their shared caller to be reachable. */
	private array $shared_callers = [];
	/** @var array<string,generic_visibility> Complete optimizer dependencies by consuming source. */
	public private(set) array $visibility = [];

	/** METHODS */
	/** Track route changes even when the callable's source signature stays stable. @param array<string,array<string,string>> $routes */
	public function collect_routes(array &$routes): void
	{
		foreach ($this->resolved_instances as $id => $keys) {
			if (!isset($this->caller_sources[$id])) continue;
			foreach ($keys as $key) {
				$function = $this->instances[$key]->function ?? null;
				if ($plan = $function?->shared_body?->shared_plan)
					$routes[$this->caller_sources[$id]][$function->symbol_key()] = serialize([$plan->name, $plan->convention()]);
			}
		}
	}

	/** Give the caller a settled signature and defer body work to its owning source. @param type_definition[] $arguments */
	public function request(ast_function_body $caller, symbol_entry $family, ast_function_declaration $origin,
		array $arguments /** list<type_definition> */, scope $symbols, Dependency_Watches $dependencies, ast_node $site): symbol_entry|generic_call_binding
	{
		$owner = $caller->parent;
		$binding = Generic_Routes::attempt(static fn() => generic_call_binding::bind($family, $origin, $arguments, $symbols, $dependencies), $reason);
		if ($origin instanceof library_generic) {
			if (!$binding || ((!$owner->is_symbolic_generic() || $binding->closed()) && !$binding->supplies($origin->shared_plan))) {
				Generic_Routes::decline($caller, 'import.provider', __METHOD__, __LINE__);
				throw new diagnostic($site->source(), $site->byte_start(), 'Unavailable descriptor for imported generic ' . $origin->name());
			}
			Generic_Routes::record($origin, 'shared', 'imported', __METHOD__, __LINE__);
			$binding->publish($origin->shared_plan, null);
			return $binding;
		}
		if ($binding !== null) {
			if (!$owner->is_symbolic_generic() || $binding->closed()) {
				$id = spl_object_id($caller);
				if ($owner->is_symbolic_generic()) $this->shared_callers[$id] = $owner;
				$this->bindings[$id][] = [$binding, $site];
				$this->caller_sources[$id] = $caller->dependency_source_key();
			}
			return $binding;
		}
		Generic_Routes::record($origin, 'request', $origin->physical_specialization ? 'policy.explicit'
			: 'binding.unavailable', __METHOD__, __LINE__);
		$key = $this->intern($family, $origin, $arguments, $symbols, $dependencies);
		if (!$owner->is_symbolic_generic()) {
			$this->demands[spl_object_id($caller)][$key] ??= [$site, $reason];
			$this->caller_sources[spl_object_id($caller)] = $caller->dependency_source_key();
		}
		return $this->instances[$key]->target;
	}

	/** @param list<type_definition> $arguments */
	private function intern(symbol_entry $family, ast_function_declaration $origin, array $arguments, scope $symbols, Dependency_Watches $dependencies): string
	{
		$key = spl_object_id($family) . ':' . implode(':', array_map(spl_object_id(...), $arguments));
		$item = $this->instances[$key] ?? new generic_function_instance($family, $arguments, $origin->symbol_key());
		if ($item->origin !== $origin || !$item->function->return_type_ready()) {
			$this->signature($item, $origin, $symbols, $dependencies);
		}
		$this->instances[$key] = $item;
		return $key;
	}

	/** Resolve only reachable sites once all symbolic summaries are available. @return array<string,array{ast_node,?string}> */
	private function resolve_calls(int $id, ?Shared_Generics $graph, scope $symbols, Dependency_Watches $dependencies, ?preparation_work $work): array
	{
		$keys = $this->demands[$id] ?? [];
		foreach ($this->bindings[$id] ?? [] as [$binding, $site]) {
			$family = $binding->generic_family;
			$origin = $family->declaration();
			// Preserve the prepared call binding. The declaration controls physical publication only.
			$reason = null;
			$plan = $origin->physical_specialization ? null : Generic_Routes::attempt(
				fn() => $graph?->demand($origin, $symbols, $this->caller_sources[$id], $binding, $dependencies), $reason);
			$typed_target = null;
			if ($plan === null) {
				Generic_Routes::record($origin, 'request', $origin->physical_specialization ? 'policy.explicit'
					: 'plan.declined', __METHOD__, __LINE__);
				$key = $this->intern($family, $origin, $binding->generic_arguments, $symbols, $dependencies);
				$keys[$key] ??= [$site, $reason];
				$typed_target = $this->instances[$key]->target;
			}
			if ($binding->publish($plan, $typed_target)) $work?->change_source($this->caller_sources[$id]);
		}
		// A deferred binding can select an instance whose shared ABI changes even
		// when its signature symbol stays stable. Publish only this pass's live calls.
		if ($keys) $this->resolved_instances[$id] = array_keys($keys);
		return $keys;
	}

	public function forget(dependency_watcher $caller): void
	{
		$id = spl_object_id($caller);
		unset($this->resolved_instances[$id], $this->shared_callers[$id], $this->bindings[$id], $this->demands[$id], $this->caller_sources[$id]);
	}

	/** Materialize a private instance with a canonical native name and concrete parameter bindings. */
	private function signature(generic_function_instance $item, ast_function_declaration $origin, scope $symbols, Dependency_Watches $dependencies): void
	{
		// Length-frame every component except the last, preserving existing unary and binary symbols.
		$identity = '';
		$last = array_key_last($item->arguments);
		foreach ($item->arguments as $index => $argument) {
			$part = $argument->concrete_identity();
			$identity .= $index === $last ? $part : strlen($part) . ':' . $part;
		}
		$name = ':generic:' . $origin->short_name . ':' . hash('sha256', $identity);
		Generic_Routes::record($origin, 'signature', 'function.instance', __METHOD__, __LINE__);
		$function = Parser::generic_instance($origin, $name, $item->arguments);
		$function->bind_signature_symbol($item->target);
		try {
			Function_Preparation::signature($function, $symbols, $function, $dependencies);
		} catch (diagnostic|diagnostic_group $error) {
			$dependencies->forget($function);
			throw $error;
		}
		if ($item->function !== null) $dependencies->forget($item->function);
		$item->replace($origin, $function);
	}

	/** Reconcile the current demands with published implementations before lowering any unit. */
	public function prepare(scope $symbols, Dependency_Watches $dependencies, ?preparation_work $work = null, ?Shared_Generics $graph = null): int
	{
		$this->resolved_instances = [];
		$private_bodies = [];
		foreach ($this->instances as $item) {
			$body = $item->function?->optional_body();
			if ($body !== null) $private_bodies[spl_object_id($body)] = true;
		}
		foreach ($this->published as $previous) {
			if ($previous->optional_body() !== null) $private_bodies[spl_object_id($previous->body())] = true;
		}
		$pending = [];
		foreach ($this->demands + $this->bindings as $caller => $_) {
			if (!isset($private_bodies[$caller]) && !isset($this->shared_callers[$caller])) {
				foreach ($this->resolve_calls($caller, $graph, $symbols, $dependencies, $work) as $key => $request) $pending[$key] ??= [[], $request];
			}
		}
		$seen = [];
		$prepared = 0;
		$methods = $dependencies->generic_record_methods();
		$waiting = $this->shared_callers + ($methods?->shared_callers ?? []);
		while ($pending !== [] || $waiting) {
			if (!$pending) {
				// A closed shared call can reach a caller skipped earlier without queuing a physical body.
				$before = count($waiting);
				foreach ($waiting as $caller => $owner) {
					if (!$graph?->reached($owner)) continue;
					unset($waiting[$caller]);
					$methods?->resolve_shared_calls($caller, $graph, $symbols, $dependencies, $work);
					foreach ($this->resolve_calls($caller, $graph, $symbols, $dependencies, $work) as $key => $request)
						$pending[$key] ??= [[], $request];
				}
				if (!$pending) {
					if (count($waiting) === $before) break;
					continue;
				}
			}
			$key = array_key_first($pending);
			[$ancestors, [$site, $reason]] = $pending[$key];
			unset($pending[$key]);
			if (isset($seen[$key])) continue;
			$seen[$key] = true;
			$item = $this->instances[$key];
			$origin = $item->family->declaration();
			if (!$origin instanceof ast_function_declaration || !$origin->is_generic_template()) {
				throw new \LogicException('Generic demand survived removal of its family');
			}
			if ($item->origin !== $origin || !$item->function->return_type_ready()) {
				$this->signature($item, $origin, $symbols, $dependencies);
			}
			$function = $item->function;
			if (!$origin->physical_specialization && $graph && $origin->generic_summary?->record && Generic_Routes::attempt(
				static fn() => $graph->demand($origin, $symbols, $function->dependency_source_key(), $function), $reason)) {
				if (!$function->shared_body && ($prior = $function->optional_body())) {
					$dependencies->forget($prior);
					$prior->reset_preparation();
				}
				Generic_Routes::record($origin, 'bridge', 'function.record', __METHOD__, __LINE__);
				$function->bind_shared_body($origin);
				continue;
			}
			if (!$origin->physical_specialization) {
				throw Generic_Routes::failure($origin, $site, $item->arguments, $reason ?? 'plan.provider');
			}
			Generic_Routes::record($origin, 'concrete', 'policy.explicit', __METHOD__, __LINE__);
			$function->bind_shared_body(null);
			if ($function->optional_body() === null) Parser::generic_body($function);
			$body = $function->body();
			if (!$body->is_prepared()) {
				(new Preparation())->function_body($body, $symbols, null, $dependencies);
				$work?->change_source($function->dependency_source_key());
				++$prepared;
			}
			$ancestors[$item->family_key] = $key;
			foreach ($this->resolve_calls(spl_object_id($body), $graph, $symbols, $dependencies, $work) as $callee => $request) {
				$family = $this->instances[$callee]->family_key;
				if (isset($ancestors[$family]) && $ancestors[$family] !== $callee) {
					throw new diagnostic($origin->source(), $origin->byte_start(), 'Recursive generic calls cannot change the type argument: ' . $family);
				}
				$pending[$callee] ??= [$ancestors, $request];
			}
		}
		foreach ($this->published as $key => $previous) {
			if (!isset($seen[$key]) || $this->instances[$key]->function !== $previous) $this->retire($key, $dependencies, $work);
		}
		foreach ($this->instances as $key => $item) {
			if (!isset($seen[$key])) {
				$dependencies->forget($item->function);
				$body = $item->function->optional_body();
				if ($body !== null) $dependencies->forget($body);
				unset($this->instances[$key]);
				continue;
			}
			if ($item->function->shared_body && !isset($this->published[$key])) $work?->change_source($item->function->dependency_source_key());
			$item->function->root()->publish_generic($item->origin, $item->function);
			$this->published[$key] = $item->function;
		}
		return $prepared;
	}

	/** Publish the shared plans and expose each requested body to the sources that call it. */
	public function publish_graph(Shared_Generics $graph, ?preparation_work $work): void
	{
		$this->shared = $graph->publish($this->shared, $work);
		foreach ($this->resolved_instances as $id => $keys) {
			if (!isset($this->caller_sources[$id])) continue;
			foreach ($keys as $key) {
				if ($plan = ($this->instances[$key] ?? null)?->function?->shared_body?->shared_plan)
					$graph->expose($this->caller_sources[$id], $plan);
			}
		}
		$this->visibility = $graph->visibility();
	}

	/** Detach the prior implementation and emit its defining unit again if needed. */
	private function retire(string $key, Dependency_Watches $dependencies, ?preparation_work $work): void
	{
		$previous = $this->published[$key] ?? null;
		if ($previous === null) return;
		$previous->root()->retire_generic($this->instances[$key]->family_key, $previous);
		if ($previous->optional_body() !== null) $dependencies->forget($previous->body());
		$dependencies->forget($previous);
		$work?->change_source($previous->dependency_source_key());
		unset($this->published[$key]);
	}

	public function count(): int /** uint32 */
	{
		return count($this->published);
	}

	/** STATIC METHODS */
	/**
	 * Check the declaration contract and bind its abstract type argument.
	 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
	 */
	#[Action('settle_template')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_SIGNATURE)]
	public static function settle_template(ast_function_declaration $function): void
	{
		if ($function->parent instanceof ast_method_owner) {
			throw new diagnostic($function->source(), $function->byte_start(), 'Method type parameters require an authored generic data struct');
		}
		if ($function->is_async || $function->returns_reference) {
			throw new diagnostic($function->source(), $function->byte_start(), 'Generic free functions are synchronous and cannot return by reference');
		}
		$abstract = [];
		foreach ($function->generic_parameters as $name => $flags) {
			if (Type_Resolution::registered_builtin($name)) {
				throw new diagnostic($function->source(), $function->byte_start(), 'A type parameter cannot use a runtime type name: ' . $name);
			}
			$abstract[] = $function->generic_arguments[$name] ?? new generic_parameter_type($name, $flags);
		}
		foreach ($function->parameters as $input) {
			if ($input->type_reference instanceof ast_variadic_type_reference) {
				throw new diagnostic($input->source(), $input->byte_start(), 'Generic free functions require fixed parameters');
			}
		}
		if ($function->generic_arguments === []) $function->bind_generic_arguments($abstract);
	}

	/** Inference uses only a first parameter declared as a read-only borrowed vector of the binder. */
	public static function infers_from_vector(ast_function_declaration $function): bool
	{
		$parameter = $function->parameters[0] ?? null;
		if ($parameter?->mode !== passing_mode::readonly_reference) return false;
		$element = self::vector_element($parameter->type_def());
		return $element !== null && $element === $function->generic_arguments[array_key_first($function->generic_parameters)];
	}

	/** Aliases and qualified imports share the canonical standard vector identity. */
	public static function vector_element(type_definition $type): ?type_definition
	{
		if (native_index_layout::of($type) === native_index_layout::dense) return $type->collection_element();
		$shape = $type instanceof published_collection_application ? $type->standard_arguments() : null;
		return $shape && $shape->collection_key() === null ? $shape->collection_element() : null;
	}

	/** Identify a reference to the binder itself, including when nested in a vector. */
	public static function bare_type(?ast_type_reference $type, string $name): bool
	{
		// A sibling is another type argument in the same list, as in hash<T, K>.
		return $type?->name === $name && $type->first_child === null && $type->next_sibling === null;
	}

}

/**
 * A field may name an inline argument whose declaration appears later in the layout walk.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class pending_generic_argument
{
	public private(set) bool $sparse;

	public function __construct(public private(set) record_type_definition $layout, public private(set) type_definition $argument,
		public private(set) ast_type_reference $site, public private(set) int $flags /** int64 */, public private(set) flavor $flavor,
		public private(set) bool $buffer = false, bool $sparse = false, public private(set) bool $weak_value = false)
	{
		$this->sparse = $sparse;
	}
}

/**
 * Capability admission shared by authored generic functions and value types.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class Generic_Capabilities
{
	public const array FLAGS = type_registry::GENERIC_FLAGS;
	public const int FRAME_BYTES = 2048;
	public const int SLOT_BYTES = 24;
	public const int COPY = self::FLAGS['Copyable'];
	public const int EQUALITY = self::FLAGS['Equatable'];
	public const int DEFAULT_INIT = self::FLAGS['DefaultConstructible'];
	public const int MOVE = self::FLAGS['Movable'];
	public const int ELEMENT = self::FLAGS['Element'];
	public const int INTEGER = self::FLAGS['Integer'];
	public const int HASH_KEY = self::FLAGS['HashKey'];
	public const int COUNTABLE = type_registry::CAPABILITY_FLAGS['Countable'];
	public const int ITERABLE = type_registry::CAPABILITY_FLAGS['Iterable'];
	public const int KEY_ITERABLE = type_registry::CAPABILITY_FLAGS['KeyIterable'];
	public const int COLLECTION = type_registry::CAPABILITY_FLAGS['Collection'];
	public const int POSITIONAL = type_registry::CAPABILITY_FLAGS['List'];
	public const int MAP = type_registry::CAPABILITY_FLAGS['Map'];
	public const int APPEND = type_registry::CAPABILITY_FLAGS['Appendable'];
	public const int REPLACE = type_registry::CAPABILITY_FLAGS['IndexReplaceable'];
	public const int INSERT = type_registry::CAPABILITY_FLAGS['IndexInsertable'];
	public const int ELEMENT_ACCESS = type_registry::CAPABILITY_FLAGS['ElementAccess'];
	public const int WRITABLE_ITERATION = type_registry::CAPABILITY_FLAGS['WritableIteration'];
	/** Omission is a declaration sentinel outside the effective 32-bit domain. */
	public const int IMPLICIT_ELEMENT = -1;

	/** The declaration retains its written mask. Expand the generated transitive guarantees once per binder. */
	public static function closure(int $flags /** int64 */): int /** uint32 */
	{
		if ($flags === self::IMPLICIT_ELEMENT) $flags = self::ELEMENT;
		foreach (type_registry::GENERIC_IMPLICATIONS as $flag => $extra) {
			if ($flags & $flag) $flags |= $extra;
		}
		return $flags;
	}

	/** A symbolic collection contains a binder at any depth. Concrete collection identities remain provider-owned. */
	public static function symbolic(type_definition $type): bool
	{
		if ($type instanceof carrier_type_definition) return self::symbolic($type->payload_type);
		if ($type instanceof callable_signature_source) {
			$signature = $type->invocation_signature();
			return self::symbolic($signature->result) || array_any($signature->inputs, self::symbolic(...));
		}
		if ($application = Resolved_Value::record_layout($type)?->application)
			return array_any($application->arguments, self::symbolic(...));
		if ($type instanceof dense_storage_type) return self::symbolic($type->element_type);
		if (native_index_layout::of($type) === native_index_layout::table) return self::symbolic($type->collection_element()) || self::symbolic($type->collection_key());
		return $type instanceof generic_parameter_type;
	}

	/** Concrete requests retain the provider's publication rules. Open pairs need both binder guarantees. */
	public static function hash_application(type_definition $value, type_definition $key): bool
	{
		if (self::symbolic($key) || self::symbolic($value)) {
			return $key->has_hash_policy() && self::supports_element($key) && self::supports_element($value);
		}
		return $key->hash_key_supported() && $value->supports_collection_copy();
	}

	/** Query only demanded facts. Identity depends on the source flavor, and a declaration may still be pending. */
	public static function missing(type_definition $type, int $flags /** uint32 */, ?flavor $flavor): ?string
	{
		return match (true) {
			($flags & self::INTEGER) && !self::supports_integer($type) => 'Integer',
			($flags & self::HASH_KEY) && !$type->has_hash_policy() => 'HashKey',
			($flags & self::ELEMENT) && !self::supports_element($type) => 'Element',
			($flags & self::MOVE) && !$type->supports_value_move() => 'Movable',
			($flags & self::COPY) && !self::supports_copy($type) => 'Copyable',
			($flags & self::EQUALITY) && !($flavor ? $type->supports_identity($flavor) : self::supports_integer($type)) => 'Equatable',
			($flags & self::DEFAULT_INIT) && !self::supports_default($type) => 'DefaultConstructible',
			default => null,
		};
	}

	/** Semantic role observations of existing native providers and explicitly adopted contracts. */
	public static function observations(type_definition $type): int /** uint32 */
	{
		$flags = $type instanceof record_type_definition && $type->application?->weak_cache
			? self::COUNTABLE | self::ITERABLE | self::KEY_ITERABLE | self::INSERT | self::REPLACE
			: Collection_Roles::mask($type);
		if ($type instanceof counted_collection_type && $type->cardinality_result(collection_cardinality::count)) $flags |= self::COUNTABLE;
		if ($iterator = $type->iteration()) {
			$flags |= self::ITERABLE;
			if ($iterator->iteration_key_type() !== null) $flags |= self::KEY_ITERABLE;
			if ($iterator instanceof writable_iteration_type) $flags |= self::WRITABLE_ITERATION;
		}
		if ($type instanceof appendable_collection_type) $flags |= self::APPEND;
		if ($type instanceof inserting_index_store_type) $flags |= self::INSERT;
		if ($type instanceof index_replace_type) $flags |= self::REPLACE;
		return $flags;
	}

	public static function supports_element(type_definition $type): bool
	{
		if ($type instanceof record_type_definition) return (bool)($type->layout_capabilities() & self::ELEMENT);
		return self::element_evidence($type);
	}

	/** Physical relocation and public move syntax are independent. Require positive lifetime evidence. */
	public static function element_evidence(type_definition $type): bool
	{
		if ($type instanceof generic_parameter_type) return $type->promises(self::ELEMENT);
		if ($type instanceof retained_element_provider) {
			if (!$type->supports_element_arguments()) return false;
			// A symbolic application is checked again once its actual provider is known.
			if (self::symbolic($type)) return true;
		}
		$lifetime = Physical_Storage::lifetime($type);
		return $lifetime && self::element_storage($type, $lifetime);
	}

	/** Consume a complete physical proof before publishing the declaring record's semantic mask. */
	public static function element_storage(type_definition $type, physical_lifetime $lifetime): bool
	{
		return $lifetime->supports_element_storage() && $type->supports_storage()
			&& $type->supports_value_copy() && $type->supports_copy_assignment();
	}

	/** Representation alone does not grant arithmetic to transport types or enums. */
	public static function supports_integer(type_definition $type): bool
	{
		if ($type instanceof generic_parameter_type) return $type->promises(self::INTEGER);
		return type_registry::is_integer_provider($type);
	}

	/** Check the same promises for functions, record substitutions and receiver-bound methods. */
	public static function require_argument(type_definition $type, ast_node $site, int $flags /** int64 */, string $subject, flavor $flavor): void
	{
		$implicit = $flags === self::IMPLICIT_ELEMENT;
		$flags = self::closure($flags);
		$missing = self::missing($type, $flags, $flavor);
		if ($missing === null) {
			if ($type->supports_generic_binding()) return;
			throw new diagnostic($site->source(), $site->byte_start(),
				"$subject has no published generic value transport: " . $type->diagnostic_name());
		}

		$requirement = ($implicit && ($missing === 'Element')) ? 'implicit Element' : $missing;
		$reason = match ($missing) {
			'Element' => !self::supports_copy($type) ? ' (Element requires Copyable)' : '',
			'HashKey' => ' (missing hash key policy)',
			'Integer' => ' (requires an arithmetic integer type)',
			default => '',
		};
		throw new diagnostic($site->source(), $site->byte_start(),
			"$subject must satisfy $requirement: " . $type->diagnostic_name() . $reason);
	}

	private static function supports_default(type_definition $type): bool
	{
		if (!default_construction::of($type)->available()) return false;
		$ctor = $type instanceof record_type_definition ? $type->constructor() : null;
		return !$ctor?->is_private && !$ctor?->is_protected;
	}

	/** Use the same source operation for concrete and constrained values. */
	public static function supports_copy(type_definition $element): bool
	{
		return $element instanceof record_type_definition ? (bool)($element->layout_capabilities() & self::COPY) : $element->supports_value_copy();
	}
}

/**
 * One ordinary callable slot on a particular canonical record specialization.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class generic_record_method
{
	/** PROPERTIES */
	public private(set) ?symbol_entry $target = null;
	public private(set) ?generic_call_binding $binding = null;
	public private(set) ?ast_function_declaration $origin = null;

	/** CONSTRUCTOR */
	public function __construct(public private(set) ast_record_declaration $record, public private(set) string $name,
		public private(set) ?type_definition $element)
	{
	}

	/** METHODS */
	public function bind(generic_call_binding $binding): void
	{
		$this->binding = $binding;
	}

	/** Abstract headers and explicitly specialized implementations use a publishable slot. */
	public function slot(): symbol_entry
	{
		return $this->target ??= new symbol_entry();
	}

	public function settle(ast_function_declaration $origin, ast_function_declaration $method): void
	{
		$this->origin = $origin;
		$this->target->publish($method);
	}
}

/**
 * Prepare receiver-bound methods using the ordinary concrete signature and body workers.
 * Stage 3. Keep binder identities and promises through admission and defer physical providers to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class Generic_Record_Methods
{
	/** PROPERTIES */
	/** @var array<string,generic_record_method> Canonical receiver, authored method, and optional method argument. */
	private array $methods /** array<string,generic_record_method> */ = [];
	/** @var array<int,array<string,array{ast_node,?string}>> First requested site per caller and method, released with the dependency watch. */
	private array $demands /** array<int,array<string,array{ast_node,?string}>> */ = [];
	/** @var array<int,string> Source for each call that depends on a method convention. */
	private array $caller_sources = [];
	/** @var array<int,ast_function_declaration> Closed receiver calls wait for a live symbolic caller. */
	public private(set) array $shared_callers = [];
	/** @var array<string,bool> Abstract check roots in the current publication. */
	private array $templates /** array<string,bool> */ = [];

	/** METHODS */
	/** Expose the selected plan. Recovery can replace the abstract declaration behind an existing binding. */
	public function expose(Shared_Generics $graph): void
	{
		foreach ($this->demands as $id => $keys) {
			if (!isset($this->caller_sources[$id])) continue;
			if (isset($this->shared_callers[$id]) && !$graph->reached($this->shared_callers[$id])) continue;
			foreach ($keys as $key => $_) {
				if ($plan = ($this->methods[$key] ?? null)?->binding?->shared_plan)
					$graph->expose($this->caller_sources[$id], $plan);
			}
		}
	}

	/** Track route changes even when the callable's source signature stays stable. @param array<string,array<string,string>> $routes */
	public function collect_routes(array &$routes): void
	{
		foreach ($this->demands as $id => $keys) {
			if (!isset($this->caller_sources[$id])) continue;
			if (isset($this->shared_callers[$id]) && !$this->shared_callers[$id]->shared_plan) continue;
			foreach ($keys as $key => $_) {
				if (!isset($this->methods[$key])) continue;
				$item = $this->methods[$key];
				if ($plan = $item->binding?->shared_plan)
					$routes[$this->caller_sources[$id]][$item->record->name() . '::' . $item->name . ':' . $item->element?->name] = serialize([$plan->name, $plan->convention()]);
			}
		}
	}

	/** Settle the selected signature and defer body work to preparation of the defining source. */
	public function request(ast_record_declaration $record, ast_function_declaration $origin, scope $symbols,
		Dependency_Watches $dependencies, ?dependency_watcher $caller, ?type_definition $element = null, ?ast_node $site = null): symbol_entry|generic_call_binding
	{
		$key = ($caller === null ? 'template:' : '') . spl_object_id($record) . ':' . $origin->short_name . ':' . ($element === null ? 'ordinary' : spl_object_id($element));
		$item = $this->methods[$key] ?? new generic_record_method($record, $origin->short_name, $element);
		if ($caller && !$item->binding) {
			$template = $this->template($record->generic_origin, $origin, $symbols, $dependencies);
			$binding = Generic_Routes::attempt(static fn() => generic_call_binding::method($template,
				$record->definition, $element, $symbols, $dependencies), $binding_failure);
			if ($binding) $item->bind($binding);
		}
		if (!$item->binding) $this->settle_signature($item, $origin, $symbols, $dependencies);
		$this->methods[$key] = $item;
		$owner = $caller instanceof ast_function_body ? $caller->parent : null;
		$symbolic = $owner?->is_symbolic_generic();
		if ($caller === null) $this->templates[$key] = true;
		elseif (!$symbolic || (!$owner->physical_specialization && !Generic_Capabilities::symbolic($record->definition)
			&& (!$element || !Generic_Capabilities::symbolic($element)))) {
			$id = spl_object_id($caller);
			if ($caller instanceof ast_function_body) $this->caller_sources[$id] = $caller->dependency_source_key();
			if ($symbolic) $this->shared_callers[$id] = $owner;
			$this->demands[$id][$key] ??= [$site ?? $origin, $binding_failure ?? null];
		}
		return $item->binding ?? $item->target;
	}

	public function forget(dependency_watcher $caller): void
	{
		unset($this->demands[spl_object_id($caller)], $this->caller_sources[spl_object_id($caller)], $this->shared_callers[spl_object_id($caller)]);
	}

	/** A source edit replaces the private method without changing its callable slot. */
	private function settle_signature(generic_record_method $item, ast_function_declaration $origin,
		scope $symbols, Dependency_Watches $dependencies): void
	{
		$old = $item->target?->declaration();
		if ($item->origin === $origin && $old?->return_type_ready()) return;
		$method = Parser::generic_method_header($item->record, $origin, $item->element);
		$method->bind_signature_symbol($item->slot());
		try {
			Function_Preparation::signature($method, $symbols, $method, $dependencies);
		} catch (diagnostic|diagnostic_group $error) {
			$dependencies->forget($method);
			throw $error;
		}
		if ($old !== null) $this->retire($old, $dependencies);
		$item->settle($origin, $method);
	}

	/** @return array<string,ast_function_declaration> Qualified abstract owners in the current generation. */
	public function templates(): array
	{
		$result = [];
		foreach ($this->templates as $key => $_) {
			$method = $this->methods[$key]->target->declaration();
			$result[$method->generic_method_origin->name()] = $method;
		}
		return $result;
	}

	/** Settle symbolic members before resolving any edge, independent of source order. */
	public function prepare_templates(scope $symbols, Dependency_Watches $dependencies, ?preparation_work $work): int
	{
		$prepared = 0;
		foreach ($this->templates() as $method) {
			$installed = $method->parent->generic_origin->installed;
			if ($installed) {
				$plan = $installed[$method->short_name];
				$method->summarize_generic($plan);
				$method->publish_shared_plan($plan);
				$method->generic_method_origin->bind_shared_body($method);
				continue;
			}
			if ($method->optional_body() === null) Parser::generic_body($method);
			if (!$method->body()->is_prepared()) {
				(new Preparation())->function_body($method->body(), $symbols, null, $dependencies);
				$work?->change_source($method->dependency_source_key());
				++$prepared;
			}
			$family = $method->parent->generic_origin;
			if (($method->generic_summary?->record?->mutates_receiver ?? true)
				&& (Collection_Roles::source_observation($family, $method->short_name)
					|| Collection_Roles::sparse_traversal_observation($family, $method->short_name))) {
				throw new diagnostic($method->source(), $method->byte_start(), 'Expected a read-only collection operation');
			}
			$method->generic_method_origin->bind_shared_body($method);
		}
		return $prepared;
	}

	/** Follow the closed member edges of one newly reachable shared body. */
	public function resolve_shared_calls(int $caller /** uint64 */, Shared_Generics $graph, scope $symbols,
		Dependency_Watches $dependencies, ?preparation_work $work): void
	{
		foreach ($this->demands[$caller] ?? [] as $key => [$site, $failure]) {
			$item = $this->methods[$key];
			$family = $item->record->generic_origin;
			if ($symbols->entry($family->symbol_key())->declaration() !== $family) continue;
			$origin = $family->method($item->name);
			$this->share($item, $origin, $site, $failure, $graph, $symbols, $dependencies, $work);
		}
	}

	/** Publish one shared method convention for both root and transitive requests. */
	private function share(generic_record_method $item, ast_function_declaration $origin, ast_node $site, ?string $failure,
		?Shared_Generics $graph, scope $symbols, Dependency_Watches $dependencies, ?preparation_work $work): void
	{
		$binding = $item->binding;
		$abstract = $origin->shared_body;
		if (!$origin->physical_specialization && $graph && $binding && $abstract?->generic_summary?->record
			&& ($plan = Generic_Routes::attempt(static fn() => $graph->demand($abstract, $symbols,
				$item->record->definition->dependency_source_key(), $binding, $dependencies), $failure))) {
			if ($binding->publish($plan, null)) $work?->change_source($item->record->definition->dependency_source_key());
			if ($old = $item->target?->declaration()) {
				$this->retire($old, $dependencies);
				$item->target->publish(null);
			}
			return;
		}
		Generic_Routes::record($origin, 'declined', $reason = !$binding ? 'method.binding'
			: (!$abstract?->generic_summary?->record ? 'method.summary' : 'method.plan'), __METHOD__, __LINE__);
		$arguments = $item->record->definition->application->arguments;
		if ($item->element) $arguments[] = $item->element;
		throw Generic_Routes::failure($abstract ?? $origin, $site, $arguments, $failure ?? $reason);
	}

	/** Refresh existing method bodies and publish completed concrete methods. */
	public function prepare(scope $symbols, Dependency_Watches $dependencies, ?preparation_work $work, ?Shared_Generics $graph = null): int /** uint32 */
	{
		$private_bodies = [];
		foreach ($this->methods as $item) {
			$body = $item->target?->declaration()?->optional_body();
			if ($body !== null) $private_bodies[spl_object_id($body)] = true;
		}
		$pending = $deferred = [];
		foreach ($this->demands as $caller => $keys) {
			if (isset($this->shared_callers[$caller])) {
				// Keep canonical signatures for future use without publishing their implementations.
				$deferred += $keys;
				continue;
			}
			if (isset($private_bodies[$caller])) continue;
			foreach ($keys as $key => $request) $pending[$key] ??= [[], $request];
		}
		$seen = $this->templates;
		$prepared = 0;
		while ($pending !== []) {
			$key = array_key_first($pending);
			[$ancestors, [$site, $failure]] = $pending[$key];
			unset($pending[$key]);
			if (isset($seen[$key])) continue;
			$item = $this->methods[$key];
			$family = $item->record->generic_origin;
			if ($symbols->entry($family->symbol_key())->declaration() !== $family) continue;
			$seen[$key] = true;
			$origin = $family->method($item->name);
			$binding = $item->binding;
			if (!$origin->physical_specialization) {
				$this->share($item, $origin, $site, $failure, $graph, $symbols, $dependencies, $work);
				continue;
			}
			if ($family->installed) throw new diagnostic($site->source(), $site->byte_start(), 'Unavailable installed member storage: ' . $origin->name());
			$this->settle_signature($item, $origin, $symbols, $dependencies);
			$method = $item->target?->declaration();
			Generic_Routes::record($origin, 'concrete', 'policy.explicit', __METHOD__, __LINE__);
			if ($binding?->publish(null, $item->target)) $work?->change_source($method->dependency_source_key());
			if ($method->optional_body() === null) Parser::generic_body($method);
			$body = $method->body();
			if (!$body->is_prepared()) {
				(new Preparation())->function_body($body, $symbols, null, $dependencies);
				$work?->change_source($method->dependency_source_key());
				++$prepared;
			}
			if (!$method->is_symbolic_generic()) $origin->root()->publish_generic_method($method);
			if ($item->element !== null) $ancestors[$origin->name()] = $key;
			foreach ($this->demands[spl_object_id($body)] ?? [] as $callee => $call) {
				$target = $this->methods[$callee];
				$name = $target->binding?->name() ?? $target->origin->name();
				if (isset($ancestors[$name]) && $ancestors[$name] !== $callee) {
					throw new diagnostic($origin->source(), $origin->byte_start(), 'Recursive generic method calls cannot change the specialization: ' . $name);
				}
				$pending[$callee] ??= [$ancestors, $call];
			}
		}
		foreach (array_diff_key($this->methods, $seen, $deferred) as $key => $item) {
			$method = $item->target?->declaration();
			if ($method) $this->retire($method, $dependencies);
			if ($item->binding || !$method->is_symbolic_generic()) $work?->change_source($item->record->definition->dependency_source_key());
			unset($this->methods[$key]);
		}
		return $prepared;
	}

	public function count(): int /** uint32 */
	{
		return count($this->methods);
	}

	/** Drop a method's outgoing dependencies and its defining unit's prior implementation. */
	private function retire(ast_function_declaration $method, Dependency_Watches $dependencies): void
	{
		$method->generic_method_source()->retire_generic_method($method);
		$dependencies->forget($method);
		$body = $method->optional_body();
		if ($body !== null) $dependencies->forget($body);
	}

	/** Signatures may be demanded by a caller before the defining unit prepares its bodies. */
	private function template(ast_generic_record_declaration $family, ast_function_declaration $method,
		scope $symbols, Dependency_Watches $dependencies): symbol_entry
	{
		$type = $family->specialize($family->abstract_arguments(), $symbols->entry($family->symbol_key()), $dependencies);
		if (!$type->layout_ready()) {
			$active = $failed = [];
			$type->prepare_layout($symbols, $active, null, $failed);
		}
		$element = null;
		$name = array_key_first($method->generic_parameters);
		if ($name !== null) {
			$element = $method->generic_arguments[$name] ?? new generic_parameter_type($name, $method->generic_parameters[$name]);
			$method->bind_generic_arguments([$element]);
		}
		return $this->request($type->declaration, $method, $symbols, $dependencies, null, $element);
	}

	/** STATIC METHODS */
	/** Check methods against their abstract receivers. @param list<ast_generic_record_declaration> $families */
	public static function check_families(array $families /** list<ast_generic_record_declaration> */, scope $symbols, Dependency_Watches $dependencies): void
	{
		$cache = $dependencies->generic_record_methods($families !== []);
		if ($cache === null) return;
		$cache->templates = [];
		foreach ($families as $family) {
			if (!$family->methods) {
				$type = $family->specialize($family->abstract_arguments(), $symbols->entry($family->symbol_key()), $dependencies);
				$active = $failed = [];
				$type->prepare_layout($symbols, $active, null, $failed);
			}
			foreach ($family->methods as $method) $cache->template($family, $method, $symbols, $dependencies);
		}
	}
}
