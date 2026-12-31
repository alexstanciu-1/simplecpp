<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Non-owning links from an inherited method contract to its selected implementation. */
final class method_adaptation
{
	public private(set) ast_function_declaration $contract;
	public private(set) ast_function_declaration $implementation;

	public function __construct(ast_function_declaration $contract, ast_function_declaration $implementation)
	{
		$this->contract = $contract;
		$this->implementation = $implementation;
	}
}

/** Union field storage can be selected once every declared base chain is available. Native uint8. */
enum record_layout_state: int
{
	case pending = 0;
	case awaiting_union_fields = 1;
	case ready = 2;
}

/** Canonical application facts are independent of syntax ownership and physical layout. */
final class applied_type
{
	/** @param list<type_definition> $arguments */
	public function __construct(public private(set) ast_generic_record_declaration $origin,
		public private(set) array $arguments /** list<type_definition> */, public private(set) bool $weak_cache = false)
	{
	}

	/** Preserve the existing length-delimited native identity for unary and binary applications. */
	public function short_name(): string
	{
		$identity = '';
		foreach ($this->arguments as $argument) {
			if ($identity !== '') $identity = strlen($identity) . ':' . $identity;
			$identity .= $argument->concrete_identity();
		}
		$name = $this->origin->standard_family === null ? $this->origin->short_name : ':sdk:' . $this->origin->standard_family;
		if ($this->weak_cache) $name = ':sdk:weak_hash';
		return ':generic_record:' . $name . ':' . hash('sha256', $identity);
	}

	/** Reuse the ordinary record layout API without publishing another source declaration. */
	public function layout(record_type_definition $type): ast_record_declaration
	{
		$family = $this->origin;
		$fields = array_map(ast_instance_field::bind_field(...), $family->fields);
		$record = new ast_record_declaration($this->short_name(), $family->namespace, $fields, $family->start, $family->end,
			data: true, name_at: $family->name_position(), layout: $type);
		$record->attach($family->lexical_root());
		$record->bind_generic_record($family, array_combine(array_keys($family->generic_parameters), $this->arguments));
		return $record;
	}
}

/** Borrow the validated application without requesting a layout or synthesizing a native type. */
final class standard_collection_application implements standard_collection_arguments
{
	private applied_type $application;

	public function __construct(applied_type $application)
	{
		$this->application = $application;
	}

	public function collection_family(): string
	{
		return $this->application->origin->standard_family;
	}

	public function collection_element(): type_definition
	{
		return $this->application->arguments[0];
	}

	public function collection_key(): ?type_definition
	{
		return $this->application->arguments[1] ?? null;
	}
}

