<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Written record storage default; native uint8. */
enum record_kind: int
{
	case structure = 0;
	case class_type = 1;
	case interface_type = 2;
}

/** One instance field in the record layout, e.g. private int $x; */
final class ast_instance_field extends ast_node implements ast_declaration_interface
{
	use ast_declaration;
	use trait_member_origin;

	/** PROPERTIES */
	/** Native owning written field type. */
	public private(set) ast_type_reference $type_reference;
	/** Native owning optional literal or enum-case default written on the field. */
	public private(set) ?ast_expression $initializer;
	public private(set) bool $is_private;
	public private(set) bool $is_protected;
	public private(set) bool $is_private_set;
	public private(set) bool $is_readonly;

	/** PREP FACTS */
	/** Prepared fact: typed destination conversion for the written literal or enum case. */
	public int $conversion /** uint16 */ = value_conversion::identity;
	/** Prepared fact: canonical type once the immutable declaration layout has been validated. */
	private ?type_definition $type_def = null;

	/** Prepared fact: true when a direct constructor write or data argument must supply this subobject. */
	public private(set) bool $deferred = false;

	/** Prepared fact: verified factory for a field default, or null for ordinary construction. */
	public private(set) ?library_function $default_factory = null;

	/** CONSTRUCTOR */
	/** Retain the written visibility and attach the field type to its declaration. */
	public function __construct(string $name, ast_type_reference $type, int $start /** uint32 */, int $end /** uint32 */, bool $private,
		?ast_expression $initializer = null, bool $protected = false, bool $readonly = false, bool $private_set = false, bool $borrow_type = false)
	{
		parent::__construct($start, $end);
		$this->is_private = $private;
		$this->is_private_set = $private_set;
		$this->is_protected = $protected;
		$this->is_readonly = $readonly;
		$this->short_name = $name;
		$this->namespace = null;
		$this->type_reference = $type;
		$this->initializer = $initializer;
		$this->attach_children([$borrow_type ? null : $type, $initializer]);
	}

	/** METHODS */
	/** Publish the resolved field type, or release the previous generation’s type on invalidation. */
	public function settle_type(?type_definition $type, ?library_function $default_factory = null, bool $inert_default = false): void
	{
		$this->type_def = $type;
		$this->default_factory = $default_factory;
		$this->deferred = $type !== null && Resolved_Value::record_layout($type) === $type && !$inert_default && $default_factory === null
			&& $type->requires_inline_field_initializer();
	}

	public function type_def(): type_definition
	{
		return $this->type_def ?? throw new \LogicException('Struct field type is not prepared');
	}

	/** Data construction must supply fields whose storage has no ordinary source default. */
	public function required_data_input(): bool
	{
		return $this->initializer === null && ($this->is_readonly || !default_construction::of($this->type_def())->available());
	}

	/** Native field representation for record layout and header dependencies. */
	public function storage_type(): type_definition
	{
		$type = $this->type_def();
		return $type instanceof class_union_type_definition ? $type->base : $type;
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::instance_field;
	}

	public function symbol_key(): string
	{
		return $this->short_name;
	}

	/** STATIC METHODS */
	/** Borrow immutable type syntax. Only the layout owns conversions, deferred state and bound defaults. */
	public static function bind_field(self $syntax): self
	{
		$field = new self($syntax->short_name, $syntax->type_reference, $syntax->start, $syntax->end, $syntax->is_private,
			$syntax->initializer ? self::bound_default($syntax->initializer) : null, $syntax->is_protected,
			$syntax->is_readonly, $syntax->is_private_set, borrow_type: true);
		if ($duplicate = $syntax->duplicate_element()) $field->link_duplicate(self::bind_field($duplicate));
		return $field;
	}

	/** Literal preparation mutates its operands. Rebuild only the containers admitted by field_collection.
	 * The source retains every written node. Cloned leaves have no observed parent until attachment.
	 */
	private static function bound_default(ast_expression $expression): ast_expression
	{
		if ($expression instanceof ast_collection_expression) {
			return new ast_collection_expression($expression->start, $expression->end, array_map(self::bound_default(...), $expression->elements));
		}
		if ($expression instanceof ast_keyed_collection_expression) {
			$entries = [];
			foreach ($expression->entries as $entry) $entries[] = new ast_keyed_entry(self::bound_default($entry->key), self::bound_default($entry->value));
			return new ast_keyed_collection_expression($expression->start, $expression->end, $entries);
		}
		if ($expression instanceof ast_unary_expression) {
			return new ast_unary_expression($expression->start, $expression->end, $expression->operator, self::bound_default($expression->operand));
		}
		return clone $expression;
	}

	/** Attach each declared field, including erroneous duplicates retained for diagnostics. @param ast_instance_field[] $fields */
	public static function attach_all(array $fields /** array<string,ast_instance_field> */, ast_field_owner $owner): void
	{
		foreach ($fields as $field) {
			for ($node = $field; $node !== null; $node = $node->duplicate_element()) {
				$node->attach($owner, observe: true);
			}
		}
	}
}

