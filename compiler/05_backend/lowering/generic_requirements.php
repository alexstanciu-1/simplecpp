<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One substituted demand. A writable argument never selects the result representation.
 * Stage 3. Keep the substituted type and its writable input requirements independent of result delivery.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M04')]
final class projection_requirement
{
	public function __construct(public private(set) physical_projection $reference,
		public private(set) type_definition $type, public private(set) bool $result,
		public private(set) bool $whole_storage, public private(set) bool $members,
		public private(set) bool $sparse_equality, public private(set) ?exact_equality $comparison)
	{
	}
}

/** A typed target is called with its ordinary failure state and normalized word arguments. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
enum adapter_transport
{
	case integer_word;
	case element;
}

/** One specialized target and its ordered substitution, independent of concrete widths and live declarations. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class typed_adapter_requirement
{
	/** @param list<int> $positions Caller binder positions in target declaration order.
	 * @param array<int,string> $strings Ordinary text positions in physical parameter order.
	 * @param list<string> $inputs Ordinary value or reference modes in declaration order. */
	public function __construct(public private(set) string $name, public private(set) array $positions,
		public private(set) int $arity /** uint32 */, public private(set) adapter_transport $transport,
		public private(set) array $strings /** array<uint32,string> */, public private(set) array $inputs /** list<string> */)
	{
	}

	/** The same target may occur at different substitutions in one body. */
	public function key(): string
	{
		return $this->name . ':' . implode(',', $this->positions) . ':' . $this->transport->name . ':' . implode(',', $this->inputs)
			. ($this->strings ? ':text:' . implode(',', array_keys($this->strings)) : '');
	}

	/** @param array<int|string,int|string> $arguments Substitution at a shared call edge. */
	public function forward(array $arguments): ?self
	{
		$positions = [];
		foreach ($this->positions as $slot) {
			$position = $arguments[$slot] ?? null;
			if (!is_int($position)) return null;
			$positions[] = $position;
		}
		return new self($this->name, $positions, $this->arity, $this->transport, $this->strings, $this->inputs);
	}
}

/**
 * Store ordered substitutions independently of the declarations owned by this generation.
 * Stage 3. Forward substitutions in call order without retaining declarations from an older generation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class generic_call_edge
{
	/** PROPERTIES */
	/** @var array<int|string,true> Closed types without a physical position in the caller. */
	public private(set) array $unbound = [];
	/** @var array<int,int> Borrowed compact arguments map to caller parameters, independently of type identity. */
	public private(set) array $owner_inputs = [];
	/** A fully bound free call obtains its own providers, independent of the enclosing binders. */
	public private(set) bool $closed;
	public private(set) ?typed_adapter_requirement $adapter;
	/** @var array<int,type_definition> Concrete integer arguments discharge the callee's range checks locally. */
	public private(set) array $integers = [];
	/** @var ?array<int,array<int,integer_range_requirement>> Archive requirements located at this call. */
	public private(set) ?array $imported_ranges = null;
	/** @var array<int|string,int|string> Binder positions or canonical closed and composed arguments. */
	public private(set) array $arguments = [];
	public private(set) string $target;
	/** Borrowed only while resolving the local summary. Published edges retain positions alone. */
	public private(set) ?generic_call_binding $binding;

	/** CONSTRUCTOR */
	/** @param list<type_definition> $binders @param list<int|string|null> $inputs
	 * @param array<int,int|string> $tables Callee argument positions mapped to caller parameters or receiver fields. */
	public function __construct(ast_call_expression $site, generic_call_binding|ast_function_declaration $call, array $binders, public private(set) bool $collection, public private(set) array $inputs = [], public private(set) bool $same_receiver = false,
		public private(set) array $tables = [])
	{
		$this->adapter = $call instanceof generic_call_binding ? $call->adapter : null;
		$this->closed = $call instanceof generic_call_binding && $call->closed();
		$this->binding = Generic_Policy::projected_locals() && $call instanceof generic_call_binding ? $call : null;
		$this->target = $call instanceof generic_call_binding ? $call->name()
			: ($call->generic_method_origin ?? $call->generic_origin)->name(shared: true);
		$header = $call instanceof generic_call_binding ? $call->generic_family->declaration() : $call;
		foreach ($site->arguments as $i => $argument) {
			if (!$argument instanceof ast_name_expression || !Collection_Roles::mask($argument->type_def())) continue;
			$source = $argument->local_binding();
			$slot = $site->formal_slot($i);
			if ($source instanceof ast_parameter_declaration && $header->parameters[$slot]->mode !== passing_mode::value)
				$this->owner_inputs[$slot] = $source->id;
		}
		foreach (record_projection::body_binders($call) as $key => $type) {
			$slot = Physical_Storage::binding_position($type, $binders);
			if ($slot === null) $this->unbound[$key] = true;
			if (is_int($key) && !is_int($slot) && type_registry::is_integer_provider($type)) $this->integers[$key] = $type;
			$this->arguments[$key] = $slot ?? $type->name;
		}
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
	public function settle(array $binders, ?record_projection $child, ast_function_declaration $caller): bool
	{
		$types = record_projection::owner_bindings($this->binding?->temporary_types ?? []);
		foreach ($this->owner_inputs as $slot => $input) {
			if ($child?->owner_descriptor($slot)) $types["arg$slot"] = $caller->parameters[$input]->type_def();
		}
		$positions = $this->arguments;
		foreach ($types as $key => $type) {
			$position = Physical_Storage::binding_position($type, $binders);
			if ($position === null) return false;
			$positions[$key] = $position;
		}
		$this->arguments = $positions;
		$this->binding = null;
		return true;
	}
}