/** Nominal record payload/layout identity, distinct from its source value storage contract. */
final class record_type_definition extends inheritable_type_definition implements dependency_watcher, iterable_type, nullable_provider,
	published_collection_application, default_construction_provider
{
	use concrete_async_task;
	use collection_specializations;

	/** PROPERTIES */
	/** Native non-owning defining AST. */
	public private(set) ast_record_declaration $declaration {
		get => $this->declaration ??= $this->application->layout($this);
	}
	public private(set) ?applied_type $application = null;
	/** Canonical shared identity published alongside the value identity before body preparation. */
	public private(set) shared_record_type_definition $shared;
	/** Required class/interface value; structs reuse their explicit shared identity without another allocation. */
	public private(set) shared_record_type_definition $required;
	public private(set) weak_record_type_definition $weak;
	private ?unique_record_type_definition $unique = null;

	/** Native non-owning publication context for relaying layout changes to embedding types and body readers. */
	private ?Dependency_Watches $dependencies = null;
	private ?symbol_entry $symbol = null;
	private string $source_key = '';

	/** @var \WeakMap<record_type_definition,\WeakReference<intersection_type_definition>>|null */
	private ?\WeakMap $intersections = null;
	/** @var \WeakMap<record_type_definition,\WeakReference<class_union_type_definition>>|null */
	private ?\WeakMap $class_unions = null;

	/** Checked before publication and discarded on either exit. @var pending_generic_argument[] */
	private array $pending_arguments /** list<pending_generic_argument> */ = [];

	/** PREP FACTS */
	/** Prepared fact: aggregate operations folded as inline members settle. */
	private int $storage /** uint32 */ = 0;
	/** Prepared fact: owns the lifetime proof after layout publication. Null while pending or invalidated. */
	private ?physical_lifetime $lifetime = null;
	/** Prepared fact: semantic guarantees published with this layout, independent of the calling flavor. */
	private int $capabilities /** uint32 */ = 0;
	/** Prepared fact: local result payload transport, null for unqualified or pending layouts. */
	private ?source_result_transport $result_transport = null;
	/** Prepared fact: fixed-array bytes embedded in this record through bases and inline fields. */
	private int $array_bytes /** uint32 */ = 0;
	/** Prepared fact: the base relation and local field names/types have been validated. */
	private record_layout_state $layout_state = record_layout_state::pending;
	/** Prepared fact: callable entries for unresolved trait hooks owned by this abstract record. @var symbol_entry[] */
	private array $hook_slots /** array<string,symbol_entry> */ = [];
	/** Prepared fact: abstract/interface obligations checked after signatures; cleared with nominal layout invalidation. */
	public bool $method_contract_ready = false;
	/** Prepared fact: the single resolved base, null for no base or invalidated layout. */
	private ?inheritable_type_definition $base_type = null;
	/** Prepared fact: non-owning validated traversal method; null for absent or invalidated contract. */
	private ?ast_function_declaration $iterator = null;
	/** Prepared fact: non-owning direct interface edges, owned by this declaration generation. @var record_type_definition[] */
	private array $interfaces /** list<record_type_definition> */ = [];
	/** Prepared fact: native non-owning forwarding targets; original methods remain at their declaring owner. @var ast_function_declaration[] */
	public array $interface_forwards /** array<string,ast_function_declaration> */ = [];
	/**
	 * Prepared fact: distinct interface contracts paired with their selected implementation; native non-owning.
	 * @var list<method_adaptation>
	 */
	public array $interface_adaptations /** list<method_adaptation> */ = [];

	/** CONSTRUCTOR */
	/** Publish nominal identity before resolving any field or recursive layout. */
	public function __construct(ast_record_declaration|applied_type $declaration)
	{
		if ($declaration instanceof applied_type) {
			$this->application = $declaration;
			$namespace = $declaration->origin->namespace;
			parent::__construct(($namespace === null ? '' : $namespace . '\\') . $declaration->short_name());
			$declaration = $declaration->origin;
		} else {
			parent::__construct($declaration->name());
			$this->declaration = $declaration;
		}
		$this->shared = new shared_record_type_definition($this);
		$this->required = $declaration->kind !== record_kind::structure ? new shared_record_type_definition($this, true) : $this->shared;
		$this->weak = new weak_record_type_definition($this);
	}

	/** METHODS */
	/** Inactive payloads and private archive construction cannot be synthesized from a field list. */
	public function default_construction(): default_construction
	{
		if ($this->declaration->archive_construction_forbidden() || ($this->declaration instanceof ast_payload_enum_declaration)) {
			return default_construction::unavailable;
		}
		return $this->requires_constructor_inputs() ? default_construction::deferred : default_construction::record;
	}

	/** A callback borrows an ordinary inline record. Published collection slots qualify separately. */
	public function supports_callback_component(passing_mode $mode): bool
	{
		return $mode === passing_mode::readonly_reference;
	}

	/** A matching declaration name or field shape never grants a standard role. */
	public function standard_arguments(): ?standard_collection_arguments
	{
		$application = $this->application;
		return $application?->origin->standard_family !== null && !$application->weak_cache
			? new standard_collection_application($application) : null;
	}

	/** A source-only transport requires the selected source provider in this generation. */
	public function source_arguments(): ?standard_collection_arguments
	{
		$shape = $this->standard_arguments();
		return $shape && $this->application->origin->root()->type_availability->source_collection === $shape->collection_family()
			? $shape : null;
	}

	/** @return array<string,string|bool|list<string>>|null */
	public function collection_projection(type_availability $availability): ?array
	{
		$family = $this->application?->origin->standard_family;
		return $family !== null ? ($availability->collection_projections[$family] ?? null) : null;
	}

	/** Only a contract-equivalent generation may inherit a live application. */
	public function rebind_application(ast_generic_record_declaration $origin): void
	{
		$this->application = new applied_type($origin, $this->application->arguments, $this->application->weak_cache);
		if (isset($this->declaration)) $this->declaration->bind_generic_record($origin, $this->declaration->generic_arguments);
	}

	/** Render the source spelling of managed and generic record types for diagnostics. */
	public function diagnostic_name(): string
	{
		if ($this->declaration->kind === record_kind::class_type) return 'value<' . $this->name . '>';
		if ($this->application?->weak_cache) {
			[$observer, $key] = $this->application->arguments;
			return 'weak_hash<' . $observer->payload->name . ', ' . $key->diagnostic_name() . '>';
		}
		$origin = $this->declaration->generic_origin;
		return $origin === null ? $this->name
			: ($origin->standard_family ?? $origin->name()) . '<' . implode(', ', array_map(static fn(type_definition $type): string => $type->diagnostic_name(),
				$this->declaration->generic_arguments)) . '>';
	}

	public function unique(): unique_record_type_definition
	{
		return $this->unique ??= new unique_record_type_definition($this);
	}

	public function structural_encoding(): ?encoding_shape
	{
		return $this->declaration->data_constructor !== null && $this->constructor() === null ? encoding_shape::record : null;
	}

	/** Share the nominal pair while signatures retain it. Both cache links are weak across generations. */
	public function intersection(shared_record_type_definition $capability): intersection_type_definition
	{
		$this->intersections ??= new \WeakMap();
		$type = ($this->intersections[$capability->payload] ?? null)?->get();
		if ($type === null) {
			$type = new intersection_type_definition($this->required, $capability);
			$this->intersections[$capability->payload] = \WeakReference::create($type);
		}
		return $type;
	}

	/** Select the nearest common class and intern the pair in canonical name order. */
	public function class_union(self $other): ?class_union_type_definition
	{
		if (strcmp($this->name, $other->name) > 0) return $other->class_union($this);
		// Walking both chains in opposite concatenation order aligns their shared suffix in linear time.
		$base = $this;
		$peer = $other;
		while ($base !== $peer) {
			$base = $base === null ? $other : $base->base();
			$peer = $peer === null ? $this : $peer->base();
		}
		if ($base === null) return null;
		$this->class_unions ??= new \WeakMap();
		$type = ($this->class_unions[$other] ?? null)?->get();
		if ($type === null || $type->base !== $base->required) {
			$type = new class_union_type_definition($this, $other, $base->required);
			$this->class_unions[$other] = \WeakReference::create($type);
		}
		return $type;
	}

	/** Bare classes/interfaces use required shared values; bare structs retain inline values. */
	public function default_type(): type_definition
	{
		return $this->declaration->kind === record_kind::structure ? $this : $this->required;
	}

	/** Only a bare struct offers all three explicit owner forms. Classes already own their storage. */
	public function written_owner(ast_type_reference $syntax, type_definition $written): ?record_handle_definition
	{
		if ($this->default_type() !== $this) {
			if ($written === $this) return null;
			if ($syntax->name === 'unique') throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unique owner requires a concrete struct payload');
			if ($syntax->name === 'shared') throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Classes already use shared storage');
			if ($written !== $this->required) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Weak target requires a bare record type');
			return $this->weak;
		}
		if ($written !== $this) return null;
		if ($syntax->name === 'unique') {
			$this->require_destruction($syntax, true);
			return $this->unique();
		}
		return $syntax->name === 'weak' ? $this->weak : $this->shared;
	}

	/** An unqualified record must be able to use the shared member-wise copy and cleanup plan. */
	public function supports_inline_layout(): bool
	{
		return $this->default_type() === $this || ($this->base() === null && !$this->polymorphic());
	}

	/** Inline class storage cannot provide a control block or copy a polymorphic owner layout. */
	public function require_inline_class(ast_type_reference $site): void
	{
		if ($this->needs_construction_control()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Inline construction cannot supply a weak receiver owner');
		}
		if (!$this->supports_inline_layout()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Inline class storage requires a non-polymorphic record without a base');
		}
	}

	/** Inferred new owns a shared allocation. An exact destination may select inline or unique storage. */
	public function construction_type(?type_definition $destination): type_definition
	{
		$destination = Resolved_Value::optional_payload($destination) ?? $destination;
		if ($destination === $this || $this->declaration->is_restricted_union) return $this;
		if (Resolved_Value::owner_mode($destination) === value_storage_mode::unique && Resolved_Value::payload($destination) === $this) return $destination;
		return $this->required;
	}

	/** Bind the declaration to this publication before following any forward field references. */
	public function bind_layout(string $source_key, symbol_entry $symbol, Dependency_Watches $dependencies): void
	{
		if ($this->dependencies === $dependencies && $this->symbol === $symbol && $this->source_key === $source_key) return;
		$this->dependencies?->forget($this);
		$this->layout_state = record_layout_state::pending;
		$this->lifetime = null;
		$this->capabilities = 0;
		$this->result_transport = null;
		$this->task_binding = null;
		$this->array_bytes = 0;
		$this->storage = 0;
		$this->method_contract_ready = false;
		$this->hook_slots = [];
		$this->base_type = null;
		$this->select_iterator(null);
		$this->interfaces = [];
		$this->interface_forwards = [];
		$this->interface_adaptations = [];
		$this->symbol = $symbol;
		$this->source_key = $source_key;
		$this->dependencies = $dependencies;
	}

	/** Stop relaying changes from a retired layout, even if a reader keeps its declaration alive. */
	public function detach_layout(): void
	{
		$this->dependencies = null;
		$this->symbol = null;
	}

	public function dependency_source_key(): string
	{
		return $this->source_key;
	}

	/** Drop stale field links and relay invalidation once for the previously completed layout. */
	public function invalidate_dependencies(): void
	{
		if ($this->layout_state !== record_layout_state::pending) $this->dependencies?->changed($this->symbol);
		$this->layout_state = record_layout_state::pending;
		$this->lifetime = null;
		$this->capabilities = 0;
		$this->result_transport = null;
		$this->task_binding = null;
		$this->array_bytes = 0;
		$this->storage = 0;
		$this->method_contract_ready = false;
		$this->hook_slots = [];
		$this->base_type = null;
		$this->select_iterator(null);
		$this->interfaces = [];
		$this->interface_forwards = [];
		$this->interface_adaptations = [];
		foreach ($this->declaration->fields as $field) $field->settle_type(null);
	}

	public function layout_ready(): bool
	{
		return $this->layout_state === record_layout_state::ready;
	}

	public function defer_argument(pending_generic_argument $argument): void
	{
		$this->pending_arguments[] = $argument;
	}

	/** Resolve children first; diagnose inline cycles and the deferred recursive concrete-field boundary.
	 * @param bool[] $active @param array<string,compiler_diagnostic> $failed */
	public function prepare_layout(scope $symbols, array &$active /** array<string,bool> */, ?preparation_work $work, array &$failed /** array<string,compiler_diagnostic> */, bool $concrete_field = false,
		bool $generic_argument = false): record_layout_state
	{
		if ($this->layout_state !== record_layout_state::pending) return $this->layout_state;
		if (isset($failed[$this->name])) throw $failed[$this->name];
		if (isset($active[$this->name])) {
			$names = array_keys($active);
			$cycle = array_slice($names, array_search($this->name, $names, true));
			// Anchor a cycle consistently even when a retained generation visits it from another root.
			$index = array_search(min($cycle), $cycle, true);
			$cycle = array_merge(array_slice($cycle, $index), array_slice($cycle, 0, $index));
			$node = $symbols->resolve('class:' . $cycle[0]) ?? $this->declaration;
			$cycle[] = $cycle[0];
			$message = $node->kind === record_kind::interface_type ? 'Recursive interface inheritance: ' : 'Recursive inline layout: ';
			if (in_array(true, $active, true) || $concrete_field) $message = 'Recursive concrete collection fields are deferred: ';
			throw new diagnostic($node->source(), $node->byte_start(), $message . implode(' -> ', $cycle));
		}
		$origin = $this->declaration->generic_origin;
		if ($origin !== null && !$generic_argument) {
			$prefix = ($origin->namespace === null ? '' : $origin->namespace . '\\') . ':generic_record:' . $origin->short_name . ':';
			foreach ($active as $name => $_) {
				if (str_starts_with($name, $prefix)) {
					throw new diagnostic($origin->source(), $origin->byte_start(), 'Recursive generic record layout: ' . $origin->name());
				}
			}
		}
		$active[$this->name] = $concrete_field;
		try {
			return $this->prepare_members($symbols, $active, $work, $failed);
		} catch (compiler_diagnostic $error) {
			$failed[$this->name] = $error;
			throw $error;
		} finally {
			$this->pending_arguments = [];
			unset($active[$this->name]);
		}
	}

	/** Complete the layout only after every independent field succeeds.
	 * @param bool[] $active @param array<string,compiler_diagnostic> $failed */
	private function prepare_members(scope $symbols, array &$active /** array<string,bool> */, ?preparation_work $work, array &$failed /** array<string,compiler_diagnostic> */): record_layout_state
	{
		$this->dependencies->forget($this);
		$storage = Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT | Value_Storage::SOURCE_COPY;
		if ($this->declaration instanceof ast_payload_enum_declaration) {
			foreach ($this->declaration->variants as $variant) {
				foreach ($variant->payloads as $payload) {
					$type = Type_Resolution::named($payload->written, $symbols, $this->declaration->namespace, $this, $this->dependencies);
					$required_object = Resolved_Value::required_shared_payload($type)?->exception_descendant() === false;
					if (!$required_object && !$type?->supports_enum_payload()) {
						throw new diagnostic($payload->source(), $payload->byte_start(), 'Unsupported enum payload type: ' . $payload->written->spelling());
					}
					$payload->settle_type($type);
					$storage = Value_Storage::member($storage, $type);
				}
			}
		}
		$this->base_type = null;
		$this->select_iterator(null);
		$this->interfaces = [];
		$this->interface_forwards = [];
		$this->interface_adaptations = [];
		$interface_references = $this->declaration->interface_references;
		if ($this->declaration->base_reference !== null) {
			$written = $this->declaration->base_reference;
			$base = Type_Resolution::named($written, $symbols, $this->declaration->namespace, $this, $this->dependencies);
			if ($base instanceof shared_record_type_definition && $base->required) $base = $base->payload;
			if ($this->declaration->is_readonly !== ($base instanceof self && $base->declaration->is_readonly)
				&& ($base instanceof type_exception || ($base instanceof self && $base->declaration->kind === record_kind::class_type))) {
				throw new diagnostic($written->source(), $written->byte_start(), 'Base and derived classes must agree on readonly');
			}
			if ($base instanceof type_exception && $this->declaration->kind === record_kind::class_type) {
				$this->base_type = $base;
			}
			elseif ($base instanceof self && $base->declaration->kind === record_kind::interface_type && $written->source()->flavor === flavor::cpp) {
				array_unshift($interface_references, $written);
			} else {
				if (!($base instanceof self) || $base->declaration->kind !== $this->declaration->kind) {
					throw new diagnostic($written->source(), $written->byte_start(),
						$this->declaration->kind === record_kind::structure ? 'Base must be a struct' : 'Base must be a class');
				}
				if ($base->declaration instanceof ast_payload_enum_declaration) {
					throw new diagnostic($written->source(), $written->byte_start(), 'A payload enum cannot be extended');
				}
				if ($base->declaration->is_restricted_union) {
					throw new diagnostic($written->source(), $written->byte_start(), 'Restricted unions cannot be extended');
				}
				if ($base->declaration->is_final) throw new diagnostic($written->source(), $written->byte_start(), 'Cannot extend final class: ' . $base->name);
				$base->prepare_layout($symbols, $active, $work, $failed);
				$this->base_type = $base;
				$base->require_destruction($written);
				$this->validate_inherited_members($base);
			}
		}
		foreach ($interface_references as $written) {
			if ($written->name === Iterator_Contract::NAME && $this->declaration->kind !== record_kind::interface_type) continue;
			if ($this->declaration->kind === record_kind::structure) throw new diagnostic($written->source(), $written->byte_start(), 'Only classes implement interfaces in this slice');
			$type = Type_Resolution::named($written, $symbols, $this->declaration->namespace, $this, $this->dependencies);
			if (!($type instanceof shared_record_type_definition) || !$type->required || $type->payload->declaration->kind !== record_kind::interface_type) throw new diagnostic($written->source(), $written->byte_start(), 'Implemented type must be an interface');
			$interface = $type->payload;
			if (in_array($interface, $this->interfaces, true)) throw new diagnostic($written->source(), $written->byte_start(), 'Duplicate implemented interface');
			$interface->prepare_layout($symbols, $active, $work, $failed);
			$this->interfaces[] = $interface;
		}
		$errors = [];
		// Resolve static storage in the declaring record's scope.
		foreach ($this->declaration->static_properties as $property) {
			try {
				if ($this->declaration->is_readonly) throw new diagnostic($property->source(), $property->byte_start(), 'Readonly classes cannot declare static properties');
				$initializer = $property->initializer;
				$collection = $initializer instanceof ast_collection_expression || $initializer instanceof ast_keyed_collection_expression;
				$property->reset_preparation();
				$type = Type_Resolution::storage($property->type_reference, $symbols, $this->declaration->namespace, $this, $this->dependencies);
				if ($type instanceof inline_box_type_definition && ($initializer !== null || $property->source()->flavor !== flavor::php)) {
					throw new diagnostic($property->source(), $property->byte_start(), 'Unsupported static property type: ' . $type->name);
				}
				if ($initializer !== null && !$collection) {
					if (!$type?->permits_program_storage(static: true)) {
						throw new diagnostic($property->source(), $property->byte_start(), 'Unsupported static property type: ' . $property->type_reference->spelling());
					}
					Literal_Declaration_Preparation::check_integer_storage_initializer($property, $type, $initializer);
					type_registry::prepare_literal($initializer);
					$property->settle_type($type, $type->prepare_declaration_conversion($initializer, conversion_context::typed_destination));
					continue;
				}
				if ($type instanceof self && $type->static_collection_provider()) {
					$type->prepare_layout($symbols, $active, $work, $failed);
				}
				if (!$type?->supports_default_static_property()) throw new diagnostic($property->source(), $property->byte_start(), 'Unsupported static property type');
				if ($type instanceof self) $type->prepare_layout($symbols, $active, $work, $failed);
				if ($collection) Preparation::field_collection($initializer, $type, $this, $symbols, $this->dependencies);
				$property->settle_type($type);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		$data = $this->constructor() === null ? $this->declaration->data_constructor : null;
		if ($data !== null) {
			$base = $this->base();
			if ($this->exception_base() !== null || ($base !== null && !$base->declaration->is_data)) {
				throw new diagnostic($this->declaration->source(), $this->declaration->byte_start(), 'Synthesized data construction requires a data base or an authored constructor');
			}
			$data->prepare($base?->declaration->data_constructor, $this->declaration->fields);
		} elseif ($this->constructor() === null && $this->base()?->requires_constructor_inputs()) {
			throw new diagnostic($this->declaration->source(), $this->declaration->byte_start(), 'Base requires named data inputs');
		}
		$bytes = $this->base()?->array_bytes() ?? 0;
		if (($parent = $this->base()) !== null) $storage = Value_Storage::member($storage, $parent);
		if ($this->declaration->is_restricted_union || $this->polymorphic()) $storage &= ~Value_Storage::CARRIER;
		if ($this->declaration->method('__destruct') !== null) $storage |= Value_Storage::AUTHORED_DROP;
		$field_inputs = [];
		foreach ($this->declaration->methods['__construct']->parameters ?? [] as $parameter) {
			if ($parameter instanceof ast_field_parameter) $field_inputs[$parameter->short_name] = true;
		}
		$state = record_layout_state::ready;
		$availability = $this->declaration->root()->type_availability;
		foreach ($this->declaration->fields as $field) {
			try {
				$inert_default = false;
				$default_factory = null;
				if ($this->declaration->is_readonly && !$field->is_readonly) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Readonly class requires readonly trait field: ' . $field->short_name);
				}
				if (isset($this->declaration->static_properties[$field->short_name])) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Duplicate struct property: ' . $this->name . '::' . $field->short_name);
				}
				if (($duplicate = $field->duplicate_element()) !== null) {
					throw new diagnostic($field->source(), $duplicate->byte_start(), 'Duplicate struct field: ' . $field->short_name);
				}
				$data_input = $data !== null && !$field->is_private && !$field->is_protected;
				if (!$data_input && $field->is_readonly && $field->initializer === null && !isset($this->declaration->methods['__construct'])) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Readonly property requires a default or constructor: ' . $field->short_name);
				}
				if ($this->declaration->is_restricted_union && ($field->initializer !== null || $field->is_readonly
					|| $field->type_reference instanceof ast_compound_type_reference)) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Restricted union members require a writable payload without a default');
				}
				if ($field->type_reference instanceof ast_compound_type_reference) {
					if ($field->initializer !== null) throw new diagnostic($field->source(), $field->initializer->byte_start(), 'Readonly union field requires constructor initialization');
					$state = record_layout_state::awaiting_union_fields;
					$storage = Value_Storage::compose($storage, Value_Storage::STORABLE | Value_Storage::MANAGED | Value_Storage::OWNER);
					continue;
				}
				$type = Type_Resolution::storage($field->type_reference, $symbols, $this->declaration->namespace, $this, $this->dependencies);
				if (Resolved_Value::owner_mode($type) === value_storage_mode::unique) {
					throw new diagnostic($field->source(), $field->type_reference->byte_start(), 'Instance fields with unique owners require move-only aggregate support');
				}
				if ($type !== null && $this->declaration->kind === record_kind::structure) {
					$type = self::struct_field_type($type);
				} elseif (Resolved_Value::required_shared_payload($type) !== null
					&& !$data_input && $field->initializer === null && !isset($this->declaration->methods['__construct'])) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Required property needs a constructor: ' . $field->short_name);
				}
				if ($type instanceof self) {
					$type->require_complete_value($field->type_reference);
					// A bound type may already be a finite specialization of the same family.
					$generic_argument = $field->type_reference->first_child === null
						&& $type === ($this->declaration->generic_arguments[$field->type_reference->name] ?? null);
					$type->prepare_layout($symbols, $active, $work, $failed, generic_argument: $generic_argument);
					$constructor = $type->constructor();
					if ($field->initializer === null && !$this->declaration->is_restricted_union) {
						$inert_default = Library_Inline_Record::installed_json_parse_diagnostic($type, $availability)
							|| Library_Inline_Record::installed_fcgi_request_default($type, $availability);
						$default_factory = $availability->json_pull_reader_default($type);
					}
					if (!isset($field_inputs[$field->short_name]) && !$type->requires_constructor_inputs()) $constructor?->require_access($this->declaration, $field->type_reference);
					if (!$data_input && !isset($field_inputs[$field->short_name]) && !$inert_default && $default_factory === null && $type->requires_inline_field_initializer()
						&& (!isset($this->declaration->methods['__construct']) || $type->declaration instanceof ast_payload_enum_declaration)) {
						throw new diagnostic($field->source(), $field->type_reference->byte_start(),
							'Inline field requires a zero-argument constructor: ' . $type->name);
					}
				} elseif ($type instanceof nullable_record_type_definition) {
					$type->payload_type->prepare_layout($symbols, $active, $work, $failed);
					$type->payload_type->require_carrier_storage($field);
				} elseif (Resolved_Value::owner_mode($type) === null && !$type?->supports_instance_field()) {
					throw new diagnostic($field->source(), $field->type_reference->byte_start(),
						'Unsupported instance field type: ' . $field->type_reference->spelling());
				}
				if ($this->declaration->is_restricted_union && !self::trivial_union_payload($type)) {
					throw new diagnostic($field->source(), $field->type_reference->byte_start(), 'Restricted union payload requires trivial storage');
				}
				if ($type instanceof application_collection_type) {
					self::prepare_collection_records($type, $symbols, $active, $work, $failed);
				}
				if ($data_input && $type instanceof fixed_array_type) {
					throw new diagnostic($field->source(), $field->byte_start(), 'An inline fixed array cannot be passed as a data constructor input');
				}
				if ($type instanceof enum_type_definition && !$this->declaration->is_restricted_union
					&& !($field->initializer instanceof ast_name_expression) && !$field->is_readonly) {
					$owner_initializes = ($field->is_private_set || $field->is_private) && $field->source()->flavor === flavor::php
						&& isset($this->declaration->methods['__construct']);
					if ($field->initializer !== null || !($owner_initializes || $data_input || isset($field_inputs[$field->short_name]))) {
						throw new diagnostic($field->source(), $field->byte_start(), 'Enum field requires an explicit case default');
					}
				}
				if ($field->initializer !== null) {
					$field->initializer->reset_preparation();
					if ($type instanceof enum_type_definition || ($type instanceof nullable_enum_type_definition && $field->initializer instanceof ast_name_expression)) {
						if (!Enum_Preparation::reference($field->initializer, $symbols, $this, $this->dependencies)) {
							throw new diagnostic($field->source(), $field->initializer->byte_start(), 'Enum field default requires an enum case');
						}
					} elseif ($field->initializer instanceof ast_collection_expression || $field->initializer instanceof ast_keyed_collection_expression) {
						Preparation::field_collection($field->initializer, $type, $this, $symbols, $this->dependencies);
					} elseif (!Literal_Declaration_Preparation::bind_member_default($field->initializer, $this->declaration, $symbols, $this, $this->dependencies)) {
						type_registry::prepare_literal($field->initializer);
					}
					$field->conversion = $type->prepare_declaration_conversion($field->initializer, conversion_context::typed_destination);
				}
				$inline = $type instanceof nullable_record_type_definition ? $type->payload_type : $type;
				$field_bytes = $inline instanceof self ? $inline->array_bytes() : ($inline instanceof fixed_array_type ? $inline->bytes : 0);
				if ($field_bytes > fixed_array_type::PAYLOAD_LIMIT - $bytes) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Record fixed-array storage exceeds uint32 inline payload capacity');
				}
				$bytes += $field_bytes;
				$storage = Value_Storage::member($storage, $type, instance_field: true);
				$field->settle_type($type, $default_factory, $inert_default);
			} catch (diagnostic|diagnostic_group $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($errors !== []) diagnostic_group::raise($errors);
		// Reuse this traversal's cycle checks even for unused binders with no physical field.
		foreach ($this->pending_arguments as $pending) {
			$pending->layout->prepare_layout($symbols, $active, $work, $failed, generic_argument: true);
			if ($pending->weak_value) {
				weak_value_binding::require_product($pending->layout, $pending->site);
				continue;
			}
			if ($pending->sparse && Element_Provider::open_product($pending->argument)) continue;
			Generic_Capabilities::require_argument($pending->argument, $pending->site, $pending->flags, 'Generic record argument', $pending->flavor);
			if ($pending->buffer) Element_Provider::require_range($pending->argument, $pending->site);
		}
		// Nested authored bodies share one presence guard only when no managed
		// siblings require interleaved release or throwing acquisition.
		if ($storage & Value_Storage::NESTED_DROP) {
			if ($this->declaration->kind !== record_kind::structure || $this->constructor() !== null) $storage &= ~Value_Storage::INACTIVE;
			foreach ($this->declaration->fields as $field) {
				if ($field->type_def()->storage_facts() & Value_Storage::MANAGED) $storage &= ~Value_Storage::INACTIVE;
			}
		}
		$this->array_bytes = $bytes;
		$this->storage = $storage;
		$this->layout_state = $state;
		$this->publish_capabilities();
		// A declaration-only unit may emit dependent constructor or owner declarations.
		$work?->change_source($this->source_key);
		return $state;
	}

	/** Layout work owns publication. Readers never mutate a foreign record or cache a pending result. */
	private function publish_capabilities(): void
	{
		$flags = $this->supports_value_copy() ? Generic_Capabilities::COPY : 0;
		$lifetime = null;
		if ($this->layout_ready()) {
			$drop = $this->storage & Value_Storage::AUTHORED_DROP_MASK;
			$transfer = !$drop || Generic_Policy::compact_buffers();
			$retirement = !$drop || (Lifetime_Evidence::product($this)
				&& (!$transfer || Element_Provider::members($this->declaration)));
			$lifetime = new physical_lifetime($this->storage, $retirement, $transfer);
		}
		// An open data product has leaf guarantees but no concrete representation yet.
		if ($lifetime && (Generic_Capabilities::element_storage($this, $lifetime)
			|| (($flags & Generic_Capabilities::COPY) && Element_Provider::open_product($this)))) {
			$flags |= Generic_Capabilities::ELEMENT;
		}
		$this->lifetime = $lifetime;
		$this->capabilities = $flags;
		$this->result_transport = $this->prepare_result_transport();
	}

	/** Select the compact collection record after proving the complete owner layout. */
	private function prepare_result_transport(): ?source_result_transport
	{
		$shape = $this->source_arguments();
		if (!$shape || !Generic_Policy::projected_locals() || !Generic_Policy::compact_buffers()
			|| !$this->supports_carrier_storage() || !$this->supports_value_copy() || !Value_Storage::can_replace($this->storage)) return null;
		$value = $shape->collection_element();
		$key = $shape->collection_key();
		$compound = $value instanceof self && self::compact_result_record_element($value, $key !== null);
		if ($key === null) {
			if (!$compound && !Collection_Transport::matches('result', 'positions', $value)) return null;
			$elements = [$value];
		} else {
			$qualified = match (true) {
				$compound => Collection_Transport::matches('result', 'compound_keys', $key),
				$value === type_nullable_string::instance() => Collection_Transport::matches('result', 'nullable_text_keys', $key)
					&& Element_Provider::range($value),
				$key instanceof shared_record_type_definition => $key->has_hash_policy() && Element_Provider::range($key)
					&& Collection_Transport::matches('result', 'identity_values', $value),
				default => Collection_Transport::matches('result', 'entries', $value, $key),
			};
			if (!$qualified) return null;
			// Saved hashes and bucket positions both use the canonical control word.
			$elements = [$key, $value, type_registry::integer(), type_registry::integer()];
		}
		$fields = array_values($this->declaration->fields);
		if (count($fields) !== count($elements)) return null;
		foreach ($fields as $i => $field) {
			if (!Physical_Storage::compact_header($field->storage_type(), $elements[$i])) return null;
		}
		return source_result_transport::compact_record;
	}

	/** Read the completed physical selection without qualifying an archive or task boundary. */
	public function source_result_transport(string $family): ?source_result_transport
	{
		$enabled = match ($family) {
			'result' => defined(type_registry::class . '::AUTHORED_RECORD_RESULTS') && type_registry::AUTHORED_RECORD_RESULTS,
			'result_or_false', 'result_or_bool' => defined(type_registry::class . '::AUTHORED_COMPACT_RECORD_SENTINELS')
				&& type_registry::AUTHORED_COMPACT_RECORD_SENTINELS,
			default => false,
		};
		return $enabled ? $this->result_transport : null;
	}

	public function physical_lifetime(): ?physical_lifetime
	{
		return $this->lifetime;
	}

	public function layout_capabilities(): int /** uint32 */
	{
		return $this->capabilities;
	}

	public function storage_facts(): int /** uint32 */
	{
		return $this->storage;
	}

	/** A composed struct records completion of each direct authored subobject. */
	public function tracks_struct_subobjects(): bool
	{
		return $this->declaration->kind === record_kind::structure && ($this->storage & Value_Storage::NESTED_DROP) !== 0;
	}

	/** Abstract bases contribute subobject storage but cannot be standalone values. */
	public function supports_storage(): bool
	{
		return $this->layout_ready() && !$this->declaration->is_abstract
			&& $this->declaration->kind !== record_kind::interface_type && parent::supports_storage();
	}

	/** Intern the collection before visiting its record argument. Layout preparation
	 * checks cycles and fields, and native recipes assert unproven requirements. */
	public function supports_collection_copy(): bool
	{
		return $this->concrete_storage_support('copy_constructible') !== false;
	}

	/** A handle owns its slot independently of the referent. Only inline subobjects participate. */
	public function supports_value_move(): bool
	{
		return $this->movable_layout() && $this->members_support(member_operation::move_construct);
	}

	public function supports_copy_assignment(): bool
	{
		return $this->supports_value_copy() && $this->members_support(member_operation::copy_assign);
	}

	public function supports_move_assignment(): bool
	{
		return $this->movable_layout() && $this->members_support(member_operation::move_assign);
	}

	private function movable_layout(): bool
	{
		return $this->supports_storage() && !($this->storage & (Value_Storage::IN_PLACE_ONLY | Value_Storage::AUTHORED_DROP_MASK));
	}

	/** Prove every possible alternative without inspecting inactive payloads at runtime. */
	private function members_support(member_operation $operation): bool
	{
		if ($this->base_type !== null && !$operation->available($this->base_type)) return false;
		foreach ($this->declaration->fields as $field) if (!$operation->available($field->type_def())) return false;
		if ($this->declaration instanceof ast_payload_enum_declaration) {
			foreach ($this->declaration->variants as $variant) {
				foreach ($variant->payloads as $payload) if (!$operation->available($payload->type)) return false;
			}
		}
		return true;
	}

	/** Source copying may use field operations even where a native recipe has no evidence. */
	public function supports_value_copy(): bool
	{
		return (bool)($this->storage & Value_Storage::SOURCE_COPY);
	}

	public function supports_carrier_storage(): bool
	{
		return $this->supports_storage() && (bool)($this->storage & Value_Storage::INACTIVE);
	}

	public function require_carrier_storage(ast_node $site): void
	{
		if ($this->layout_ready() && !$this->supports_carrier_storage()
			&& !Lifetime_Evidence::nested_payload($this)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Nullable record requires inert backing and active cleanup: ' . $this->name);
		}
	}

	/** Finish only dirty holders. A failed resolution remains pending for the next generation. */
	public function finish_union_fields(scope $symbols): void
	{
		$errors = [];
		foreach ($this->declaration->fields as $field) {
			if (!($field->type_reference instanceof ast_compound_type_reference)) continue;
			try {
				$field->settle_type(Type_Resolution::class_union($field->type_reference, $symbols, $this->declaration->namespace, $this, $this->dependencies));
			} catch (diagnostic $error) {
				diagnostic_group::collect($errors, $error);
			}
		}
		if ($errors !== []) diagnostic_group::raise($errors);
		$this->layout_state = record_layout_state::ready;
		$this->publish_capabilities();
	}

	public function select_iterator(?ast_function_declaration $method): void
	{
		$this->iterator = $method;
	}

	/** Check once after ordinary signature preparation; all bodies consume the settled method. */
	public function prepare_iterator(scope $symbols): void
	{
		if ($this->iterator !== null) return;
		$written = null;
		foreach ($this->declaration->interface_references as $reference) {
			if ($reference->name !== Iterator_Contract::NAME) continue;
			if ($written !== null) throw new diagnostic($reference->source(), $reference->byte_start(), 'Duplicate Iterator contract');
			$written = $reference;
		}
		if ($written === null) return;
		if ($this->declaration->kind !== record_kind::structure) {
			throw new diagnostic($written->source(), $written->byte_start(), 'Class Iterator implementations are deferred');
		}
		$argument = $written->first_child;
		$key_argument = $argument?->next_sibling;
		if ($written->name !== Iterator_Contract::NAME || $argument === null || $key_argument?->next_sibling !== null) {
			throw new diagnostic($written->source(), $written->byte_start(), 'Expected Iterator<T> or Iterator<T,K> contract');
		}
		$element = Type_Resolution::named($argument, $symbols, $this->declaration->namespace, $this, $this->dependencies);
		$key = $key_argument === null ? null : Type_Resolution::named($key_argument, $symbols, $this->declaration->namespace, $this, $this->dependencies);
		$method = $this->declaration->methods[Iterator_Contract::METHOD] ?? null;
		if ($element === null || ($key_argument !== null && $key === null) || $method === null
			|| $method->has_virtual_dispatch() || !Iterator_Contract::validate($method, $element, $key)) {
			throw new diagnostic($written->source(), $written->byte_start(), 'Iterator requires public instance ' . Iterator_Contract::METHOD . '(T &value' . ($key_argument === null ? '' : ', K &key') . '): bool');
		}
		$this->dependencies?->watch($symbols->entry($method->symbol_key()), $this);
		$this->select_iterator($method);
	}

	public function iteration(): ?iterable_type
	{
		return $this->iterator === null ? null : $this;
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return $this->iterator;
	}

	public function iteration_value_type(): type_definition
	{
		return $this->iterator->parameters[0]->type_def();
	}

	public function iteration_key_type(): ?type_definition
	{
		return ($this->iterator->parameters[1] ?? null)?->type_def();
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return '';
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return '';
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		throw new \LogicException('Source traversal calls are emitted through their method declaration');
	}

	/** Direct implemented or extended interfaces in source order. @return record_type_definition[] */
	public function interfaces(): array /** list<record_type_definition> */
	{
		return $this->interfaces;
	}

	/** Collect distinct reachable interfaces once per query. @param record_type_definition[] $seen */
	private function collect_interfaces(array &$seen /** array<string,record_type_definition> */): void
	{
		foreach ($this->interfaces as $interface) {
			if (isset($seen[$interface->name])) continue;
			$seen[$interface->name] = $interface;
			$interface->collect_interfaces($seen);
		}
	}

	/** Read original obligations through settled edges. @return ast_function_declaration[] */
	public function interface_requirements(?string $name = null): array /** list<ast_function_declaration> */
	{
		$interfaces = [];
		for ($type = $this; $type !== null; $type = $type->base()) $type->collect_interfaces($interfaces);
		$requirements = [];
		foreach ($interfaces as $interface) {
			if ($name === null) {
				foreach ($interface->declaration->methods as $method) $requirements[] = $method;
			} elseif (isset($interface->declaration->methods[$name])) $requirements[] = $interface->declaration->methods[$name];
		}
		return $requirements;
	}

	/** Select the prepared called-type specialization for a generated static interface forward. */
	public function forward_implementation(ast_function_declaration $method): ast_function_declaration
	{
		return $method->is_static ? $method->root()->static_implementations($method)[spl_object_id($this->symbol)] : $method;
	}

	/** A prepared interface slot can add dispatch to an inherited ordinary implementation. */
	public function interface_dispatch(string $name): bool
	{
		return isset($this->interface_forwards[$name]) || ($this->base()?->interface_dispatch($name) ?? false);
	}

	public function array_bytes(): int /** uint32 */
	{
		return $this->array_bytes;
	}

	public function base(): ?self
	{
		return $this->base_type instanceof self ? $this->base_type : null;
	}

	public function exception_base(): ?type_exception
	{
		return $this->base_type instanceof type_exception ? $this->base_type : null;
	}

	/** Source inheritance follows the existing nominal links to the canonical runtime root. */
	public function exception_descendant(): bool
	{
		return $this->base_type?->exception_descendant() ?? false;
	}

	/** Default construction must satisfy the effective authored or synthesized contract. */
	public function requires_constructor_inputs(): bool
	{
		if ($this->declaration->archive_construction_forbidden() || $this->declaration instanceof ast_payload_enum_declaration) return true;
		$constructor = $this->constructor();
		if ($constructor !== null) return !$constructor->accepts_argument_count(0);
		foreach ($this->declaration->data_constructor?->parameters ?? [] as $field) {
			if ($field->required_data_input()) return true;
		}
		return false;
	}

	/** An enclosing record can initialize a verified provider default without calling a constructor. */
	public function requires_inline_field_initializer(): bool
	{
		return $this->requires_constructor_inputs() && !Library_Opaque_Record::has_inert_inline_default($this)
			&& !Library_Regex_Offset::has_inline_default($this);
	}

	/** A concrete allocation must stay un-lockable through its entire constructor chain. */
	public function needs_construction_control(): bool
	{
		for ($type = $this; $type !== null; $type = $type->base()) {
			if ($type->declaration->observes_constructing_receiver) return true;
		}
		return false;
	}

	/** The effective constructor remains owned by its original declaration. */
	public function constructor(): ?ast_function_declaration
	{
		return $this->declaration->methods['__construct'] ?? $this->base()?->constructor();
	}

	public function has_deferred_fields(): bool
	{
		foreach ($this->declaration->fields as $field) if ($field->deferred) return true;
		return false;
	}

	/** Nearest instance-field declaration; access checks never retry a hidden base field. */
	public function field(string $name): ?ast_instance_field
	{
		return $this->declaration->fields[$name] ?? $this->base()?->field($name);
	}

	/** Each visited record owns its local indexes; return the original declaration for binding. */
	public function static_data_member(string $name, bool $properties, bool $constants, scope $symbols,
		dependency_watcher $watcher, ?Dependency_Watches $dependencies): ?ast_literal_declaration
	{
		for ($type = $this; $type !== null; $type = $type->base()) {
			$record = $type->declaration;
			$dependencies?->watch($symbols->entry($record->symbol_key()), $watcher);
			if ($properties && isset($record->static_properties[$name])) return $record->static_properties[$name];
			if ($constants && isset($record->constants[$name])) return $record->constants[$name];
		}
		return null;
	}

	/** Publish only after the entire record contract succeeds. @param ast_function_declaration[] $hooks */
	public function settle_hook_slots(array $hooks /** array<string,ast_function_declaration> */): void
	{
		foreach ($hooks as $name => $hook) {
			$entry = new symbol_entry();
			$entry->publish($hook);
			$this->hook_slots[$name] = $entry;
		}
	}

	/** Authored methods and the selected abstract declarations native layout and descendant checks must see. @return ast_function_declaration[] */
	public function effective_methods(): array /** array<string,ast_function_declaration> */
	{
		$methods = $this->declaration->methods;
		foreach ($this->hook_slots as $name => $entry) $methods[$name] = $entry->declaration();
		return $methods;
	}

	/** Follow settled ancestry while observing absent nearer methods as well as the selected contract. */
	public function method_symbol(string $name, scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies, ?ast_node $call = null,
		?ast_expression $inferred = null): symbol_entry|generic_call_binding|null
	{
		if (($origin = $this->declaration->generic_origin) !== null) {
			$dependencies?->watch($symbols->entry($origin->symbol_key()), $watcher);
			$method = $origin->method($name);
			if ($method === null || $dependencies === null) return null;
			$arguments = $call instanceof ast_call_expression ? $call->generic_arguments : [];
			$argument = $arguments[0] ?? null;
			$element = null;
			$binder = array_key_first($method->generic_parameters);
			if ($binder !== null) {
				if ($call === null) return null;
				if (count($arguments) > 1) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Generic method takes one type argument: ' . $name);
				}
				if ($argument === null && $inferred === null) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Generic method requires an explicit type argument: ' . $name);
				}
				$element = $inferred === null
					? Type_Resolution::named($argument, $symbols, $call->lexical_root()->scope->namespace, $watcher, $dependencies)
					: $inferred->type_def();
				$site = $argument ?? $inferred;
				$spelling = $argument?->spelling() ?? $element->name;
				if ($element === null) throw new diagnostic($site->source(), $site->byte_start(), 'Unknown generic method argument: ' . $spelling);
				Generic_Capabilities::require_argument($element, $site, $method->generic_parameters[$binder], 'Generic method argument', $method->source()->flavor);
			} elseif ($argument !== null) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Type arguments require an authored generic method: ' . $name);
			}
			return $dependencies->generic_record_methods(true)->request($this->declaration, $method, $symbols, $dependencies, $watcher, $element, $call);
		}
		for ($type = $this; $type !== null; $type = $type->base()) {
			$dependencies?->watch($symbols->entry($type->declaration->symbol_key()), $watcher);
			$symbol = ($type->declaration->root()->scope->parent ?? $symbols)->entry('method:' . $type->name . '::' . $name);
			$dependencies?->watch($symbol, $watcher);
			if ($symbol->declaration() instanceof ast_function_declaration) return $symbol;
			if (isset($type->hook_slots[$name])) return $type->hook_slots[$name];
		}
		if ($call === null) return null;
		$requirements = $this->interface_requirements($name);
		$selected = $requirements[0] ?? null;
		if ($selected === null) return null;
		if (count($requirements) > 1) {
			// A unique visible redeclaration must descend from every competing declaration.
			foreach ($requirements as $method) {
				if ($method->parent->definition->derives_from($selected->parent->definition)) $selected = $method;
			}
			foreach ($requirements as $method) {
				if (!$selected->parent->definition->derives_from($method->parent->definition)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Ambiguous inherited interface method: ' . $name);
				}
			}
		}
		$symbol = ($selected->root()->scope->parent ?? $symbols)->entry($selected->symbol_key());
		$dependencies?->watch($symbol, $watcher);
		return $symbol;
	}

	/** Native layout follows validated written virtual contracts, including inherited ones. */
	public function polymorphic(): bool
	{
		if ($this->hook_slots !== [] || $this->base_type instanceof type_exception || $this->declaration->kind === record_kind::interface_type || $this->interfaces !== []) return true;
		foreach ($this->declaration->methods as $method) if ($method->has_virtual_dispatch()) return true;
		return $this->base()?->polymorphic() ?? false;
	}

	/** Protected access uses lexical ancestry and, for instance members, the receiver's declared type. */
	public function permits_protected_access(ast_node $context, ?self $receiver = null,
		?dependency_watcher $watcher = null): bool
	{
		if (!($context instanceof ast_record_declaration)) return false;
		$caller = $context->definition;
		// Layout invalidation propagates from base to descendant. Observe the roots used by this decision.
		if ($watcher !== null) {
			$caller->dependencies?->watch($caller->symbol, $watcher);
			if ($receiver !== null && $receiver !== $caller) $receiver->dependencies?->watch($receiver->symbol, $watcher);
		}
		return $caller->derives_from($this) && ($receiver === null || $receiver->derives_from($caller));
	}

	/** Settled nominal ancestry includes the concrete base chain and all reachable interfaces. */
	public function derives_from(self $ancestor): bool
	{
		for ($type = $this; $type !== null; $type = $type->base()) {
			if ($type === $ancestor) return true;
			if ($ancestor->declaration->kind === record_kind::interface_type && $type->interfaces !== []) {
				if (in_array($ancestor, $type->interfaces, true)) return true;
				$reachable = [];
				$type->collect_interfaces($reachable);
				if (($reachable[$ancestor->name] ?? null) === $ancestor) return true;
			}
		}
		return false;
	}

	/** Keep inherited declarations at their owner and reject unsupported hiding. */
	private function validate_inherited_members(self $parent): void
	{
		foreach ($this->declaration->fields as $field) {
			$inherited = $parent->field($field->short_name);
			if ($inherited !== null && !($inherited->is_private && $field->is_private)) {
				throw new diagnostic($field->source(), $field->byte_start(), 'Inherited field redeclaration: ' . $field->short_name);
			}
		}
		for ($base = $parent; $base !== null; $base = $base->base()) {
			foreach ($this->declaration->static_properties as $name => $property) {
				if (isset($base->declaration->static_properties[$name]) || isset($base->declaration->fields[$name])) {
					throw new diagnostic($property->source(), $property->byte_start(), 'Inherited property redeclaration: ' . $name);
				}
			}
			foreach ($this->declaration->fields as $name => $field) {
				if (isset($base->declaration->static_properties[$name])) {
					throw new diagnostic($field->source(), $field->byte_start(), 'Inherited property redeclaration: ' . $name);
				}
			}
			foreach ($this->declaration->constants as $name => $constant) {
				if (isset($base->declaration->constants[$name])) {
					throw new diagnostic($constant->source(), $constant->byte_start(), 'Inherited constant redeclaration: ' . $name);
				}
			}
		}
	}

	public function supports_async_parameter(): bool
	{
		return $this->async_task() !== null;
	}

	public function supports_cooperative_parameter(): bool
	{
		return $this->supports_cooperative_word_parameter();
	}

	/** Cooperative frames can copy flat word records and tagged word payloads without active cleanup. */
	private function supports_cooperative_word_parameter(): bool
	{
		if (!$this->supports_storage() || !$this->supports_inline_layout() || !$this->supports_value_copy()
			|| $this->base() !== null || $this->application !== null || $this->declaration->kind !== record_kind::structure
			|| $this->declaration->is_restricted_union
			|| ($this->storage & (Value_Storage::AUTHORED_DROP_MASK | Value_Storage::MANAGED | Value_Storage::IN_PLACE_ONLY))) return false;
		if ($this->declaration instanceof ast_payload_enum_declaration) {
			foreach ($this->declaration->variants as $variant) {
				foreach ($variant->payloads as $payload) {
					if (!self::cooperative_word($payload->type)) return false;
				}
			}
			return true;
		}
		foreach ($this->declaration->fields as $field) {
			if (!self::cooperative_word($field->storage_type())) return false;
		}
		return $this->declaration->fields !== [];
	}

	/** Direct cooperative results use ordinary inline fields and their lexical cleanup. */
	public function supports_cooperative_inline_result(): bool
	{
		$record = $this->declaration;
		if ($this->application !== null || $this->base() !== null || $this->polymorphic() || $record->is_restricted_union
			|| $record instanceof ast_payload_enum_declaration || $this->needs_construction_control()
			|| !in_array($record->kind, [record_kind::structure, record_kind::class_type], true)) return false;
		return array_all($record->fields, static fn(ast_instance_field $field): bool =>
			self::cooperative_word($field->storage_type()) || $field->storage_type()->scalar_kind() === value_kind::string)
			&& $this->supports_async_storage();
	}

	/** Ordinary inline records are present. Standard collections retain their source condition contract. */
	public function prepare_condition(ast_expression $value): void
	{
		if ($this->application?->origin->standard_family !== null)
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported condition type: ' . $this->diagnostic_name());
	}

	/** Qualify source static collections whose compact owners can start in empty storage. */
	public function supports_default_static_property(): bool
	{
		if ($this->static_collection_provider()) {
			if (!$this->layout_ready() || !$this->supports_value_copy() || !$this->supports_carrier_storage()) return false;
			return array_all($this->declaration->fields,
				static fn(ast_instance_field $field): bool => Physical_Storage::compact_header($field->storage_type()));
		}
		return Type_Resolution::published_collection($this)?->supports_default_static_property() ?? false;
	}

	/** Only the installed source providers publish the compact collection fields. */
	private function static_collection_provider(): bool
	{
		return Generic_Policy::projected_locals() && Generic_Policy::compact_buffers() && $this->source_arguments() !== null;
	}

	/** Check ownership of every base and embedded field before publishing its task binding. */
	protected function supports_async_storage(): bool
	{
		$node = $this->declaration;
		if (!$this->supports_inline_layout() || $node->is_abstract) return false;
		$destructor = $node->methods['__destruct'] ?? null;
		if ($destructor !== null && ($destructor->is_private || $destructor->is_protected)) return false;
		// An installed collection owns a complete snapshot of its private buffers.
		// Check the public task contract and every stored element separately.
		$collection = $this->application?->origin->standard_family !== null;
		if ($collection && (!Generic_Policy::compact_buffers() || !$this->supports_value_copy()
			|| Type_Resolution::published_collection($this)?->async_task() === null)) return false;
		// Layout preparation already checks base destruction and rejects inline cycles.
		for ($part = $this; $part !== null; $part = $part->base()) {
			foreach ($part->declaration->fields as $field) {
				$type = $field->storage_type();
				if ($collection && Physical_Storage::compact_header($type)) {
					if (!$type->element_type->supports_async_parameter()) return false;
					continue;
				}
				// An inline byte array moves with its enclosing record.
				if (!($type instanceof fixed_array_type) && !$type->supports_async_parameter()) return false;
			}
		}
		return true;
	}

	/** A base subobject or handle may name an abstract record; standalone inline storage requires a concrete value. */
	public function require_complete_value(ast_node $site, bool $runtime_owned = false): void
	{
		if ($this->declaration instanceof ast_generic_record_declaration) {
			throw new diagnostic($site->source(), $site->byte_start(), Type_Resolution::arity_message($this->name, count($this->declaration->generic_parameters)));
		}
		$this->require_destruction($site, $runtime_owned);
		if (!$this->declaration->is_abstract) return;
		throw new diagnostic($site->source(), $site->byte_start(), $this->declaration->kind === record_kind::structure
			? 'Abstract struct cannot be used as a complete value: ' . $this->name : 'Cannot instantiate an abstract class');
	}

	/** An inline value cleans up in its lexical scope; native allocation and container helpers require public access. */
	public function require_destruction(ast_node $site, bool $runtime_owned = false): void
	{
		$method = $this->declaration->methods['__destruct'] ?? null;
		if ($method === null || (!$method->is_private && !$method->is_protected)) return;
		if (!$runtime_owned) {
			for ($context = $site; isset($context->parent); $context = $context->parent) {
				if (!($context instanceof ast_record_declaration)) continue;
				if ($context === $this->declaration || ($method->is_protected && $this->permits_protected_access($context))) return;
				break;
			}
		}
		throw new diagnostic($site->source(), $site->byte_start(), 'Inaccessible destructor: ' . $this->name);
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	/** Snapshot a field value before overwriting storage that might own its containing allocation. */
	public function lower_scalar_conversion(int $conversion /** uint16 */, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		$value = parent::lower_scalar_conversion($conversion, $value, $syntax, $source_type);
		if ($syntax instanceof ast_field_expression && ($syntax->parent instanceof ast_field_assignment
			|| $syntax->parent instanceof ast_assignment_statement || $syntax->parent instanceof ast_condition_assignment)) {
			for ($field = $syntax; $field instanceof ast_field_expression; $field = $field->receiver) {
				if ($field->receiver->type_def() instanceof shared_record_type_definition) return $this->cpp_type() . '(' . $value . ')';
			}
		}
		return $value;
	}

	/** Intern the result while observable without making the payload retain its own carrier. */
	public function record_result(): aggregate_result_type_definition
	{
		return aggregate_result_type_definition::of('result', $this->default_type());
	}

	/** Intern the optional for this nominal declaration without retaining old compiler generations. */
	public function nullable_type(): type_definition
	{
		/** @var \WeakMap<self,\WeakReference<nullable_record_type_definition>> $optionals */
		static $optionals = new \WeakMap();
		$type = ($optionals[$this] ?? null)?->get();
		if ($type === null) {
			$type = new nullable_record_type_definition($this);
			$optionals[$this] = \WeakReference::create($type);
		}
		return $type;
	}

	/** Separate source records from synthesized functions, owners and variables in the enclosing app namespace. */
	public function cpp_namespace(): string
	{
		return Cpp_Identifier::record_namespace($this->declaration->namespace, $this->declaration->short_name);
	}

	public function cpp_type(): string
	{
		return $this->cpp_namespace() . '::' . Cpp_Identifier::source($this->declaration->short_name);
	}

	public function handle_name(string $family): string
	{
		$prefix = $this->declaration->namespace === null ? '' : Cpp_Identifier::application_namespace($this->declaration->namespace) . '::';
		return $prefix . $family . '_' . Cpp_Identifier::qualified_path($this->declaration->short_name);
	}

	public function receiver_record(): ?self
	{
		return $this;
	}

	/** STATIC METHODS */
	/** Cooperative frames carry the canonical integer, floating and boolean ABI words. */
	private static function cooperative_word(type_definition $type): bool
	{
		return $type === type_registry::integer() || $type === type_registry::floating() || $type->scalar_kind() === value_kind::boolean;
	}

	/** Qualified children use a plain word or a recursively acquired compact vector owner. */
	private static function compact_result_record_element(self $type, bool $keyed): bool
	{
		$fields = $type->declaration->fields;
		if (count($fields) !== 1 || !Element_Provider::composed_record($type) || !$type->supports_carrier_storage()
			|| !$type->supports_value_copy() || !Value_Storage::can_replace($type->storage_facts())) return false;
		$word = type_registry::integer();
		$storage = current($fields)->storage_type();
		$application = $type->application;
		if ($application === null) {
			return $type->declaration->kind === record_kind::structure && $storage === $word
				&& !($type->storage_facts() & Value_Storage::AUTHORED_DROP);
		}
		$nested = $type->standard_arguments();
		if (!$nested || $nested->collection_key() !== null) return false;
		$element = $nested->collection_element();
		return Physical_Storage::compact_header($storage, $element)
			&& Collection_Transport::matches('result', $keyed ? 'nested_entries' : 'nested_positions', $element);
	}

	/** Walk prepared inline storage, including fields inherited by a nested payload. */
	private static function trivial_union_payload(?type_definition $type): bool
	{
		if ($type instanceof self) {
			if ($type->declaration->kind !== record_kind::structure || $type->polymorphic()
				|| $type->declaration->method('__destruct') !== null) return false;
			if ($type->base() !== null && !self::trivial_union_payload($type->base())) return false;
			foreach ($type->declaration->fields as $member) {
				if (!self::trivial_union_payload($member->type_def())) return false;
			}
			return true;
		}
		return $type instanceof fixed_array_type || $type instanceof enum_type_definition
			|| $type?->scalar_kind() === value_kind::boolean || ($type !== null && type_registry::is_numeric_scalar($type));
	}

	/** Struct fields permit an empty class handle even when a value of the declared type requires presence. */
	public static function struct_field_type(type_definition $declared): type_definition
	{
		return Resolved_Value::required_shared_payload($declared)?->shared ?? $declared;
	}

	/** Prepare each nested layout dependency in storage order, with the caller's active cycle path.
	 * @param bool[] $active @param array<string,compiler_diagnostic> $failed */
	private static function prepare_collection_records(application_collection_type $type, scope $symbols,
		array &$active /** array<string,bool> */, ?preparation_work $work, array &$failed /** array<string,compiler_diagnostic> */): void
	{
		foreach ($type->concrete_types() as $argument) {
			if ($argument instanceof application_collection_type) {
				self::prepare_collection_records($argument, $symbols, $active, $work, $failed);
			}
			// A concrete owner element stores a handle whose layout is independent of its payload.
			if ($argument instanceof self) $argument->prepare_layout($symbols, $active, $work, $failed, true);
		}
	}
}