/** Source-owned class or struct, with one nominal payload and original member owners. */
class ast_record_declaration extends ast_field_owner implements ast_method_owner
{
	use ast_declaration;
	use ast_methods;

	/** PROPERTIES */
	/** Prepared constructor demand for a pending weak receiver. */
	public bool $observes_constructing_receiver = false;
	/** @var array<string,list<ast_function_declaration>> Bodyless trait requirements grouped by effective method name. */
	public private(set) array $trait_hooks /** array<string,list<ast_function_declaration>> */;
	/** @var ast_constant_declaration[] Public constants indexed independently of fields and methods. */
	public private(set) array $constants /** array<string,ast_constant_declaration> */;
	/** @var ast_global_declaration[] Static properties share one storage location per declaring type. */
	public private(set) array $static_properties /** array<string,ast_global_declaration> */;
	/** Native owning canonical type for this declaration generation. */
	public private(set) record_type_definition $definition;
	public private(set) record_kind $kind;
	public private(set) bool $is_abstract;
	public private(set) bool $is_final;
	public private(set) bool $is_readonly;
	public private(set) bool $is_data;
	/** An installed declaration publishes ownership and copying without a source constructor. */
	public private(set) bool $archive_opaque = false;
	/** Package that published the opaque nominal identity. */
	public private(set) ?string $archive_owner = null;
	/** The installed field projection exposes reads and copies of provider-constructed values. */
	public private(set) bool $archive_projection = false;
	public private(set) bool $exported = false;
	/** @var array<string,mixed>|null Verified ordinary projection descriptor. */
	public private(set) ?array $archive_projection_row = null;
	public private(set) bool $is_restricted_union;
	/** Source family of this instantiated data struct, if any. */
	public private(set) ?ast_generic_record_declaration $generic_origin = null;
	/** @var array<string,type_definition> Bound types in the order of the family's declarations. */
	public private(set) array $generic_arguments /** array<string,type_definition> */ = [];
	private int $name_at /** uint32 */;
	/** Public typed inputs for synthesized keyed construction, in declaration order. */
	public private(set) ?data_constructor_signature $data_constructor;
	/** Native owning optional written base, independent of resolution success. */
	public private(set) ?ast_type_reference $base_reference;
	/** Native owning written interface edges; valid multiplicity, independent of the single record base. @var ast_type_reference[] */
	public private(set) array $interface_references /** list<ast_type_reference> */;

	/** CONSTRUCTOR */
	/**
	 * @param array<string,list<ast_function_declaration>> $hooks
	 * @param ast_type_reference[] $interface_references
	 * @param ast_instance_field[] $fields
	 * @param ast_record_member[] $members All occurrences in source order before duplicate publication.
	 */
	public function __construct(string $name, ?string $namespace, array $fields /** array<string,ast_instance_field> */,
		int $start /** uint32 */, int $end /** uint32 */, array $members /** list<ast_record_member> */ = [],
		?ast_type_reference $base_reference = null, record_kind $kind = record_kind::structure, bool $abstract = false, array $interface_references /** list<ast_type_reference> */ = [], bool $final = false, array $hooks /** array<string,list<ast_function_declaration>> */ = [], bool $data = false, ?int $name_at = null, bool $readonly_class = false, bool $restricted_union = false, ?record_type_definition $layout = null)
	{
		parent::__construct($start, $end, $fields);
		$this->short_name = $name;
		$this->namespace = $namespace;
		$this->trait_hooks = $hooks;
		foreach ($hooks as $requirements) {
			foreach ($requirements as $requirement) $requirement->attach($this);
		}
		$methods = [];
		$constants = [];
		$properties = [];
		foreach ($members as $member) {
			$member->attach($this);
			if ($member instanceof ast_constant_declaration) $constants[$member->short_name] ??= $member;
			elseif ($member instanceof ast_global_declaration) $properties[$member->short_name] ??= $member;
			else $methods[$member->short_name] ??= $member;
		}
		$this->methods = $methods;
		$this->constants = $constants;
		$this->static_properties = $properties;
		ast_instance_field::attach_all($fields, $this);
		$this->base_reference = $base_reference;
		$base_reference?->attach($this);
		$this->interface_references = $interface_references;
		foreach ($interface_references as $reference) $reference->attach($this);
		$this->kind = $kind;
		$this->is_abstract = $abstract;
		$this->is_final = $final;
		$this->is_readonly = $readonly_class;
		$this->is_data = $data;
		$this->is_restricted_union = $restricted_union;
		$this->name_at = $name_at ?? $start + 1;
		$this->data_constructor = $data && !isset($methods['__construct']) ? new data_constructor_signature($this->name()) : null;
		$this->definition = $layout ?? new record_type_definition($this);
	}

	/** METHODS */
	/** Attach the family and the bindings that its prepared members reference. @param array<string,type_definition> $arguments */
	public function bind_generic_record(ast_generic_record_declaration $origin, array $arguments /** array<string,type_definition> */): void
	{
		$this->generic_origin = $origin;
		$this->generic_arguments = $arguments;
	}

