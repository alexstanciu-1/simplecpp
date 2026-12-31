<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Published hash<V,K> identity; e.g. hash<int,string>. Empty construction, keyed writes and value-copy reads are supported. */
abstract class hash_type_definition extends type_definition implements indexed_collection_type, native_index_storage_type, counted_collection_type,
	membership_type, retained_element_provider, default_construction_provider
{
	use indexed_entry_read;
	use checked_indexed_mutation;
	use collection_specializations;

	/** PROPERTIES */
	/** Retains the canonical value of this collection generation. */
	public private(set) type_definition $value_type;
	/** Retains the canonical key of this collection generation. */
	public private(set) type_definition $key_type;

	/** CONSTRUCTOR */
	protected function __construct(string $name, type_definition $value, type_definition $key)
	{
		parent::__construct($name);
		$this->value_type = $value;
		$this->key_type = $key;
	}

	/** METHODS */
	public function default_construction(): default_construction
	{
		return default_construction::collection;
	}

	public function supports_standard_projection(): bool
	{
		return true;
	}

	public function collection_family(): string
	{
		return 'hash';
	}

	public function collection_element(): type_definition
	{
		return $this->value_type;
	}

	public function collection_key(): ?type_definition
	{
		return $this->key_type;
	}

	public function supports_element_arguments(): bool
	{
		return Generic_Capabilities::supports_element($this->value_type) && $this->key_type->has_hash_policy()
			&& Generic_Capabilities::supports_element($this->key_type);
	}

	/** The existing integer tables normalize small values, except for the separately published byte table. */
	public function normalized_word_table(): ?generic_collection_layout
	{
		$value = $this->value_type;
		if ($value === type_uint8::instance() && $this->key_type === type_int64::instance()) return null;
		if ($value->scalar_kind() !== value_kind::boolean && !$value->integer_fits_int64()
			&& !($value instanceof enum_type_definition && $value->storage()->integer_fits_int64())) return null;
		return match ($this->key_type) {
			type_int64::instance() => generic_collection_layout::hash_int64,
			type_string::instance() => generic_collection_layout::hash_string,
			default => null,
		};
	}

	public function supports_value_copy(): bool
	{
		return $this->key_type->supports_value_copy() && $this->value_type->supports_value_copy();
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::MANAGED;
	}

	public function structural_encoding(): ?encoding_shape
	{
		return in_array($this->key_type->scalar_kind(), [value_kind::integer, value_kind::string], true) ? encoding_shape::mapping : null;
	}

	abstract public function presence_function(): runtime_function;

	/** Published native probes distinguish key membership from a present stored value. */
	public function indexed_presence_header(): ?string
	{
		return null;
	}

	public function membership_error(type_definition $needle): ?string
	{
		if ($needle !== $this->key_type) {
			return 'Membership requires key type ' . $this->key_type->name;
		}
		return null;
	}
}