/** Canonical identity of a strong owner or weak observer of an application record. */
abstract class record_handle_definition extends type_definition implements modified_value, record_owner_type, default_construction_provider
{
	use copyable_value_type;
	use concrete_async_task;

	/** PROPERTIES */
	/** Native non-owning payload identity. */
	public private(set) record_type_definition $payload;

	/** CONSTRUCTOR */
	protected function __construct(record_type_definition $payload, ?string $name = null)
	{
		parent::__construct($name ?? Resolved_Value::storage_mode($this)->name . '<' . $payload->name . '>');
		$this->payload = $payload;
	}

	/** METHODS */
	/** A view can change the supplied nominal target but cannot change ownership. */
	final protected function admits_view(type_definition $source): bool
	{
		return $source instanceof self && Resolved_Value::storage_mode($source) === Resolved_Value::storage_mode($this)
			&& $source->payload->derives_from($this->payload);
	}

	final public function default_construction(): default_construction
	{
		return Resolved_Value::allows_absence($this) ? default_construction::empty : default_construction::deferred;
	}

	final public function record_owner(): self
	{
		return $this;
	}

	final public function resolved_payload(): record_type_definition
	{
		return $this->payload;
	}

	public function supports_async_parameter(): bool
	{
		return true;
	}

	public function supports_cooperative_parameter(): bool
	{
		return true;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::CARRIER | Value_Storage::MANAGED | Value_Storage::OWNER;
	}