	public function type_definition(): type_definition
	{
		return $this->definition->default_type();
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::type_declaration;
	}

	public function mark_archive_opaque(string $module): void
	{
		$this->archive_opaque = true;
		$this->archive_owner = $module;
	}

	public function mark_exported(): void
	{
		$this->exported = true;
	}

	/** @param array<string,mixed>|null $row Verified interface row for the provider projection. */
	public function mark_archive_projection(?array $row = null): void
	{
		$this->archive_projection = true;
		$this->archive_projection_row = $row;
	}

	public function archive_construction_forbidden(): bool
	{
		return $this->archive_opaque || $this->archive_projection;
	}

	public function symbol_key(): string
	{
		$types = $this->parent->type_availability ?? null;
		if (isset($types->layout_products[$this->short_name])) return 'layout:' . $this->name();
		return 'class:' . $this->name();
	}

	public function name_position(): int /** uint32 */
	{
		return $this->name_at;
	}
}

/** One weak edge per canonical argument. The family owns the root and determines arity. */
final class application_index
{
	/** @var \WeakMap<type_definition,application_index|\WeakReference<record_type_definition>> */
	private \WeakMap $children;

	public function __construct()
	{
		$this->children = new \WeakMap();
	}

	/** @param list<type_definition> $arguments */
	public function resolve(ast_generic_record_declaration $family, array $arguments, bool $weak_cache = false): record_type_definition
	{
		$node = $this;
		$last = array_pop($arguments);
		foreach ($arguments as $argument) $node = $node->children[$argument] ??= new self();
		$type = ($node->children[$last] ?? null)?->get();
		if (!$type) {
			$arguments[] = $last;
			$type = new record_type_definition(new applied_type($family, $arguments, $weak_cache));
			$node->children[$last] = \WeakReference::create($type);
		}
		return $type;
	}

	/** @return iterable<record_type_definition> */
	public function layouts(): iterable
	{
		foreach ($this->children as $child) {
			if ($child instanceof self) yield from $child->layouts();
			elseif ($type = $child->get()) yield $type;
		}
	}
}

/** A source generic family owns its field syntax and interns the concrete records used by consumers. */
final class ast_generic_record_declaration extends ast_record_declaration
{
	/** PROPERTIES */
	private application_index $specializations;
	private ?application_index $weak_caches = null;
	/** @var array<string,list<string>> */
	public private(set) array $roles = [];
	public private(set) int $role_mask /** uint32 */ = 0;
	/** @var array<string,shared_generic_plan> Installed member contracts without executable bodies. */
	public private(set) array $installed = [];
	public private(set) ?string $standard_family = null;

	/** @var generic_parameter_type[] One abstract argument for each receiver binder. */
	private array $abstract_arguments /** list<generic_parameter_type> */ = [];

	/** @var array<string,int> Capability flags keyed by binder in declaration order. */
	public private(set) array $generic_parameters /** array<string,int> */;

	/** CONSTRUCTOR */
	/**
	 * @param array<string,ast_instance_field> $fields
	 * @param array<string,int> $generic_parameters
	 * @param list<ast_record_member> $members
	 * @param list<ast_type_reference> $adoptions
	 */
	public function __construct(string $name, ?string $namespace, array $fields /** array<string,ast_instance_field> */,
		int $start /** uint32 */, int $end /** uint32 */, array $generic_parameters /** array<string,int> */,
		int $name_at /** uint32 */, array $members /** list<ast_record_member> */, public private(set) array $adoptions /** list<ast_type_reference> */ = [])
	{
		parent::__construct($name, $namespace, $fields, $start, $end, $members, name_at: $name_at);
		$this->attach_children($adoptions);
		$this->generic_parameters = $generic_parameters;
		$this->specializations = new application_index();
	}

	/** METHODS */
	/** @param array<string,list<string>> $roles */
	public function adopt(array $roles): void
	{
		$this->roles = $roles;
		$mask = 0;
		foreach ($roles as $name => $_) $mask |= type_registry::CAPABILITY_FLAGS[$name];
		$this->role_mask = Generic_Capabilities::closure($mask | ($this->role_mask & (Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::WRITABLE_ITERATION)));
	}

	/** @param array<string,shared_generic_plan> $plans */
	public function install(array $plans, ?string $standard_family = null, int $grants = 0): void
	{
		$this->require_shared_methods();
		$this->installed = $plans;
		$this->bind_collection($standard_family, $grants);
	}

	public function mark_exported(): void
	{
		$this->require_shared_methods();
		parent::mark_exported();
	}

	/** Published method plans have no source specialization input in the installed interface. */
	private function require_shared_methods(): void
	{
		foreach ($this->methods as $method) {
			if ($method->physical_specialization)
				throw new diagnostic($method->source(), $this->root()->byte_at($method->modifier_start),
					'#[Specialize] is incompatible with a shared export');
		}
	}