/** Live-only view. The concrete hash recipe still stores ordinary weak handles. */
final class weak_hash_type extends hash_type_definition implements application_collection_type,
	key_presence_type, readonly_collection_slot, key_iterable_type, container_type, keyed_initializer_type, default_reset_type
{
	use collection_keyed_store;

	/** PROPERTIES */
	private hash_type_definition $storage;
	/** @var array<string,runtime_function|null> */
	private array $methods /** array<string,runtime_function|null> */ = [];

	/** CONSTRUCTOR */
	public function __construct(record_type_definition $record, type_definition $key)
	{
		parent::__construct('weak_hash<' . $record->name . ',' . $key->name . '>', $record->weak, $key);
		$this->storage = $key->keyed_collection_type('hash', $record->weak);
	}

	/** METHODS */
	/** The standard table cannot reproduce the live-only weak lookup and pruning policy. */
	public function supports_standard_projection(): bool
	{
		return false;
	}

	/** @return array<string,type_definition> */
	public function concrete_types(): array /** array<string,type_definition> */
	{
		return $this->storage->concrete_types();
	}

	/** @return array<string,string> */
	public function recipe_arguments(): array /** array<string,string> */
	{
		return ['enable_weak_cache' => '1', 'weak_owner' => $this->iteration_value_type()->cpp_type()]
			+ $this->storage->recipe_arguments();
	}

	public function cpp_type(): string
	{
		return 'cache_' . $this->storage->cpp_type();
	}

	/** @return list<string> */
	public function cpp_headers(): array /** list<string> */
	{
		return [...$this->storage->cpp_headers(), 'scpp/detail/weak_identity_table.hpp'];
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function structural_encoding(): ?encoding_shape
	{
		return null;
	}

	public function lower_cpp_empty(): string
	{
		return $this->cpp_type() . '{}';
	}

	public function keyed_initialization(): initialization_transport
	{
		$name = $this->cpp_type();
		return new initialization_transport($name . '::keyed_entry', $name . '::keyed_input', $name . '::from_owned_entries', 0);
	}

	public function write_type(): type_definition
	{
		return $this->value_type;
	}

	public function prepare_key(ast_expression $key): void
	{
		$this->storage->prepare_key($key);
	}

	public function lower_cpp_key(ast_expression $syntax, string $key): string
	{
		return $this->storage->lower_cpp_key($syntax, $key);
	}

	public function lower_cpp_write(string $receiver, string $key, string $value): string
	{
		return $this->storage->lower_cpp_write($receiver, $key, $value);
	}

	public function prepare_index(ast_index_expression $value): void
	{
		throw new diagnostic($value->source(), $value->byte_start(), 'Use lock(key) to read a weak_hash');
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		throw new \LogicException('Unprepared weak_hash read');
	}

	public function presence_function(): runtime_function
	{
		return $this->runtime_method('hash_contains');
	}

	/** Presence observes liveness. Lock and sweep can erase a slot and require writable storage. */
	public function runtime_method(string $name): ?runtime_function
	{
		$header = $this->cpp_headers()[0];
		return $this->methods[$name] ??= match ($name) {
			'hash_contains', 'has' => new runtime_function($name, [$this, $this->key_type], type_bool::instance(),
				'live_has', $header, const_reference_mask: 3, receiver_method: true, retains_receiver: false, php_exact_inputs: 2),
			'lock' => new runtime_function($name, [$this, $this->key_type], $this->value_type->payload->shared,
				'lock_entry', $header, reference_mask: 1, const_reference_mask: 2, receiver_method: true, retains_receiver: false),
			'prune_expired' => new runtime_function($name, [$this], type_int64::instance(),
				$name, $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
			default => null,
		};
	}

	public function cardinality_result(collection_cardinality $operation): type_definition
	{
		return $this->storage->cardinality_result($operation);
	}

	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string
	{
		$count = '(' . $receiver . ').live_count()';
		return $operation === collection_cardinality::count ? $count : '(' . $count . ' == 0)';
	}

	public function iteration_value_type(): type_definition
	{
		return $this->value_type->payload->required;
	}

	public function iteration_key_type(): ?type_definition
	{
		return $this->key_type;
	}

	public function iteration_output_type(): ?string
	{
		return null;
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return null;
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return $this->storage->lower_cpp_iteration_storage($keyed);
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return $this->storage->lower_cpp_iteration_initialize($receiver, $prefix);
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		return "($receiver).live_next({$prefix}iteration_position, {$prefix}iteration_limit, $value, "
			. ($key === null ? 'nullptr' : '&' . $key) . ')';
	}

	/** STATIC METHODS */
	/** A weak value observes the default record owner and needs an independent key policy. */
	public static function specialize(type_definition $element, ?type_definition $key): ?self
	{
		if (!$key?->hash_key_supported()) return null;
		$record = Resolved_Value::declared_record($element);
		return $record !== null && $record->default_type() === $element ? new self($record, $key) : null;
	}

	public static function concrete_recipe(): string
	{
		return 'collections/hash';
	}
}

/** Bind storage independently of the observer identity. Only retained values need a handle. */
enum weak_value_binding
{
	case word;
	case owner;
	case text;
	case product;

	/** A shared structure may use the same nominal handle for both views. Check its presence contract. */
	public static function required_identity(?type_definition $type): bool
	{
		return $type !== null && !Resolved_Value::allows_absence($type) && Resolved_Value::shared_payload($type)?->required === $type;
	}

	/** Select a transport from the value's copy, default and physical storage evidence. */
	public static function resolve(type_definition $value): ?self
	{
		if (self::required_identity($value)) return self::owner;
		// Forward fields are checked by the enclosing layout before publication.
		if ($value instanceof record_type_definition && !$value->layout_ready()) return self::product;
		if (!default_construction::of($value)->available() || !Generic_Capabilities::supports_element($value)) return null;
		$physical = Physical_Storage::describe($value, physical_position::value);
		return match ($physical?->representation) {
			physical_representation::scalar => $value->scalar_kind() === value_kind::boolean
				|| ($physical->encoding?->signed && $physical->encoding->bits === 64) ? self::word : null,
			physical_representation::opaque => $value->scalar_kind() === value_kind::string ? self::text : null,
			physical_representation::product => Element_Provider::writable_product($value)
				&& !$value->has_deferred_fields() && !$value->constructor()?->parameters
				&& !$value->constructor()?->is_private && !$value->constructor()?->is_protected ? self::product : null,
			default => null,
		};
	}

	/** Defer a product until its enclosing declaration has settled the member layout. */
	public static function prepare(type_definition $element, ?type_definition $key, ast_type_reference $child,
		?ast_type_reference $second, ?dependency_watcher $watcher): void
	{
		if (!self::required_identity($key)) {
			$site = $second ?? $child;
			throw new diagnostic($site->source(), $site->byte_start(), 'Weak-key map requires a non-null shared class or interface key');
		}
		if (!$element instanceof record_type_definition) return;
		if ($watcher instanceof record_type_definition && !$element->layout_ready()) {
			$watcher->defer_argument(new pending_generic_argument($element, $element, $child,
				Generic_Capabilities::ELEMENT | Generic_Capabilities::DEFAULT_INIT, $child->source()->flavor, weak_value: true));
		} else self::require_product($element, $child);
	}

	public static function require_product(record_type_definition $value, ast_type_reference $site): void
	{
		Generic_Capabilities::require_argument($value, $site, Generic_Capabilities::ELEMENT | Generic_Capabilities::DEFAULT_INIT,
			'Weak-key value', $site->source()->flavor);
		if (!$value->layout_ready() || self::resolve($value) !== self::product) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Weak-key value requires a copyable inline product with a supported default: ' . $value->name);
		}
	}

	public function wrapped(): bool
	{
		return $this === self::text || $this === self::product;
	}
}

/** Weak identity providers bind the observed key and the delivered snapshot separately. */
interface weak_identity_provider extends iterable_type, empty_local_collection
{
	public function value_binding(): weak_value_binding;
	public function runtime_method(string $name): ?runtime_function;
}

/** Stored observers share allocation identity across adjusted interface views. */
final class weak_key_map_type extends type_definition implements application_collection_type, weak_identity_provider
{
	use stored_value_type;

	/** PROPERTIES */
	/** @var array<string,runtime_function|null> */
	private array $methods /** array<string,runtime_function|null> */ = [];

	/** CONSTRUCTOR */
	public function __construct(private shared_record_type_definition $key, private type_definition $value, private weak_value_binding $binding)
	{
		parent::__construct('weak_key_map<' . $value->name . ',' . $key->name . '>');
	}

	/** METHODS */
	public function value_binding(): weak_value_binding
	{
		return $this->binding;
	}

	public function default_construction(): default_construction
	{
		return default_construction::empty;
	}

	public function cpp_type(): string
	{
		return Cpp_Identifier::collection_name('weak_key_map', $this->value) . '_by_' . Cpp_Identifier::qualified_path($this->key->name);
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['scpp/core/scalars.hpp', 'memory', 'vector', 'scpp/detail/weak_identity_table.hpp'];
	}

	/** @return type_definition[] */
	public function concrete_types(): array /** array<string,type_definition> */
	{
		return ['key' => $this->key, 'observer' => $this->key->payload->weak, 'value' => $this->value];
	}

	/** @return string[] */
	public function recipe_arguments(): array /** array<string,string> */
	{
		return [];
	}

	public function iteration_value_type(): type_definition
	{
		return $this->value;
	}

	public function iteration_key_type(): ?type_definition
	{
		return $this->key;
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return null;
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return $this->cpp_type() . '::cursor iteration_cursor{};';
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return $prefix . 'iteration_cursor = (' . $receiver . ').begin_live();';
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		return "($receiver).next({$prefix}iteration_cursor, $value, " . ($key === null ? 'nullptr' : '&' . $key) . ')';
	}

	/** Cache weak map method signatures with the key, value and receiver contracts of this instance. */
	public function runtime_method(string $name): ?runtime_function
	{
		$header = 'scpp/core/scalars.hpp';
		return $this->methods[$name] ??= match ($name) {
			'get' => new runtime_function($name, [$this, $this->key], $this->binding === weak_value_binding::owner
				? Resolved_Value::shared_payload($this->value)->shared : $this->value, $name, $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
			'put' => new runtime_function($name, [$this, $this->key, $this->value], type_void::instance(), $name, $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
			'has', 'remove' => new runtime_function($name, [$this, $this->key], type_bool::instance(), $name, $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
			'prune_expired' => new runtime_function($name, [$this], type_int64::instance(), $name, $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
			default => null,
		};
	}

	/** STATIC METHODS */
	/** Require a live identity key and a separately qualified value transport. */
	public static function specialize(type_definition $element, ?type_definition $key): ?self
	{
		if (!weak_value_binding::required_identity($key)) return null;
		$binding = weak_value_binding::resolve($element);
		return $binding === null ? null : new self($key, $element, $binding);
	}

	public static function concrete_recipe(): string
	{
		return 'collections/weak_key_map';
	}
}