	/** An omitted by-value argument can have an empty default for a copyable handle. */
	public function accepts_null_default(): bool
	{
		return $this->supports_value_copy();
	}
}

/** Strong owners borrow the record for members and observe the handle for truth and equality. */
abstract class strong_record_type_definition extends record_handle_definition implements ordinary_presence_type
{
	final public function receiver_record(): record_type_definition
	{
		return $this->resolved_payload();
	}

	abstract protected function admits_identity(type_definition $peer): bool;

	public function supports_identity(flavor $flavor): bool
	{
		return $this->admits_identity($this);
	}

	/** Ordinary and strict equality use allocation identity for owners and presence for null. */
	public function prepare_binary(ast_binary_expression $value): void
	{
		$first = $value->left->type_def() === $this;
		$peer_type = ($first ? $value->right : $value->left)->type_def();
		$compatible = $peer_type->scalar_kind() === value_kind::null || $this->admits_identity($peer_type);
		if (!$compatible || !in_array($value->operator, [
			binary_operator::equal, binary_operator::not_equal, binary_operator::identical, binary_operator::not_identical], true)) {
			throw new diagnostic($value->source(), $value->byte_start(), static::COMPARISON_ERROR);
		}
		$comparison = match (true) {
			$peer_type->scalar_kind() !== value_kind::null => owner_comparison::identity,
			$first => owner_comparison::left_presence,
			default => owner_comparison::right_presence,
		};
		$value->settle_binary(type_bool::instance(), $this, owner_comparison: $comparison);
	}