	public function bind_collection(?string $standard_family, int $grants): void
	{
		// Each publication supplies both private permissions. Public adoptions survive withdrawal.
		$private = Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::WRITABLE_ITERATION;
		$this->standard_family = $standard_family;
		$this->role_mask = ($this->role_mask & ~$private) | ($standard_family === null ? 0 : ($grants & $private));
	}

	/** Implicit SDK declarations do not occupy the application's class namespace. */
	public function symbol_key(): string
	{
		$types = $this->parent->type_availability ?? null;
		if (isset($types->layout_products[$this->short_name])) return 'layout:' . $this->name();
		if ($this->standard_family !== null) return $this->root()->type_availability->collection_symbol($this->standard_family);
		$source = $types?->source_collection;
		if ($source !== null && $this->name() === $types->standard_collections[$source]) return $types->collection_symbol($source);
		return parent::symbol_key();
	}

	/** Check receiver-bound methods with the declared abstract capabilities. @return generic_parameter_type[] */
	public function abstract_arguments(): array /** list<generic_parameter_type> */
	{
		if ($this->abstract_arguments === []) {
			foreach ($this->generic_parameters as $name => $flags) $this->abstract_arguments[] = new generic_parameter_type($name, $flags);
		}
		return $this->abstract_arguments;
	}

	/** Intern the ordered arguments without publishing the internal name as source syntax. @param type_definition[] $arguments */
	public function specialize(array $arguments /** list<type_definition> */, symbol_entry $family,
		Dependency_Watches $dependencies, bool $weak_cache = false): record_type_definition
	{
		if (Collection_Roles::is_sparse_cursor_provider($this)) Collection_Roles::require_sparse_arguments($this, $arguments);
		$index = $weak_cache ? ($this->weak_caches ??= new application_index()) : $this->specializations;
		$type = $index->resolve($this, $arguments, $weak_cache);
		$type->bind_layout($this->definition->dependency_source_key(), $family, $dependencies);
		return $type;
	}

	/** Identity retained across edits that preserve the field and method contracts. */
	public function layout_contract_identity(): int /** uint64 */
	{
		return spl_object_id($this->specializations);
	}

	/** Reuse receiver identities only when a replacement has the same written contracts and imports. */
	public function reuse_specializations(ast_generic_record_declaration $previous): bool
	{
		if ($this->generic_parameters !== $previous->generic_parameters
			|| $this->root()->source()->path !== $previous->root()->source()->path
			|| !$this->root()->same_import_bindings($previous->root())
			|| $this->contract_syntax() !== $previous->contract_syntax()) return false;
		// Publication precedes role binding. Compare the selected owner's grants before reusing its layout identity.
		$types = $this->root()->type_availability;
		$prior = $previous->root()->type_availability;
		$family = $types->source_collection;
		if ($family !== $prior->source_collection || ($family !== null
			&& (($types->collection_access[$family] ?? null) !== ($prior->collection_access[$family] ?? null)
				|| ($types->collection_projections[$family] ?? null) !== ($prior->collection_projections[$family] ?? null)))) return false;
		$this->abstract_arguments = $previous->abstract_arguments;
		$this->specializations = $previous->specializations;
		$this->weak_caches = $previous->weak_caches;
		foreach ($this->specialized_layouts() as $layout) {
			$layout->rebind_application($this);
		}
		return true;
	}

	/** @return array{array<string,string>,array<string,array{bool,string}>,list<string>} Lexical field and method contracts in written order. */
	private function contract_syntax(): array
	{
		$fields = array_map(static fn(ast_instance_field $field): string => $field->source_text(), $this->fields);
		$headers = [];
		$file = $this->root();
		foreach ($this->methods as $name => $method) {
			$start = $method->byte_start();
			$headers[$name] = [$method->physical_specialization,
				substr($file->source()->content, $start, $file->byte_at($method->header_end) - $start)];
		}
		return [$fields, $headers, array_map(static fn(ast_type_reference $role): string => $role->spelling(), $this->adoptions)];
	}

	/** @return iterable<record_type_definition> Live specialized layouts for dependency retirement. */
	public function specialized_layouts(): iterable
	{
		yield from $this->specializations->layouts();
		if ($this->weak_caches !== null) yield from $this->weak_caches->layouts();
	}
}

/** Ordered initialization operands and their prepared conversions; the payload owns the constructor declaration. */
abstract class ast_construction_expression extends ast_invocation_expression
{
	/** PREP FACTS */
	/** Prepared fact: positional conversions. @var int[]. */
	private array $conversions /** list<uint16> */ = [];