/**
 * Derive the ordered private signature from the current graph without caching a partial child.
 * Stage 3. Resolve substituted requirements in declaration order before lowering assigns private signature slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::SIGNATURES)]
#[MigrationPending('M04')]
final class Generic_Requirements
{
	/** A transitive by-value copy can need more than the direct borrow. */
	public static function supplies(shared_generic_plan $plan, generic_call_binding $binding): bool
	{
		if (($plan->collection || $plan->vector_output) && !self::collection_provider($plan, $binding)) return false;
		$actuals = self::actuals($plan, $binding);
		if ($actuals === null) return false;
		// One shared activation can own several simultaneous snapshots. If their
		// maximum charge exceeds the shared frame, reject this descriptor binding.
		foreach ($actuals as $argument) {
			if (!$plan->frame->fits_inline_argument($argument)) return false;
		}
		if ($plan->equality) {
			$slot = $plan->collection === generic_collection_projection::table ? 0 : $plan->result;
			$comparison = new physical_projection($slot, generic_projection::equality);
			if (exact_equality::of(self::source($plan, $binding, $comparison)) === null) return false;
		}
		if (!$plan->whole || !$plan->shapes) {
			// Storage-only calls can forward live addresses. Snapshot budgets are checked separately.
			if ($plan->storage_only) return array_all($actuals, Element_Provider::borrow(...));
			return self::copies($actuals, $plan->frame->replacement_snapshots);
		}
		// Borrowed composed inputs are opaque until a copy or result needs their storage.
		foreach ($actuals as $type) {
			if (!Generic_Capabilities::symbolic($type) && generic_copy::of($type) === null) return false;
		}
		return true;
	}

	/** An absent slot must be inert before the fallback constructs a new value in place. */
	public static function presence(type_definition $type): ?string
	{
		if (!Resolved_Value::allows_absence($type)) return 'always';
		if (Generic_Policy::projected_locals() && Physical_Storage::published_optional_text($type)
			&& Physical_Storage::describe($type, physical_position::value)?->representation === physical_representation::tagged
			&& Element_Provider::range($type)) return 'text';
		$payload = Resolved_Value::implicit_nullable_payload($type);
		return $payload && Physical_Storage::direct_field_word($payload) ? 'word' : null;
	}

	/** The free collection receiver occupies the first composed position, independent of binder order. */
	private static function collection_input(shared_generic_plan $plan, ast_function_declaration|generic_call_binding $header): ?type_definition
	{
		$input = array_search(count(record_projection::binders($header)), $plan->inputs, true);
		if ($input === false) return null;
		return $header instanceof generic_call_binding ? $header->parameter_type($input) : $header->parameters[$input]->type_def();
	}

	/** Bind the header and its associated types before checking operations on the selected storage. */
	private static function collection_provider(shared_generic_plan $plan, generic_call_binding $binding): bool
	{
		$receiver = self::collection_input($plan, $binding);
		if ($plan->vector_output && (!$receiver || !self::vector_output($receiver, $binding->return_type_def()))) return false;
		if ($plan->collection === generic_collection_projection::table) {
			return $receiver && self::table_policy($receiver)
				&& (!isset($plan->uses['presence']) || self::presence($receiver->collection_element()) !== null);
		}
		if ($plan->collection === generic_collection_projection::rows) return $receiver && self::rows($receiver);
		if ($receiver) return self::vector_operations($receiver, $plan->uses, $plan->collection === generic_collection_projection::dense);
		// A local owner has no receiver parameter. Its result binder supplies the heap or inline range.
		return Generic_Policy::projected_locals() && (isset($plan->uses['buffer']) || isset($plan->uses['inline-buffer']))
			&& Element_Provider::range($binding->generic_arguments[$plan->result]);
	}

	/** A compact range owns its full lifetime. Retained headers can be observed without transferring a slot.
	 * @param array<string,true> $uses */
	public static function vector_operations(type_definition $receiver, array $uses, bool $slots): bool
	{
		if (!vector_storage_kind::of($receiver)) return false;
		$element = $receiver->element_type;
		if ($receiver instanceof buffer_type_definition && Generic_Policy::compact_buffers()) return Element_Provider::range($element);
		if (isset($uses['remove']) && !vector_storage_kind::removable($element)) return false;
		if (isset($uses['replace']) && !vector_storage_kind::replaceable($element)) return false;
		return (!$slots && !isset($uses['insert'])) || vector_storage_kind::transferable($element);
	}

	/** A nested read borrows a retained header at a fixed stride. Native scalar wrappers require their own slot access. */
	private static function rows(type_definition $receiver): bool
	{
		if (native_index_layout::of($receiver) !== native_index_layout::dense || !vector_storage_kind::of($receiver)) return false;
		$row = $receiver->collection_element();
		if (native_index_layout::of($row) !== native_index_layout::dense || vector_storage_kind::of($row)?->scalar_wrapper()) return false;
		return generic_collection_layout::of($row)?->stride() === sequence_header::retained->size()
			&& Element_Provider::fixed_slot($row->collection_element());
	}

	/** The append adapter consumes a word or flag and initializes an independent native result.
	 * Projected record members cannot serve as the input to that adapter. */
	private static function vector_output(type_definition $receiver, type_definition $output): bool
	{
		if (native_index_layout::of($receiver) !== native_index_layout::dense
			|| native_index_layout::of($output) !== native_index_layout::dense) return false;
		$input = $receiver->collection_element();
		return Resolved_Value::record_layout($input) !== $input && Physical_Storage::direct_field_word($output->collection_element())
			&& generic_collection_layout::of($output)?->stride() === sequence_header::retained->size();
	}

	/** Use the native key policy only for layouts with published entry and traversal operations. */
	public static function table_policy(type_definition $type): ?string
	{
		if (!$type instanceof native_table_storage_type) return null;
		$element = $type->collection_element();
		$key = $type->collection_key();
		if ($element->signed_word_scalar() && Resolved_Value::storage_mode($key) === value_storage_mode::shared) return 'hash_owner';
		if ($key->signed_word_scalar() || $key->scalar_kind() === value_kind::string) {
			if (self::presence($element) === 'word')
				return $key->signed_word_scalar() ? 'hash_optional_word' : 'hash_string_optional_word';
			if (Resolved_Value::shared_payload($element) !== null)
				return $key->signed_word_scalar() ? 'hash_integer_owner' : 'hash_callable';
			if (Element_Provider::writable_product($element) && $element->declaration->is_data
				&& vector_storage_kind::plain_slot($element, true))
				return $key->signed_word_scalar() ? 'hash_record' : 'hash_record_string';
		}
		return (generic_collection_layout::of($type) ?? $type->normalized_word_table())?->table_policy();
	}

	/** A fixed copy needs no record staging. Replacement reserves both incoming and displaced records.
	 * @param array<int,type_definition> $actuals */
	public static function copies(array $actuals, ?int $snapshots /** uint32 */): bool
	{
		foreach ($actuals as $type) {
			if (Element_Provider::fixed_slot($type)) continue;
			if ($snapshots === null || !Element_Provider::record_transfer($type)
				|| !Physical_Storage::fits_record($type, $snapshots + 2)) return false;
		}
		return true;
	}

	/** One synchronous input, with an addressable borrow or a private value snapshot. */
	public static function callback_provider(callback_type_definition $type): bool
	{
		if (!$type->unary_value_result()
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

	/** Resolve a declaration path or a free collection role against this application. */
	public static function source(shared_generic_plan $plan, ast_function_declaration|generic_call_binding $header,
		physical_projection $reference): type_definition
	{
		$slot = $reference->slot;
		if ($plan->record) return record_projection::provider_type($header, $slot, $reference->kind);
		if ($plan->collection === generic_collection_projection::table) {
			$table = self::collection_input($plan, $header) ?? throw new \LogicException('Unbound table input');
			if ($reference->table_input()) return $table;
			return $slot === 0 ? $table->collection_element() : $table->collection_key();
		}
		$binders = record_projection::binders($header);
		if ($plan->vector_output && $slot === count($binders)) return $header->return_type_def();
		if (isset($binders[$slot])) return $binders[$slot];
		$input = array_search($slot, $plan->inputs, true);
		if ($input === false) throw new \LogicException('Unbound physical parameter');
		return $header instanceof generic_call_binding ? $header->parameter_type($input) : $header->parameters[$input]->type_def();
	}

	/**
	 * A free table binds its physical value at position zero, independently of declaration order.
	 * Stage 3. Derive projected binder demands from the same resolved operations as concrete uses.
	 */
	#[Migrated('M04')]
	#[Action('bind_requirements')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function bind(shared_generic_plan $plan, physical_projection $reference, type_definition $type): projection_requirement
	{
		$result = !$plan->record && $plan->collection === generic_collection_projection::table ? 0 : $plan->result;
		$delivery = !$plan->fixed_result && $reference->destination === null
			&& ($reference->slot === $result || $reference->slot === 'result');
		return new projection_requirement($reference, $type, $delivery, $plan->storage_only,
			$plan->record?->has_members($reference->slot) ?? false, $plan->record?->has_sparse() ?? false,
			match ($reference->kind) {
				generic_projection::hashing, generic_projection::equality => exact_equality::of($type),
				default => null,
			});
	}

	/** @return array<string,physical_projection> Stable descriptor names in binder order. */
	public static function ordered(shared_generic_plan $plan): array
	{
		$providers = self::values($plan);
		foreach ($plan->destinations as $index => $slot) $providers["slot$index"] = new physical_projection($slot, generic_projection::element, $index);
		return $providers;
	}

	/** @return array<string,physical_projection> */
	public static function values(shared_generic_plan $plan): array
	{
		// Projected calls already rebound every child layout through its own call edge.
		// A transitive use says nothing about the caller's result binder.
		if ($plan->record) return $plan->record->providers;
		$layouts = [];
		if (isset($plan->uses['buffer'])) $layouts['layout' . $plan->result] = new physical_projection($plan->result, generic_projection::buffer);
		if (isset($plan->uses['inline-buffer'])) {
			$layouts['inline_layout' . $plan->result] = new physical_projection($plan->result, generic_projection::inline_buffer);
			$layouts['inline_codec' . $plan->result] = new physical_projection($plan->result, generic_projection::inline_codec);
		}
		return $layouts + self::arguments($plan);
	}

	/** @return array<string,physical_projection> */
	private static function arguments(shared_generic_plan $plan): array
	{
		if ($plan->callbacks || $plan->vector_output) {
			$providers = [];
			foreach ($plan->needs as $i) $providers["d$i"] = new physical_projection($i, generic_projection::element);
			if ($plan->vector_output) {
				$providers['dv'] = new physical_projection($plan->result, generic_projection::storage);
				$providers['init'] = new physical_projection($plan->result, generic_projection::initialize);
			}
			return $providers;
		}
		if ($plan->collection === generic_collection_projection::header) return [];
		if ($plan->collection === generic_collection_projection::table) {
			$projections = $plan->table_only ? [] : ['d0' => new physical_projection(0, generic_projection::element)];
			if (isset($plan->uses['presence'])) $projections['present0'] = new physical_projection(0, generic_projection::presence);
			if ($plan->key_snapshot) $projections['d1'] = new physical_projection(1, generic_projection::storage);
			$projections['table'] = new physical_projection(1, generic_projection::table);
			if (isset($plan->uses['entry'])) $projections['entry_table'] = new physical_projection(1, generic_projection::entry);
			return $projections;
		}
		if (!$plan->whole) {
			$ordered = ['d0' => new physical_projection($plan->result, generic_projection::element)];
			if ($plan->collection === generic_collection_projection::dense && isset($plan->uses['stride'])) $ordered['stride0'] = new physical_projection($plan->result, generic_projection::stride);
			if ($plan->equality) $ordered['eq'] = new physical_projection($plan->result, generic_projection::equality);
			return $ordered;
		}
		$ordered = [];
		foreach ($plan->needs as $i) $ordered["d$i"] = new physical_projection($i, $plan->shapes ? generic_projection::storage : generic_projection::element);
		return $ordered;
	}

	/** A by-value input needs independent storage. A borrowed input needs a descriptor
	 * only when a local or forwarded operation projects it. Keep declaration slots apart
	 * from table roles, even when two binders have the same concrete type.
	 * @return list<type_definition>|null A composed position can lack a source at this boundary. */
	private static function actuals(shared_generic_plan $plan, generic_call_binding $binding): ?array
	{
		$arguments = $binding->generic_arguments;
		$parameters = $binding->generic_family->declaration()->parameters;
		$actuals = [];
		foreach ($plan->inputs as $index => $slot) {
			if ($slot < 0 || isset($plan->callbacks[$index]) || $parameters[$index]->mode !== passing_mode::value) continue;
			$actuals[$slot] = $binding->parameter_type($index);
		}
		$table = $plan->collection === generic_collection_projection::table;
		if (!$plan->fixed_result && !$plan->vector_output && $plan->result !== null) {
			$actuals[$plan->result] = $binding->return_type_def();
		}
		foreach ($plan->projections() as $reference) {
			if ($reference->kind !== generic_projection::element && $reference->kind !== generic_projection::storage) continue;
			$slot = $reference->slot;
			if ($plan->vector_output && $slot === $plan->result) continue;
			if (!$table && !isset($arguments[$slot]) && !in_array($slot, $plan->inputs, true)) return null;
			$type = self::source($plan, $binding, $reference);
			if ($table) $actuals[] = $type;
			else $actuals[$slot] = $type;
		}
		return array_values($actuals);
	}
}

/**
 * A closed value can supply storage directly or through its managed element operations.
 * Use the same copy classification for qualification and descriptor binding.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M04')]
enum generic_copy
{
	case scalar;
	case managed;
	case text;
	case collection;

	/** Classify the copy obligation without assigning descriptor roles or slot names. */
	public static function of(type_definition $type): ?self
	{
		if (type_registry::is_numeric_scalar($type) || $type->integer_value_bits() === 64) return self::scalar;
		if (Element_Provider::managed_slot($type) !== null) return self::managed;
		if ($type->scalar_kind() === value_kind::string) return self::text;
		return generic_collection_layout::of($type) !== null ? self::collection : null;
	}
}