	/** Preserve effects of a null-valued expression and evaluate operands once in source order. */
	public function lower_prepared_binary(ast_binary_expression $expr, string $left, string $right, bool $typed_initializer = false,
		bool $bare_comparison = false): string
	{
		if ($expr->owner_comparison === owner_comparison::identity) {
			$op = in_array($expr->operator, [binary_operator::equal, binary_operator::identical], true) ? '==' : '!=';
			$comparison = "($left).ptr $op ($right).ptr";
			return $bare_comparison ? $comparison : '(' . $comparison . ')';
		}
		$owner_first = $expr->owner_comparison === owner_comparison::left_presence;
		return $this->lower_null_presence_comparison($expr, $this->lower_cpp_condition($owner_first ? $left : $right),
			$owner_first ? $right : $left);
	}

	public function prepare_condition(ast_expression $value): void
	{
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return $this->lower_cpp_presence($value);
	}

	public function lower_cpp_presence(string $value): string
	{
		return '((' . $value . ').ptr != nullptr)';
	}
}

/** Move-only ownership of one concrete payload; borrowing does not transfer the allocation. */
final class unique_record_type_definition extends strong_record_type_definition
{
	/** CONSTANTS */
	protected const string COMPARISON_ERROR = 'Unique owner supports equality against null';

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $payload)
	{
		parent::__construct($payload);
	}

	/** METHODS */
	public function value_modifiers(): int /** uint8 */
	{
		return value_storage_mode::unique->value | Resolved_Value::ABSENT_ALLOWED;
	}

	protected function admits_identity(type_definition $peer): bool
	{
		return false;
	}

	public function cpp_type(): string
	{
		return $this->payload->handle_name('unique');
	}

	public function supports_value_copy(): bool
	{
		return false;
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::MOVE_ONLY | Value_Storage::MANAGED | Value_Storage::OWNER;
	}

	/** Selection operands are checked individually before the resulting owned value can transfer. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int
	{
		$source = $value->type_def();
		$view = ($context === conversion_context::assignment || $context === conversion_context::typed_destination)
			&& $source !== $this && $this->admits_view($source) && $this->payload->polymorphic()
			&& !$value instanceof ast_new_expression
			&& !($value instanceof ast_call_expression && $value->constructed_record() !== null);
		if (($source === $this || $view) && !($value instanceof ast_struct_default || $value instanceof ast_new_expression
			|| ($value instanceof ast_ownership_expression && $value->operation === 'move')
			|| $value instanceof ast_ternary_expression || $value instanceof ast_await_expression
			|| ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce && $value->left->type_def() instanceof self)
			|| ($value instanceof ast_call_expression && $value->reference_origin() === null))) {
			if ($source === $this && $value instanceof ast_name_expression && $value->parent instanceof ast_local_declaration) {
				throw new diagnostic($value->source(), $value->byte_start(), 'Cannot copy a local of type ' . $this->name);
			}
			throw new diagnostic($value->source(), $value->byte_start(), 'Transferring a named unique owner requires move');
		}
		if ($view) return value_conversion::owner_view;
		return parent::prepare_scalar_conversion($value, $context);
	}
}

/** Non-owning observer of a record allocation. Only lock() exposes its payload. */
final class weak_record_type_definition extends record_handle_definition
{
	use collection_specializations;