	/** CONSTRUCTOR */
	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arguments /** list<ast_expression> */ = [],
		public private(set) ?Named_Arguments $named = null, public private(set) bool $unpacked = false)
	{
		parent::__construct($start, $end, $arguments);
		$this->attach_arguments($arguments);
	}

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->invocation($this);
	}

	/** @param list<ast_expression> $arguments */
	protected function attach_arguments(array $arguments): void
	{
		if (!($this instanceof ast_data_construction)) foreach ($arguments as $argument) $argument->attach($this);
	}

	/** @param int[] $conversions */
	public function settle_construction(type_definition $type, array $conversions /** list<uint16> */): void
	{
		$this->conversions = $conversions;
		$this->settle_value($type, null);
	}

	public function conversion(int $index /** uint32 */): int /** uint16 */
	{
		return $this->conversions[$index];
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversions = [];
		$this->named?->reset_preparation();
	}
}

/** Prepared invocation view over the values owned by a contextual record literal. */
final class ast_data_construction extends ast_construction_expression
{
	/** @var list<ast_collection_call> Ordered mutations on a fresh collection owner. */
	public private(set) array $initializers = [];

	public function initialize_with(ast_collection_call $call): void
	{
		$this->initializers[] = $call;
	}
}

/** Internal named signature over public instance fields; ordinary positional construction stays independent. */
final class data_constructor_signature implements named_argument_signature
{
	/** PROPERTIES */
	/** @var ast_instance_field[] */
	public private(set) array $parameters /** list<ast_instance_field> */ = [];

	/** CONSTRUCTOR */
	public function __construct(private string $qualified_name)
	{
	}

	/** METHODS */
	/** @param array<string,ast_instance_field> $fields Fields of this declaration in source order. */
	public function prepare(?self $base, array $fields /** array<string,ast_instance_field> */): void
	{
		$this->parameters = $base?->parameters ?? [];
		foreach ($fields as $field) {
			if (!$field->is_private && !$field->is_protected) $this->parameters[] = $field;
		}
	}

	public function name(): string
	{
		return $this->qualified_name;
	}

	public function parameter_type(int $index /** uint32 */): type_definition
	{
		return $this->parameters[$index]->type_def();
	}

	public function input_mode(int $index /** uint32 */): passing_mode
	{
		return passing_mode::value;
	}

	public function requires_fixed_argument(int $index /** uint32 */): bool
	{
		return $this->parameters[$index]->required_data_input();
	}

	public function variadic_slot(): ?int /** uint32|null */
	{
		return null;
	}

	/** Required fields can follow optional fields. Label binding already checked each omission. */
	public function accepts_argument_count(int $supplied /** uint32 */): bool
	{
		return $supplied <= count($this->parameters);
	}
}

/** Inline declaration initializer, e.g. $p Point; or $p Point(1, 2); */
final class ast_struct_default extends ast_construction_expression
{
	public private(set) bool $deferred = false;

	public function constructs_inline_record(): bool
	{
		return true;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->deferred = false;
	}

	public function settle_storage(type_definition $type, bool $deferred): void
	{
		$this->deferred = $deferred;
		$this->settle_construction($type, []);
	}
}

/** The prepared destination selects inline, shared or unique construction. */
final class ast_new_expression extends ast_construction_expression
{
	/** PROPERTIES */
	/** Native owning written payload type. */
	public private(set) ast_type_reference $target;

	/** PREP FACTS */
	/** Prepared fact: selected native factory, cleared when the constructor is rebound. */
	public private(set) ?runtime_function $runtime_factory = null;
	/** Prepared fact: ordinary archive call borrowing the written constructor arguments. */
	public private(set) ?ast_archive_call $archive_factory = null;

	/** CONSTRUCTOR */
	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_type_reference $target, array $arguments /** list<ast_expression> */ = [], ?Named_Arguments $named = null, bool $unpacked = false)
	{
		$this->target = $target;
		parent::__construct($start, $end, $arguments, $named, $unpacked);
	}

	/** METHODS */
	public function constructs_inline_record(): bool
	{
		$type = $this->type_def();
		return $this->archive_factory === null && Resolved_Value::record_layout($type) === $type;
	}

	public function settle_runtime_factory(runtime_function $factory): void
	{
		$this->runtime_factory = $factory;
	}

	public function settle_archive_factory(ast_archive_call $factory): void
	{
		$this->archive_factory = $factory;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->runtime_factory = null;
		$this->archive_factory = null;
	}

	/** @param list<ast_expression> $arguments */
	protected function attach_arguments(array $arguments): void
	{
		$this->attach_children([...$arguments, $this->target]);
	}

}

/** Storage route selected for a record field or method receiver. */
enum record_access
{
	case inline;
	case checked_shared;
	case checked_unique;
	case checked_inline;
	case temporary_shared;
	case scoped_shared;
	case temporary_unique;

	/** Method calls retain a shared receiver across all arguments. A field may borrow it directly. */
	public static function select(ast_expression $receiver, ?type_definition $field = null): self
	{
		if (($payload = Resolved_Value::optional_payload($receiver->member_borrow)) !== null && Resolved_Value::record_layout($payload) === $payload) return self::checked_inline;
		$source = $receiver->receiver_lifetime();
		return match (Resolved_Value::storage_mode($receiver->type_def())) {
			value_storage_mode::inline => self::inline,
			value_storage_mode::unique => $source === receiver_lifetime::slot ? self::checked_unique : self::temporary_unique,
			value_storage_mode::shared => match (true) {
				$field === null => self::temporary_shared,
				$source === receiver_lifetime::slot => self::checked_shared,
				$source === receiver_lifetime::locked,
				$source === receiver_lifetime::returned && ($field->scalar_kind() === value_kind::boolean
					|| $field->signed_word_scalar()) => self::scoped_shared,
				default => self::temporary_shared,
			},
			value_storage_mode::weak => throw new \LogicException('A weak receiver requires an explicit lock'),
		};
	}
}