	/** PROPERTIES */
	private ?runtime_function $emptiness = null;

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $payload)
	{
		parent::__construct($payload);
	}

	/** METHODS */
	public function value_modifiers(): int /** uint8 */
	{
		return value_storage_mode::weak->value | Resolved_Value::ABSENT_ALLOWED;
	}

	public function cpp_type(): string
	{
		return $this->payload->handle_name('weak');
	}

	/** A weak view retains the same control block even after the payload expires. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->value_type();
		if (($context === conversion_context::assignment || $context === conversion_context::typed_destination)
			&& $source !== $this && $this->admits_view($source)) {
			return value_conversion::owner_view;
		}
		return parent::prepare_scalar_conversion($value, $context);
	}

	/** Observe the handle's control block without attempting to lock the payload. */
	public function runtime_method(string $name): ?runtime_function
	{
		if ($name !== 'is_empty') return null;
		return $this->emptiness ??= new runtime_function('is_empty', [$this], type_bool::instance(),
			'is_empty', 'scpp/owner_access.hpp', receiver_method: true, retains_receiver: false);
	}
}

/** Exact record owner contract: explicit shared<Struct>, required Class or optional ?Class. */
final class shared_record_type_definition extends strong_record_type_definition implements narrowed_record_view, nullable_provider
{
	use collection_specializations;
	use hash_key_specializations;

	/** CONSTANTS */
	protected const string COMPARISON_ERROR = 'Shared owners require equality against null or related shared types';

	/** PROPERTIES */
	/** Semantic presence contract; both variants use the same native owner. */
	private int $modifiers /** uint8 */;
	public bool $required {
		get => !Resolved_Value::allows_absence($this);
	}

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $payload, bool $required = false)
	{
		$name = !$payload->application && $payload->declaration->kind !== record_kind::structure ? ($required ? '' : '?') . $payload->name : null;
		$this->modifiers = value_storage_mode::shared->value | ($required ? 0 : Resolved_Value::ABSENT_ALLOWED);
		parent::__construct($payload, $name);
	}

	/** METHODS */
	public function value_modifiers(): int /** uint8 */
	{
		return $this->modifiers;
	}

	public function target_type(): self
	{
		return $this;
	}

	public function supports_static_property(): bool
	{
		return !$this->required;
	}

	/** Optional class storage still requires an explicit null initializer. */
	public function supports_default_static_property(): bool
	{
		return false;
	}

	public function accepts_null_default(): bool
	{
		return !$this->required && parent::accepts_null_default();
	}

	public function structural_encoding(): ?encoding_shape
	{
		return encoding_shape::owner;
	}

	public function mutates_referenced_value(): bool
	{
		return true;
	}

	/** Borrow the payload's settled traversal while the emitter retains this shared allocation. */
	public function iteration(): ?iterable_type
	{
		return $this->payload->iteration();
	}

	/** Allocation identity is unchanged by field mutations or adjusted base/interface views. */
	public function lower_cpp_hash_key(string $key): ?string
	{
		return '::scpp::detail::hash_pointer((' . $key . ').ptr)';
	}

	public function lower_cpp_key_equal(string $left, string $right): ?string
	{
		return '((' . $left . ').ptr == (' . $right . ').ptr)';
	}

	protected function admits_identity(type_definition $peer): bool
	{
		return $peer instanceof self && ($this->admits_view($peer) || $peer->admits_view($this));
	}

	public function nullable_type(): self
	{
		return $this->payload->shared;
	}

	/** Same-payload contracts share storage; required destinations check potentially empty owners. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($this->required && $value->constant_known() && $value->constant() === null) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Required object cannot be null: ' . $this->name);
		}
		if ($source instanceof class_union_type_definition) $source = $source->base;
		if ($source instanceof intersection_type_definition) {
			if ($source->base->payload->derives_from($this->payload)) return value_conversion::intersection_base;
			if ($source->capability->payload->derives_from($this->payload)) return value_conversion::intersection_capability;
		}
		if ($this->admits_view($source)) {
			$check = $this->required && Resolved_Value::allows_absence($source);
			if ($source->payload === $this->payload) return $check ? value_conversion::require_owner : value_conversion::identity;
			return $check ? value_conversion::require_owner_view : value_conversion::owner_view;
		}
		if (!$this->required && $source->scalar_kind() === value_kind::null
			&& ($context === conversion_context::assignment || $context === conversion_context::typed_destination)) {
			return value_conversion::empty_owner;
		}
		return parent::prepare_scalar_conversion($value, $context);
	}

	/** Select the shared-view pattern from settled conversion facts; no ancestry query occurs here. */
	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		if ($source instanceof class_union_type_definition) $source = $source->base;
		if ($source instanceof intersection_type_definition && ($conversion === value_conversion::intersection_base || $conversion === value_conversion::intersection_capability)) {
			return $source->project($this, $conversion);
		}
		if ($conversion !== value_conversion::owner_view && $conversion !== value_conversion::require_owner_view) return null;
		if ($source === null) throw new \LogicException('View conversion requires a concrete source type');
		return Cpp_Shared_View::request($source, $this, $conversion === value_conversion::require_owner_view);
	}

	/** Emit remaining presence/empty conversion after any concrete view adapter. */
	public function lower_scalar_conversion(int $conversion /** uint16 */, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		if ($conversion === value_conversion::require_owner) return $this->cpp_type() . '::require(' . $value . ')';
		if ($conversion !== value_conversion::empty_owner) return parent::lower_scalar_conversion($conversion, $value, $syntax, $source_type);
		$empty = $this->cpp_type() . '{}';
		return $syntax instanceof ast_keyword_expression ? $empty : '((void)(' . $value . '), ' . $empty . ')';
	}

	public function convert_scalar_constant(int $conversion /** uint16 */, ast_expression $source): int|float|bool|null|constant_evaluation /** int64|float64|bool|null|constant_evaluation */
	{
		return $conversion === value_conversion::empty_owner ? null : parent::convert_scalar_constant($conversion, $source);
	}

	public function cpp_type(): string
	{
		return $this->payload->handle_name('owner');
	}
}