/** Timing and lifetime of a field destination relative to its RHS. */
enum field_write_selection
{
	case before_rhs;
	case after_rhs;
	case retain_before_rhs;
	case reproject_after_suspend;
}

/** Whole-value field access, e.g. $p->x or p.x. */
class ast_field_expression extends ast_storage_root implements ast_member_site
{
	/** PROPERTIES */
	/** Native owning receiver. */
	public private(set) ast_expression $receiver;
	public private(set) string $field;

	/** PREP FACTS */
	/** Prepared fact: destination for a named dynamic store, cleared on incremental reset. */
	public ?ast_storage_root $key_write_root = null;
	/** Prepared fact: native field copy-out selected by the installed module. */
	public private(set) ?string $collection_output = null;
	/** Prepared fact: provider property read through the ordinary archive role. */
	public private(set) ?ast_archive_call $archive_read = null;
	/** Prepared fact: nominal base used for layout projection. */
	public private(set) ?record_type_definition $field_record = null;
	/** Prepared fact: storage route for the nominal field. */
	public private(set) ?record_access $field_access = null;
	/** Prepared fact: selection policy for an admitted field write. */
	public private(set) ?field_write_selection $write_selection = null;
	/** Prepared fact: the call borrows this whole field under its exact reference contract. */
	public private(set) bool $call_borrow = false;

	/** CONSTRUCTOR */
	public function __construct(ast_expression $receiver, string $field, int $end /** uint32 */)
	{
		parent::__construct($receiver->start, $end);
		$this->receiver = $receiver;
		$this->field = $field;
		$receiver->attach($this, observe: true);
	}

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->read_input($this);
	}

	/** Clear field projection and its use-specific facts before re-preparing the expression. */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->key_write_root = null;
		$this->field_record = null;
		$this->collection_output = null;
		$this->archive_read = null;
		$this->field_access = null;
		$this->write_selection = null;
		$this->call_borrow = false;
	}

	/** A temporary owner keeps its concrete layout. Its prepared access still controls retention. */
	public function ordinary_storage(): bool
	{
		return $this->receiver->ordinary_storage()
			|| (in_array($this->field_access, [record_access::temporary_shared, record_access::scoped_shared, record_access::temporary_unique], true)
				&& !Generic_Capabilities::symbolic($this->receiver->type_def()));
	}

	/** Reading a scalar field through a checked owner cannot retire the owner. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return ($this->field_access === record_access::inline || $this->type_def?->has_scalar_storage_effects())
			&& $this->observe_receiver($proof);
	}

	/** Projecting through ordinary fields does not copy an enclosing record or collection. */
	public function observe_receiver(Storage_Stability $proof): bool
	{
		if ($this->archive_read !== null || $this->collection_output !== null || $this->key_write_root !== null
			|| ($this->field_access !== record_access::inline && $this->field_access !== record_access::checked_shared)) {
			return $proof->effect(storage_effect::unknown);
		}
		return $this->receiver->observe_receiver($proof) && $proof->effect(storage_effect::read);
	}

	/** A scalar field cannot replace a backing collection. Shared writes require a direct owner parameter. */
	public function observe_write(Storage_Stability $proof): bool
	{
		if (!Storage_Stability::plain($this->type_def())) return false;
		if ($this->field_access === record_access::checked_shared) {
			return $this->observe_receiver($proof) && $proof->payload($this->receiver, shared: true);
		}
		$root = $this->record_field_root();
		return $root->field_access === record_access::inline && $proof->payload($root->receiver);
	}

	/** Use the written declaration when available, including generic arguments. */
	public function diagnostic_field(): string
	{
		$type = $this->field_record?->field($this->field)?->type_reference->spelling();
		return $this->field . ($type === null ? '' : ' of type ' . $type);
	}

	/** Anchor an unknown member at its written identifier; synthetic projections retain their source point. */
	public function unknown_field(type_definition $type): diagnostic
	{
		$tokens = $this->lexical_root()->tokens;
		$index = $this->end - 1;
		$written = $tokens->text_at($index) === $this->field;
		return new diagnostic($this->source(), $this->byte_start(), 'Unknown field ' . $type->name . '.' . $this->field,
			$written ? $tokens->tokens[$index]->offset : null, $written ? $this->byte_end() : null);
	}

	public function is_dynamic_key(): bool
	{
		return $this->receiver->type_def() instanceof named_key_access_type;
	}

	public function is_restricted_union_member(): bool
	{
		$receiver = $this->receiver->type_def();
		return Resolved_Value::record_layout($receiver) === $receiver && $receiver->declaration->is_restricted_union;
	}

	/** Inline fields share the lifetime of their receiver up to the nearest owner or runtime getter. */
	public function shares_receiver_storage(): bool
	{
		return $this->archive_read === null && !$this->is_dynamic_key() && $this->member_borrow === null
			&& Resolved_Value::storage_mode($this->member_type()) !== value_storage_mode::shared
			&& !($this->receiver->member_type() instanceof runtime_field_type);
	}

	public function settle_field(type_definition $type, ?string $output = null): void
	{
		$this->collection_output = $output;
		$this->settle_value($type, null);
	}

	public function settle_archive_read(ast_archive_call $call): void
	{
		$this->archive_read = $call;
		$this->settle_field($call->type_def());
	}

	/** Record how this occurrence obtains the base before projecting its field. */
	public function prepare_record_field(record_type_definition $record): void
	{
		$this->field_record = $record;
		$this->field_access = record_access::select($this->receiver, $this->type_def());
	}

	/** Find the field directly on the receiver that supplies this inline path's storage. */
	public function record_field_root(): self
	{
		$field = $this;
		while ($field->field_access === record_access::inline && $field->receiver instanceof self) {
			$field = $field->receiver;
		}
		return $field;
	}

	/** Select the checked inline destination before any assignment conversion. */
	public function writes_inline_element(): bool
	{
		return $this->record_field_root()->receiver->access === expression_access::scoped_element;
	}

	public function select_write_destination(field_write_selection $selection): void
	{
		$this->write_selection = $selection;
	}

	public function prepare_call_borrow(): void
	{
		$this->call_borrow = true;
	}
}