/** Closed class contract, e.g. NameExpr|FieldExpr, stored as its nearest common class owner. */
final class class_union_type_definition extends type_definition implements record_owner_type
{
	use copyable_value_type;
	use stored_value_type;

	/** PROPERTIES */
	private record_type_definition $first;
	private record_type_definition $second;
	public private(set) shared_record_type_definition $base;

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $first, record_type_definition $second, shared_record_type_definition $base)
	{
		parent::__construct($first->name . '|' . $second->name);
		$this->first = $first;
		$this->second = $second;
		$this->base = $base;
	}

	/** METHODS */
	public function record_owner(): shared_record_type_definition
	{
		return $this->base;
	}

	public function cpp_type(): string
	{
		return $this->base->cpp_type();
	}

	public function call_result_type(ast_expression $site): type_definition
	{
		return $this->receiver_view($site) ?? $this;
	}

	/** A member receiver uses the native base view; forwarding a whole field retains the closed contract. */
	public function receiver_view(ast_expression $value): ?shared_record_type_definition
	{
		$parent = $value->parent;
		return ($parent instanceof ast_field_expression || $parent instanceof ast_call_expression) && $parent->receiver === $value ? $this->base : null;
	}

	public function mutates_referenced_value(): bool
	{
		return true;
	}

	/** @return list<record_type_definition> */
	public function arms(): array /** list<record_type_definition> */
	{
		return [$this->first, $this->second];
	}

	public function has_arm(record_type_definition $record): bool
	{
		return $record === $this->first || $record === $this->second;
	}

	/** The tested arm was admitted by object-access preparation. */
	public function remaining_arm(record_type_definition $tested): shared_record_type_definition
	{
		return ($tested === $this->first ? $this->second : $this->first)->required;
	}

	/** Test membership before choosing the existing shared-owner conversion. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($source === $this) return value_conversion::identity;
		$payload = Resolved_Value::required_shared_payload($source);
		if ($payload !== null && ($payload->derives_from($this->first) || $payload->derives_from($this->second))) {
			return $source === $this->base ? value_conversion::identity : value_conversion::owner_view;
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Argument must belong to ' . $this->name);
	}

	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		return $this->base->cpp_conversion_adapter($conversion, $source);
	}
}

/** A required class and capability on one allocation, e.g. Base&Readable. */
final class intersection_type_definition extends type_definition implements record_owner_type
{
	use copyable_value_type;
	use stored_value_type;

	/** PROPERTIES */
	public private(set) shared_record_type_definition $base;
	public private(set) shared_record_type_definition $capability;

	/** CONSTRUCTOR */
	public function __construct(shared_record_type_definition $base, shared_record_type_definition $capability)
	{
		parent::__construct($base->name . '&' . $capability->name);
		$this->base = $base;
		$this->capability = $capability;
	}

	/** METHODS */
	public function record_owner(): shared_record_type_definition
	{
		return $this->base;
	}

	public function cpp_type(): string
	{
		return 'scpp_intersection_' . bin2hex($this->name);
	}

	public function supports_callback_component(passing_mode $mode): bool
	{
		return false;
	}

	/** Select the occurrence's shared receiver before ordinary field or method preparation. */
	public function receiver_view(ast_name_expression $syntax, scope $symbols, ast_function_body $body, ?Dependency_Watches $dependencies): ?shared_record_type_definition
	{
		$parent = $syntax->parent;
		if ($parent instanceof ast_field_expression && $parent->receiver === $syntax) return $this->base;
		if (!($parent instanceof ast_call_expression) || $parent->receiver !== $syntax) return null;
		if ($this->base->payload->derives_from($this->capability->payload)) return $this->base;
		$separator = strrpos($parent->name, '\\');
		$name = $separator === false ? $parent->name : substr($parent->name, $separator + 1);
		$base = $this->base->payload->method_symbol($name, $symbols, $body, $dependencies, $parent);
		if ($base === null) return $this->capability;
		$other = $this->capability->payload->method_symbol($name, $symbols, $body, $dependencies, $parent);
		if ($other !== null && $other !== $base) throw new diagnostic($parent->source(), $parent->byte_start(), 'Ambiguous intersection method: ' . $name);
		return $this->base;
	}

	/** Prove both components from the declared argument type and record the native view adjustments. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$from = $value->type_def();
		if ($from === $this) return value_conversion::identity;
		if ($from instanceof self && $from->base->payload->derives_from($this->base->payload)) {
			if ($from->base->payload->derives_from($this->capability->payload)) return value_conversion::intersection_base;
			if ($from->capability->payload->derives_from($this->capability->payload)) return value_conversion::intersection_capability;
		}
		$payload = Resolved_Value::required_shared_payload($from);
		if ($payload?->derives_from($this->base->payload) && $payload->derives_from($this->capability->payload)) return value_conversion::owner_view;
		throw new diagnostic($value->source(), $value->byte_start(), 'Argument must statically satisfy ' . $this->name);
	}

	/** Bind once by transferring the input snapshot into one owner and setting its two typed views. */
	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		if ($conversion === value_conversion::identity) return null;
		$owner = $source instanceof self ? 'source.base' : 'source';
		$view = $conversion === value_conversion::intersection_capability ? 'source.capability' : $owner . '.view';
		$body = "\t" . $this->cpp_type() . " result;\n\tresult.capability = $view;\n\tresult.base.view = $owner.view;\n"
			. "\tresult.base.ptr = $owner.ptr;\n\t$owner.ptr = nullptr;\n\treturn result;\n";
		return new cpp_inline_adapter('bind_intersection_' . $conversion, [new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::value)], $this, $body, true);
	}

	/** Transfer the retained owner to a constituent view; the source parameter is a by-value snapshot. */
	public function project(shared_record_type_definition $target, int $conversion /** uint16 */): cpp_inline_adapter
	{
		$body = "\t" . $target->cpp_type() . " result;\n\tresult.view = source." . ($conversion === value_conversion::intersection_base ? 'base.view' : 'capability')
			. ";\n\tresult.ptr = source.base.ptr;\n\tsource.base.ptr = nullptr;\n\treturn result;\n";
		return new cpp_inline_adapter('project_intersection_' . $conversion, [new cpp_adapter_parameter($this, 'source', cpp_adapter_mode::value)], $target, $body, true);
	}
}