/** A PHP ?-> guards member access and any consecutive checked indices. */
final class ast_nullsafe_member extends ast_expression
{
	use published_inputs;

	/** PROPERTIES */
	public private(set) ast_chain_site $operand;
	/** Prepared enum helper for a guarded case property; null for ordinary member access. */
	public ?dependency_use $enum_property = null;
	public int $conversion /** uint16 */ = value_conversion::identity;

	/** CONSTRUCTOR */
	public function __construct(ast_chain_site $operand,
		/** Non-owning first member of the run owned by $operand. */
		public private(set) ast_member_site $guarded_member)
	{
		parent::__construct($operand->start, $operand->end);
		$this->operand = $operand;
		$operand->attach($this);
	}

	/** METHODS */
	/** The guarded member has a further member or index access. */
	public function has_suffix(): bool
	{
		return $this->operand !== $this->guarded_member;
	}

	public function settle_result(type_definition $type): void
	{
		if ($type->return_behavior() !== return_behavior::no_value) $this->conversion = $type->prepare_conversion($this->operand, conversion_context::typed_destination);
		$this->settle_value($type, null);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->enum_property = null;
		$this->conversion = value_conversion::identity;
	}
}

/** Plain property write to an instance field or type-owned storage, e.g. Point::$count = 3; */
final class ast_field_assignment extends ast_statement
{
	/** PROPERTIES */
	/** Native owning instance selection or qualified static property name. */
	public private(set) ast_storage_root $target;
	/** Native owning assigned expression. */
	public private(set) ast_expression $value;

	/** PREP FACTS */
	/** Prepared fact: first subobject initialization or replacement of a live field. */
	public private(set) ?replacement_mode $replacement = null;
	/** Prepared fact: destination order for writes without a field-expression strategy. */
	public private(set) field_write_selection $write_selection = field_write_selection::after_rhs;
	/** Prepared fact: true only for a proven terminal whole-value transfer. */
	public private(set) bool $transfer = false;
	/** Prepared fact: assignment conversion, cleared before each preparation. */
	public ?int $conversion /** uint16 */ = null;

	/** CONSTRUCTOR */
	public function __construct(ast_storage_root $target, ast_expression $value, int $end /** uint32 */,
		?ast_condition_assignment $expression = null)
	{
		parent::__construct($target->start, $end);
		$this->target = $target;
		$this->value = $value;
		if ($expression !== null) $this->attach($expression, observe: true);
		else $this->attach_children([$target, $value]);
	}

	/** METHODS */
	/** Use the same prepared conversion contract for field, local and indexed assignments. */
	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Unprepared field assignment');
	}

	public function select_replacement(?replacement_mode $mode): void
	{
		$this->replacement = $mode;
	}

	/** Only a settled identity store can acquire a last-use transfer proof. */
	public function select_transfer(): void
	{
		if ($this->transfer || $this->conversion !== value_conversion::identity || $this->replacement === null) {
			throw new \LogicException('Expected a settled identity field assignment without a prior transfer');
		}
		$this->transfer = true;
	}

	/** Retire the transfer proof together with the replacement and conversion it depends on. */
	public function reset_preparation(): void
	{
		$this->transfer = false;
		$this->write_selection = field_write_selection::after_rhs;
		$this->replacement = null;
		$this->conversion = null;
	}

	/** Record destination timing during preparation. */
	public function select_write_destination(field_write_selection $selection): void
	{
		$this->write_selection = $selection;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->target->observe_write($proof) && $proof->value($this->value) && $proof->conversion($this->conversion());
	}
}

/** Observable binding state after a successful transfer. */
enum move_postcondition
{
	case unavailable;
	case empty_owner;
	case closed_cursor;
	case consumed_result;
}

/** Explicit one-operand ownership operation, e.g. lock(weak(makePoint())). */
final class ast_ownership_expression extends ast_expression
{
	/** PROPERTIES */
	public private(set) ?move_postcondition $transfer = null;
	public private(set) ast_expression $operand;
	public private(set) string $operation;

	/** CONSTRUCTOR */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $operand, string $operation)
	{
		parent::__construct($start, $end);
		$this->operand = $operand;
		$this->operation = $operation;
		$operand->attach($this, observe: true);
	}

	/** METHODS */
	/** A checked move from ordinary owned storage needs only the named source's existing place. */
	public function publish_use(operation_requirements $inputs): bool
	{
		if ($this->transfer === move_postcondition::unavailable && $this->operand->ordinary_storage())
			return $inputs->input($this->operand);
		return $inputs->missing_input($this);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->transfer = null;
	}

	/** Prepare the borrowed receiver and publish the allocation requirement to derived factories. */
	public function prepare_constructor_observer(record_type_definition $record): void
	{
		$this->operand->settle_receiver($record);
		$this->settle_value($record->weak, null);
		$record->declaration->observes_constructing_receiver = true;
	}

	public function receiver_lifetime(): receiver_lifetime
	{
		return $this->operation === 'lock' ? receiver_lifetime::locked : parent::receiver_lifetime();
	}

	public function value_delivery(): value_delivery
	{
		return $this->transfer === null ? value_delivery::construct : value_delivery::consume;
	}

	/** Read only the operand's settled handle identity; both directions reuse its canonical payload. */
	public function prepare(?move_postcondition $transfer = null): void
	{
		$type = $this->operand->type_def();
		if ($this->operation === 'move') {
			if ($transfer === null || !$this->operand instanceof ast_name_expression || $this->operand->local_binding() === null)
				throw new diagnostic($this->source(), $this->byte_start(), 'move() requires a writable named owner or movable local');
			Readonly_Access::write($this->operand);
			$this->transfer = $transfer;
			$this->settle_value($type, null);
			return;
		}
		$lock = $this->operation === 'lock';
		if (Resolved_Value::storage_mode($type) !== ($lock ? value_storage_mode::weak : value_storage_mode::shared)) {
			throw new diagnostic($this->source(), $this->byte_start(), $lock ? 'lock() requires weak<T>' : 'weak() requires shared<T>');
		}
		$record = Resolved_Value::payload($type);
		$this->settle_value($lock ? $record->shared : $record->weak, null);
	}

	/** STATIC METHODS */
	/** Only a settled cursor move closes the original frame on transfer.
	 * Null excludes ordinary moves and unprepared ownership expressions. */
	public static function cursor_source(ast_expression $value): ?ast_name_expression
	{
		return $value instanceof self && $value->transfer === move_postcondition::closed_cursor ? $value->operand : null;
	}
}

/** Instance receiver occurrence: a borrowed struct payload or a copied enum value, e.g. $this. */
final class ast_this_expression extends ast_expression
{
	public function receiver_lifetime(): receiver_lifetime
	{
		return receiver_lifetime::slot;
	}

	public function settle_owner(record_type_definition $record): void
	{
		$this->settle_value($record->required, null);
	}

	public function settle_receiver(record_type_definition|enum_type_definition $record): void
	{
		$this->settle_value($record, null);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->interval === storage_interval::invocation && $proof->effect(storage_effect::read);
	}
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->read_input($this);
	}

}

/** Constructor-only base initialization; omitted syntax means default base initialization. */
final class ast_base_initialization extends ast_construction_expression
{
	public private(set) bool $explicit;
	/** Native owning C++ initializer target; PHP/JS select parent implicitly. */
	public private(set) ?ast_type_reference $target;

	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arguments /** list<ast_expression> */,
		bool $explicit, ?ast_type_reference $target = null, ?Named_Arguments $named = null, bool $unpacked = false)
	{
		$this->explicit = $explicit;
		$this->target = $target;
		parent::__construct($start, $end, $arguments, $named, $unpacked);
	}

	/** @param list<ast_expression> $arguments */
	protected function attach_arguments(array $arguments): void
	{
		$this->attach_children([...$arguments, $this->target]);
	}
}

/** First constructor statement retained for collection/preparation, emitted as a base initializer. */
final class ast_base_statement extends ast_statement
{
	public private(set) ast_base_initialization $value;

	public function __construct(ast_base_initialization $value)
	{
		parent::__construct($value->start, $value->end);
		$this->value = $value;
		$value->attach($this, observe: true);
	}
}
