<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native destruction recipe shared by initialized places with the same storage. */
final class native_destructor
{
	public private(set) string $llvm_binding;

	public function __construct(string $llvm_binding)
	{
		$this->llvm_binding = $llvm_binding;
	}
}

/** Published private initialization transport; fixed for a compiler session and shared by literal occurrences. */
final class initialization_transport
{
	public private(set) string $element;
	public private(set) string $input;
	public private(set) string $factory;
	public private(set) int $inline_entries /** uint32 */;

	public function __construct(string $element, string $input, string $factory, int $inline_entries /** uint32 */)
	{
		$this->element = $element;
		$this->input = $input;
		$this->factory = $factory;
		$this->inline_entries = $inline_entries;
	}
}

/** An initialized writable slot of this type can be cleaned by assigning its native default. */
interface default_reset_type
{
}

/** Canonical optional representation supplied by a nominal declaration. */
interface nullable_provider
{
	public function nullable_type(): ?type_definition;
}

/** Presence can be observed directly without converting or copying the stored payload. */
interface presence_test_type
{
	public function lower_cpp_presence(string $value): string;
}

/** Ordinary null comparison is narrower than availability of a native presence test. */
interface ordinary_presence_type extends presence_test_type
{
}

/** Whole-value move assignment preserves source value semantics when a private source dies. */
interface private_value_transfer_type
{
}

/** Generated keyed construction capability; strict key admission reuses the ordinary key contract. */
interface keyed_initializer_type
{
	public function keyed_initialization(): initialization_transport;
	public function prepare_key(ast_expression $key): void;
	public function lower_cpp_key(ast_expression $syntax, string $key): string;
	public function write_type(): type_definition;
}

/** Finite provider qualifications supplement the ordinary copy and lifetime checks. */
final class Collection_Transport
{
	/** Compare canonical identities, never user-defined names or aliases supplied by an application. */
	public static function matches(string $operation, string $role, type_definition ...$types): bool
	{
		$rows = type_registry::COLLECTION_TRANSPORT[$operation][$role] ?? throw new \LogicException('Unknown collection transport');
		foreach ($rows as $row) {
			$names = (array)$row;
			if (count($names) !== count($types)) continue;
			foreach ($names as $i => $name) {
				if (type_registry::resolve($name) !== $types[$i]) continue 2;
			}
			return true;
		}
		return false;
	}
}

/** Associated types of a published collection. A null key denotes dense positions.
 * Resolving arguments alone grants no operations on an archive or source declaration. */
interface standard_collection_arguments
{
	public function collection_family(): string;
	public function collection_element(): type_definition;
	public function collection_key(): ?type_definition;
}

/** Declared applications expose their arguments independently of their selected physical provider. */
interface published_collection_application
{
	public function standard_arguments(): ?standard_collection_arguments;
	public function source_arguments(): ?standard_collection_arguments;
}

/** An empty local literal has the same storage as default construction. */
interface empty_local_collection extends default_construction_provider
{
}

/** Generated concrete collection contract; canonical arguments serve layout planning, recipe data serves private lowering. */
interface application_collection_type
{
	public static function concrete_recipe(): string;
	/** @return type_definition[] Ordered recipe names and retained descriptors for one header-generation pass. */
	public function concrete_types(): array /** array<string,type_definition> */;
	/** @return string[] Transient recipe substitutions, not retained preparation facts. */
	public function recipe_arguments(): array /** array<string,string> */;
	public function cpp_type(): string;
	/** @return string[] */
	public function cpp_headers(): array /** list<string> */;
}

/** Concrete provider whose separate helper can construct a completed aggregate in spare storage. */
interface destination_append_type extends application_collection_type, appendable_collection_type
{
}

/** Dense private storage supports the checked, loop-local self-append cursor. */
interface borrowed_append_cursor_type extends appendable_collection_type
{
}

/** Prepared value operations. Positive native evidence intersects across members,
 * explicit prohibitions accumulate, and missing evidence remains unknown. */
final class Value_Storage
{
	public const int COPY /** uint16 */ = 1;
	public const int MOVE_CONSTRUCT /** uint16 */ = 2;
	public const int MOVE_ASSIGN /** uint16 */ = 4;
	public const int DESTROY /** uint16 */ = 8;
	public const int NATIVE /** uint16 */ = self::COPY | self::MOVE_CONSTRUCT | self::MOVE_ASSIGN | self::DESTROY;
	public const int MOVE_ONLY /** uint16 */ = (self::NATIVE ^ self::COPY) | (self::COPY << 4);
	/** Source construction of a distinct value, independent of replacement or native recipe proof. */
	public const int SOURCE_COPY /** uint16 */ = 8192;
	/** One live value can be represented, initialized and ended under its lifetime contract. */
	public const int STORABLE /** uint16 */ = 16384;
	/** Stronger than a potentially throwing move. A live subobject must keep its address. */
	public const int IN_PLACE_ONLY /** uint16 */ = 32768;
	public const int IMMOVABLE /** uint16 */ = self::IN_PLACE_ONLY | self::DESTROY
		| ((self::COPY | self::MOVE_CONSTRUCT | self::MOVE_ASSIGN) << 4);
	/** Acquire a complete private copy before changing the destination. */
	public const int STAGE /** uint32 */ = 256;
	/** Inactive backing is inert and the live alternative has a complete cleanup plan. */
	public const int INACTIVE /** uint32 */ = 262144;
	/** End the live payload leaving inert, reusable backing. */
	public const int RETIRE /** uint32 */ = 65536;
	/** Transfer into inactive backing without throwing or retaining the source. */
	public const int TRANSFER /** uint32 */ = 131072;
	public const int REPLACEMENT /** uint32 */ = self::STAGE | self::RETIRE | self::TRANSFER;
	public const int CARRIER /** uint32 */ = self::INACTIVE | self::REPLACEMENT;
	/** Optional collection elements require their own published copy and drop transport. */
	public const int OPTIONAL_ELEMENT /** uint32 */ = 524288;

	/** Only an embedded authored destructor needs separate partial-construction guards. */
	public const int AUTHORED_DROP /** uint16 */ = 512;
	public const int NESTED_DROP /** uint16 */ = 4096;
	public const int AUTHORED_DROP_MASK /** uint16 */ = self::AUTHORED_DROP | self::NESTED_DROP;
	public const int MANAGED /** uint16 */ = 1024;
	public const int OWNER /** uint16 */ = 2048;

	public static function can_replace(int $facts /** uint32 */): bool
	{
		return ($facts & self::REPLACEMENT) === self::REPLACEMENT;
	}

	/** Adapt packed facts to the generator's three-state recipe contract. */
	public static function evidence(int $facts /** uint32 */, string $requirement): ?bool
	{
		$bit = match ($requirement) {
			'copy_constructible' => self::COPY,
			'nothrow_move_constructible' => self::MOVE_CONSTRUCT,
			'nothrow_move_assignable' => self::MOVE_ASSIGN,
			'nothrow_destructible' => self::DESTROY,
			default => 0,
		};
		if ($facts & ($bit << 4)) return false;
		return $facts & $bit ? true : null;
	}

	/** Compose source copy permission without turning a source promise into native evidence. */
	public static function member(int $facts /** uint32 */, type_definition $member, bool $instance_field = false): int /** uint32 */
	{
		$operations = $member->storage_facts() & ~self::SOURCE_COPY;
		if ($instance_field && $member->supports_composed_element_field()) {
			$operations |= self::NATIVE;
		}
		if ($member->supports_value_copy()) $operations |= self::SOURCE_COPY;
		return self::compose($facts, $operations);
	}

	/** Merge an already bound member. A handle contributes its own operations without visiting its target. */
	public static function compose(int $facts /** uint32 */, int $member /** uint32 */): int /** uint32 */
	{
		$common = self::STORABLE | self::NATIVE | self::CARRIER | self::OPTIONAL_ELEMENT | self::SOURCE_COPY;
		if ($member & self::AUTHORED_DROP) {
			// Guarded subobject cleanup can retire a fully constructed value. A private
			// copy cannot yet be committed without duplicating authored destruction.
			$member &= ~(self::AUTHORED_DROP | self::STAGE | self::TRANSFER | self::OPTIONAL_ELEMENT);
			$member |= self::NESTED_DROP | self::MANAGED;
		}
		return ($facts & $member & $common) | (($facts | $member) & ~$common);
	}
}

/** Delivery permission precedes private last-use optimization. */
enum value_delivery
{
	case construct;
	case copy;
	case borrow;
	case consume;

	public static function of(ast_expression $source, passing_mode $mode = passing_mode::value): self
	{
		return $mode === passing_mode::value ? $source->value_delivery() : self::borrow;
	}
}

/** Operations derived from every inline member, including bases and case payloads. */
enum member_operation
{
	case move_construct;
	case copy_assign;
	case move_assign;

	public function available(type_definition $type): bool
	{
		return match ($this) {
			self::move_construct => $type->supports_value_move(),
			self::copy_assign => $type->supports_copy_assignment(),
			self::move_assign => $type->supports_move_assignment(),
		};
	}
}

/** How a plain write publishes its prepared value. Deferred locals can already be live on another path. */
enum replacement_mode
{
	case initialize;
	case converted;
	case copy;
	case consume;
	case unchanged;

	/** Check delivery only for an exact source. Other conversions produce a new destination value. */
	public static function prepare(type_definition $type, ast_expression $source, int $conversion /** uint16 */,
		?ast_local_binding $local = null): self
	{
		$type->require_write($source, $conversion === value_conversion::empty_carrier);
		$identity = $conversion === value_conversion::identity && $source->type_def() === $type;
		$delivery = $identity ? value_delivery::of($source) : value_delivery::construct;
		if ($delivery === value_delivery::copy && !$type->supports_copy_assignment())
			throw new diagnostic($source->source(), $source->byte_start(), 'Copy assignment is unavailable for ' . $type->diagnostic_name());
		if ($delivery === value_delivery::consume && !$type->supports_move_assignment())
			throw new diagnostic($source->source(), $source->byte_start(), 'Move assignment is unavailable for ' . $type->diagnostic_name());
		$read = $delivery === value_delivery::consume ? $source->operand : $source;
		if ($identity && $local !== null && $read instanceof ast_name_expression && $read->local_binding() === $local)
			return self::unchanged;
		return match ($delivery) {
			value_delivery::consume => self::consume,
			value_delivery::copy => self::copy,
			default => self::converted,
		};
	}
}

/** A retained collection exposes an independent address once its child contracts are satisfied. */
interface retained_element_provider
{
	public function supports_element_arguments(): bool;
}

/** Native member operations and layout are validated at publication and native compilation. */
interface native_field_value
{
}

/** By-value parameters acquire a native snapshot. Reference parameters borrow the slot. */
interface native_snapshot_value extends native_field_value
{
}

/** Published native module values have a provider-owned delivery recipe. */
interface native_module_value extends native_snapshot_value
{
}

/** An explicit source promise. Native recipes and optimizations require separate evidence. */
trait copyable_value_type
{
	public function supports_value_copy(): bool
	{
		return true;
	}
}

/** Native field bindings prove copy, nonthrowing transfer and destruction. Vacant storage needs no default. */
trait managed_value_storage
{
	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::MANAGED | Value_Storage::NATIVE | Value_Storage::CARRIER;
	}
}

/** A published representation alone makes no native transfer promises. */
trait stored_value_type
{
	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE;
	}
}

/** Native prefix and postfix spellings for a metadata-approved scalar update. */
trait scalar_update_spelling
{
	/** Render only an admitted prefix or postfix operation. */
	public function lower_cpp_update(update_operator $operator, string $target, bool $postfix): string
	{
		if (!$this->supports_update($operator)) throw new \LogicException('Update operation was not approved');
		$spelling = match ($operator) {
			update_operator::increment => '++',
			update_operator::decrement => '--',
		};
		return $postfix ? $target . $spelling : $spelling . $target;
	}
}

/** Scalar collection publication remains independent of native lifecycle evidence. */
trait published_scalar_collection
{
	public function supports_collection_copy(): bool
	{
		return true;
	}
}

/** Native recipe evidence. Member transfer still requires an executable operation. */
trait concrete_value_storage
{
	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::NATIVE | parent::storage_facts();
	}
}

/** Storage-capable element owns canonical outer collections; nested arguments never need per-use identities. */
trait collection_specializations
{
	/** PHP caches canonical outer identities. Native uses weak values because the outer descriptor retains its components. @var type_definition[] */
	private array $collections /** array<string,type_definition> */ = [];

	/** Cache only supported identities on the element generation; no global cache retains retired declarations. */
	public function collection_type(string $family, ?type_definition $key): ?type_definition
	{
		if ($key !== null) return $key->keyed_collection_type($family, $this->default_type());
		$identity = $family;
		if (isset($this->collections[$identity])) return $this->collections[$identity];
		$type = type_registry::application_collection($family, $this->default_type(), $key);
		if ($type !== null) $this->collections[$identity] = $type;
		return $type;
	}

	/** A live optional retains the collection. Keep the reverse observer outside serialized type facts. */
	public function optional_owner_collection(type_definition $element): ?type_definition
	{
		if ((Resolved_Value::storage_mode($element) !== value_storage_mode::shared) || Resolved_Value::allows_absence($element)) return null;
		/** @var \WeakMap<type_definition,\WeakReference<nullable_owner_collection_type>> $optionals */
		static $optionals = new \WeakMap();
		$type = ($optionals[$this] ?? null)?->get();
		if ($type === null) {
			$type = new nullable_owner_collection_type($this);
			$optionals[$this] = \WeakReference::create($type);
		}
		return $type;
	}
}

/** Family entries observe their canonical specializations without retaining them. */
final class hash_family_index
{
	/** @var array<string,\WeakReference<type_definition>> */
	public array $families = [];
}

/** Physical vector families. A dense header does not promise a transferable element slot. */
enum vector_storage_kind: string
{
	case integers = 'vector';
	case strings = 'vector_string';
	case flags = 'vector_bool_t';
	case floating = 'vector_float64';
	case sequence = 'sequence';
	case text_rows = 'vector_vector_string';

	/** Only qualified native wrappers and application sequences expose this header. */
	public static function of(type_definition $type): ?self
	{
		if ($type instanceof buffer_type_definition) return self::sequence;
		if (!$type instanceof vector_type_definition) return null;
		if ($type instanceof application_vector_type) return self::sequence;
		return match (true) {
			$type instanceof type_vector_int64 => self::integers,
			$type instanceof type_vector_string => self::strings,
			$type instanceof type_vector_bool_t => self::flags,
			$type instanceof type_vector_float64 => self::floating,
			$type instanceof type_vector_vector_string => self::text_rows,
			default => null,
		};
	}

	public function scalar_wrapper(): bool
	{
		return $this === self::flags || $this === self::floating;
	}

	/** An embedded native wrapper uses its own C++ copy, assignment and destructor. */
	public function native_slot(): bool
	{
		return $this->slot_header() !== null;
	}

	public function slot_header(): ?string
	{
		return $this->scalar_wrapper() ? 'scpp/vectors.hpp' : ($this === self::text_rows ? 'scpp/regex/capture_types.hpp' : null);
	}

	/** The retained shift must own every required drop, including the vacated tail. */
	public static function removable(type_definition $type): bool
	{
		if ($type instanceof nullable_record_type_definition) $type = $type->resolved_payload();
		return !$type instanceof record_type_definition || $type->declaration->method('__destruct') === null;
	}

	/** Only retained copies can include native text members. Byte replacement requires all words. */
	public static function plain_slot(type_definition $type, bool $allow_text = false): bool
	{
		if (Physical_Storage::normalized_word_slot($type)) return true;
		if (!$type instanceof record_type_definition || $type->base() !== null || $type->declaration->method('__destruct') !== null) return false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			if (!Physical_Storage::normalized_word_slot($member) && !($allow_text && $member->scalar_kind() === value_kind::string)) return false;
		}
		return true;
	}

	/** Live stores accept physical snapshots only when their assignment policy is known. */
	public static function replaceable(type_definition $type): bool
	{
		if ($type instanceof nullable_type_definition) {
			return $type->supports_collection_copy() && (Physical_Storage::normalized_word_slot($type->payload_type) || $type->payload_type->scalar_kind() === value_kind::string);
		}
		return self::transferable($type);
	}

	/** A retained slot accepts the physical snapshot directly or an integral tag widened on delivery. */
	public static function transferable(type_definition $type): bool
	{
		if ($type instanceof enum_type_definition) return $type->storage()->integer_fits_int64();
		if (self::direct_element($type) || self::plain_slot($type, true) || self::of($type) !== null
			|| Resolved_Value::record_owner($type) !== null) return true;
		return $type instanceof nullable_type_definition && $type->supports_collection_copy() && !$type instanceof nullable_record_type_definition;
	}

	/** The descriptor copy must accept both the physical slot and the call representation. */
	public static function direct_element(type_definition $type): bool
	{
		return $type->signed_word_scalar() || $type->scalar_kind() === value_kind::string
			|| in_array(self::of($type), [self::integers, self::strings], true);
	}
}

/** Published native lifetime adapters available for whole-value generic delivery. */
enum generic_collection_layout: string
{
	case compact = 'compact';
	case sequence = 'sequence';
	case vector = 'vector';
	case vector_string = 'vector_string';
	case vector_bool = 'vector_bool_t';
	case hash_int64 = 'hash_int64';
	case hash_string = 'hash_string';
	case hash_string_int64 = 'hash_string_int64';
	case hash_string_string = 'hash_string_string';
	case hash_vector = 'hash_vector';

	/** Resolve only existing private ABI adapters. The sequence provider stores a native int vector here. */
	public static function of(type_definition $type): ?self
	{
		if ($type instanceof buffer_type_definition && Generic_Policy::compact_buffers()) return self::compact;
		if ($type instanceof dense_storage_type) {
			return match (vector_storage_kind::of($type)) {
				vector_storage_kind::integers => self::vector,
				vector_storage_kind::strings => self::vector_string,
				vector_storage_kind::flags => self::vector_bool,
				vector_storage_kind::sequence => $type->element_type->supports_value_copy() ? self::sequence : null,
				default => null,
			};
		}
		if (!$type instanceof native_table_storage_type || !$type->supports_standard_projection()) return null;
		$value = $type->collection_element();
		$key = $type->collection_key();
		if (!$key) return null;
		// The application table has a dedicated vector lifetime. Scalar tables need an exact published wrapper.
		if ($type instanceof application_collection_type && $key->signed_word_scalar()
			&& vector_storage_kind::of($value) === vector_storage_kind::integers) return self::hash_vector;
		if (type_registry::specialize($type->collection_family(), $value, $key) !== $type) return null;
		$word = $key->signed_word_scalar();
		if (!$word && $key->scalar_kind() !== value_kind::string) return null;
		if ($value->signed_word_scalar()) return $word ? self::hash_int64 : self::hash_string;
		if ($value->scalar_kind() === value_kind::string) return $word ? self::hash_string_int64 : self::hash_string_string;
		return null;
	}

	/** Native child slots in source order. The word here is the physical int64 element. @return list<string> */
	public function children(): array
	{
		return match ($this) {
			// Application sequences retain their element operations in the storage header.
			self::sequence, self::compact => [],
			self::vector => ['word'],
			self::vector_string => ['string'],
			self::vector_bool => ['copy_1'],
			self::hash_int64 => ['word', 'word'],
			self::hash_string => ['word', 'string'],
			self::hash_string_int64 => ['string', 'word'],
			self::hash_string_string => ['string', 'string'],
			self::hash_vector => ['vector', 'word'],
		};
	}

	/** Native C++ wrapper, independent of the normalized argument transport. */
	public function cpp(): string
	{
		if ($this === self::sequence) return 'scpp_ir::sequence';
		if ($this === self::hash_vector) return 'scpp_ir::vector_hash';
		return 'scpp::' . ($this === self::vector ? 'vector_int64' : $this->table_policy());
	}

	/** Native table identifiers are independent of wrapper namespaces. */
	public function table_policy(): string
	{
		return match ($this) {
			self::hash_int64 => 'hash_int64_int64',
			self::hash_string => 'hash_int64_string',
			default => $this->value,
		};
	}

	public function stride(): int /** uint32 */
	{
		return match ($this) {
			self::compact => 16,
			self::sequence, self::vector, self::vector_string, self::vector_bool => 24,
			default => 8,
		};
	}

	/** Base symbol for descriptor copy and destruction operations. */
	public function symbol(): string
	{
		return match ($this) {
			self::vector => 'vec',
			self::sequence => 'seq',
			self::hash_string_string, self::hash_string_int64 => 'table_' . $this->value,
			default => $this->value,
		};
	}
}

/** Weak canonical pair index: a surviving key must not retain retired value declarations or hash definitions. */
trait hash_family_cache
{
	/** Native weak key/value links; live AST/type users own specializations. @var \WeakMap<type_definition,hash_family_index>|null */
	private ?\WeakMap $hashes /** weak_key_map<hash_family_index,type_definition> */ = null;

	/** Reuse a live pair without pinning either a retired value generation or its specialization. */
	public function keyed_collection_type(string $family, type_definition $value): ?type_definition
	{
		$type = ($this->hashes[$value]->families[$family] ?? null)?->get();
		if ($type !== null) return $type;
		$type = type_registry::application_collection($family, $value, $this);
		if ($type !== null) {
			$this->hashes ??= new \WeakMap();
			$index = $this->hashes[$value] ??= new hash_family_index();
			$index->families[$family] = \WeakReference::create($type);
		}
		return $type;
	}
}

/** A semantic key policy is independent of native collection publication. */
trait hash_key_policy
{
	use hash_family_cache;

	public function has_hash_policy(): bool
	{
		return true;
	}
}

/** Published key providers may also construct native keyed collections. */
trait hash_key_specializations
{
	use hash_key_policy;

	public function hash_key_supported(): bool
	{
		return true;
	}
}

/** Active integer words share the metadata-selected int64 policy without publishing new native hash pairs. */
trait integer_hash_policy
{
	use hash_key_policy;

	public function lower_cpp_hash_key(string $key): ?string
	{
		return type_registry::integer()->lower_cpp_hash_key($key);
	}

	public function lower_cpp_key_equal(string $left, string $right): ?string
	{
		return type_registry::integer()->lower_cpp_key_equal($left, $right);
	}
}

/** A synchronous value cursor over a borrowed collection. Each successful advance supplies one element. */
interface collection_value_source
{
	public function iteration_value_type(): type_definition;
	/** Null uses the element itself; a constructed output slot exposes the element in its value member. */
	public function iteration_output_type(): ?string;
	/** The named receiver stays alive and stable throughout the cursor's use. */
	public function lower_cpp_value_cursor(string $receiver): string;
}

/** Every value of this provider has the container kind, including empty values. */
interface container_type
{
}

/** Runtime observation is independent of the ABI used to read a tag. */
interface runtime_kind_type
{
	public function possible_kinds(): int /** uint16 */;
}

/** Availability of an operation after source permissions have been checked. */
enum kind_support
{
	case unsupported;
	case guaranteed;
	case runtime_checked;

	/** A successful subexpression may rule out some of its type's possible kinds. */
	public static function expression(ast_expression $value): int /** uint16 */
	{
		return $value->possible_kinds();
	}

	/** Zero denotes a type with no published observation. */
	public static function possible(type_definition $type): int /** uint16 */
	{
		if ($type instanceof runtime_kind_type) return $type->possible_kinds();
		if ($kind = $type->scalar_kind()) return $kind->value;
		return $type instanceof container_type || Type_Resolution::published_collection($type) instanceof container_type
			? value_kind::container->value : 0;
	}

	public static function query(int $possible, int $accepted): self
	{
		if (!($possible & $accepted)) return self::unsupported;
		return ($possible & ~$accepted) ? self::runtime_checked : self::guaranteed;
	}

	/** Rows map each possible left tag to the mask of compatible right tags.
	 * @param array<int,int> $rows */
	public static function pair(int $left, int $right, array $rows): self
	{
		$any = $covered = 0;
		foreach ($rows as $kind => $allowed) {
			if (!($left & $kind)) continue;
			$any |= $allowed & $right;
			if (!($right & ~$allowed)) $covered |= $kind;
		}
		if (!$any) return self::unsupported;
		return $covered === $left ? self::guaranteed : self::runtime_checked;
	}
}

/** Entry traversal supplies the key and value from the same successful advance. */
interface collection_entry_source extends collection_value_source
{
	public function cpp_entry_key_type(): string;
	public function lower_cpp_entry_cursor(string $receiver): string;
}

/** Associated builder for a key-preserving subset. */
interface subset_source extends collection_entry_source
{
	public function subset_result_type(): ?type_definition;
}

/** Resolve a builder after the callback has supplied its result type. */
interface map_source extends collection_entry_source
{
	public function mapped_result_type(type_definition $element): ?type_definition;
}

/** A provider admitted by the general collection_map surface. */
interface collection_map_source extends map_source
{
}

/** A general map source whose mapped output is a dense sequence. */
interface sequence_map_source extends collection_map_source
{
}

/** A general map source preserving a statically typed key domain. */
interface keyed_map_source extends collection_map_source
{
}

/** Map callbacks must produce another value of this source family. */
interface same_family_map_source extends map_source
{
}

/** Construct a fresh result in encounter order. Dense builders may append. */
interface entry_result_builder
{
	public function lower_cpp_empty(): string;
	public function lower_cpp_insert_entry(string $receiver, string $key, string $value): string;
}

/** Append mapped values in encounter order to a dense result. */
trait append_entry_insert
{
	abstract public function lower_cpp_append_value(string $receiver, string $value): string;

	public function lower_cpp_insert_entry(string $receiver, string $key, string $value): string
	{
		return $this->lower_cpp_append_value($receiver, $value);
	}
}

/** Preserve the entry cursor's key with the provider's normal keyed store. */
trait keyed_entry_insert
{
	public function lower_cpp_insert_entry(string $receiver, string $key, string $value): string
	{
		return $this->lower_cpp_write($receiver, $key, $value);
	}
}

/** Empty construction and insertion with the key supplied by the entry cursor. */
interface keyed_result_builder extends entry_result_builder
{
}

/** A filter observes each entry. Preparation separately validates the result builder. */
interface collection_filter_source extends collection_entry_source
{
}

/** Survivors are appended densely in encounter order. */
interface sequence_filter_source extends collection_filter_source
{
}

/** Survivors retain their exact original keys. */
interface keyed_filter_source extends collection_filter_source
{
}

/** A dense sequence can produce sparse subsets through the configured positional result family. */
trait positional_subset
{
	public function subset_result_type(): ?type_definition
	{
		return type_registry::positional_subset($this->iteration_value_type());
	}
}

/** Dense entry cursors expose their original integer position. */
trait positional_entry_key
{
	public function cpp_entry_key_type(): string
	{
		return type_int64::instance()->cpp_type();
	}
}

/** A keyed provider builds subsets with its own empty construction and keyed store. */
trait same_type_subset
{
	public function subset_result_type(): type_definition
	{
		return $this;
	}
}

/** Published value traversal capability; concrete generated types supply key/value identity and native calls. */
interface iterable_type
{
	/** Null uses an existing value; otherwise the generated native slot constructs from a selected element. */
	public function iteration_output_type(): ?string;
	public function iteration_method(): ?ast_function_declaration;
	public function lower_cpp_iteration_storage(bool $keyed): string;
	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string;
	public function iteration_value_type(): type_definition;
	public function iteration_key_type(): ?type_definition;
	/** $key is null for value-only traversal; boxed implementations decode normalized key transport. */
	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string;
}

/** A protected selection can lend its live slot for a synchronous call. */
interface writable_iteration_type
{
}

/** Published traversal that can advance without materializing a value. */
interface key_iterable_type extends iterable_type
{
}

/** Unary observations on a published collection. Native uint8. */
enum collection_cardinality: int
{
	case count = 1;
	case empty = 2;
}

/** A type publishes a result for each cardinality query it admits. */
interface counted_collection_type
{
	public function cardinality_result(collection_cardinality $operation): ?type_definition;
	public function lower_cpp_cardinality(collection_cardinality $operation, string $receiver): string;
}

/** Python membership uses the receiver's containment semantics for a prepared needle. */
interface membership_type
{
	public function membership_error(type_definition $needle): ?string;
}

/** This membership operation compares elements. */
interface element_membership_type extends membership_type
{
	public function membership(type_definition $needle): vector_membership;
}

/** Probe a normalized key without insertion and observe the selected value's presence. */
interface indexed_presence_type
{
	public function supports_indexed_presence(): bool;
	public function lower_cpp_key(ast_expression $syntax, string $key): string;
}

/** An application specialization supplies a native probe for a private overload. */
interface application_indexed_presence_type extends indexed_presence_type, application_collection_type
{
	public function entry_presence_method(): string;
}

/** Published key existence query, independent of payload representation or null state. */
interface key_presence_type
{
	public function presence_function(): runtime_function;
}

/** A provider can snapshot an indexed hit in one non-inserting lookup for a lazy fallback. */
interface coalescing_index_read_type extends index_read_type
{
	public function lower_cpp_coalescing_lookup(ast_expression $key, string $receiver, string $index): string;
}

/** Published copied lookup with an explicit absence carrier; no implicit carrier synthesis. */
interface key_lookup_type
{
	public function lookup_function(): runtime_function;
}

/** A single probe returning a shared owner; absent and present-empty both produce an empty handle. */
interface shared_value_lookup_type
{
	public function shared_lookup_function(): ?runtime_function;
}

/** An owning runtime text builder eligible for a readonly free-function parameter. */
interface text_builder_type extends native_snapshot_value
{
}

/** Opaque resource payload. Boolean sentinels on its carriers are distinct from every payload. */
interface runtime_handle_type
{
}

/** The desktop provider requires owner-thread use and final release. */
interface ui_thread_handle extends runtime_handle_type
{
}

/** A runtime value with published typed fields, such as a JSON parse diagnostic. */
interface runtime_field_type
{
	public function runtime_field(string $name): ?type_definition;
}

/** Read-only runtime fields whose native getters construct the source value on access. */
interface runtime_field_getters extends runtime_field_type
{
}

/** A receiver with a non-addressable indexed value, e.g. text[0]. */

interface index_read_type
{
	public function prepare_index(ast_index_expression $value): void;
	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string;
}

/** A literal string key may be read for interpolation under the ordinary index and formatting rules. */
interface literal_key_interpolation_type extends index_read_type
{
}

/** A checked read returns the same entry type this provider exposes during traversal. */
trait indexed_entry_read
{
	abstract public function prepare_key(ast_expression $key): void;
	abstract public function iteration_value_type(): type_definition;

	public function prepare_index(ast_index_expression $value): void
	{
		$this->prepare_key($value->index);
		$value->settle_element($this->iteration_value_type());
	}
}

/**
 * After operand evaluation, locating an element preserves the receiver and selects the
 * same value or checked failure on an equal snapshot. Materializing the result has
 * the element type's own copy and destruction effects.
 */
interface readonly_index_lookup_type extends index_read_type
{
}

/** An exact named slot can bind to const T& and observe replacement through a separate writer. */
interface readonly_collection_slot
{
}

/** The provider admits Python subscripting and owns key validation, result type and checked lookup. */
interface python_index_read_type extends index_read_type
{
}

/** Hold the selected receiver by value across suspension while computing a Python index. */
interface python_snapshot_index_read_type extends python_index_read_type
{
}

/** An immutable descriptor can reuse this provider's checked read while the owner is stable. */
interface scoped_byte_read_type extends index_read_type
{
	public function is_byte_length(runtime_function $function): bool;
}

/** Indexed collections that can also be initialized with []. */
interface indexed_collection_type extends index_read_type
{
	public function lower_cpp_empty(): string;
}

/** Metadata-approved ordered initialization, using the existing checked element and append contracts. */
interface sequence_initializer_type extends indexed_collection_type
{
	/** Null selects ordered append; a binding selects private bulk transport. */
	public function list_initialization(): ?initialization_transport;
	public function write_type(): type_definition;
}

/** Structural traversal selected by the canonical type and its publication. Native uint8. */
enum encoding_shape: int
{
	case leaf = 0;
	case null_value = 1;
	case signed_integer = 2;
	case unsigned_integer = 3;
	case optional = 4;
	case sequence = 5;
	case mapping = 6;
	case record = 7;
	case owner = 8;
	case result = 9;
}

/** Exact native element access for codec traversal of a prepared ordered sequence. */
interface native_sequence_reader_type extends counted_collection_type
{
	public function collection_element(): type_definition;
	public function lower_cpp_element_read(string $receiver, string $index): string;
}

/** A codec may borrow a slot only while the encoder also guarantees a stable input. */
interface native_sequence_slot_type extends native_sequence_reader_type
{
	public function lower_cpp_element_slot(string $receiver, string $index): string;
}

/** Native sequence destinations additionally support appending decoded elements. */
interface native_sequence_type extends native_sequence_reader_type, appendable_collection_type
{
}

/** Construct this concrete result by repeating one fill value a checked number of times. */
interface filled_collection_type
{
	public function filled_function(): runtime_function;
}

/** Source append on a writable receiver with a published value parameter. */
interface appendable_collection_type
{
	public function write_type(): type_definition;
	public function lower_cpp_append_value(string $receiver, string $value): string;
}

/** Single-level keyed store; the receiver owns key admission and the destination type for its values. */
interface index_write_type
{
	public function prepare_key(ast_expression $key): void;
	public function write_type(): type_definition;
	/** Null permits direct lowering. A staged RHS (including a bare await with no prelude) follows key selection. */
	public function lower_cpp_store(ast_index_assignment $write, string $receiver, string $key, string $value,
		?string $rhs_steps = null): string;
}

/** Inline indexing uses a fixed logical bound and reserves backing bytes even for an empty dimension. */
interface fixed_index_storage_type extends indexed_collection_type, index_write_type
{
	public type_definition $element {
		get;
	}
	public int $extent /** int64 */ {
		get;
	}
	public int $bytes /** uint32 */ {
		get;
	}
}

/** An ordinary indexed store may create a missing entry and structurally change the collection. */
interface inserting_index_store_type extends index_write_type
{
}

/** A prepared key and value can replace an element without repeating conversion. */
interface index_replace_type extends index_write_type
{
	public function lower_cpp_replace(ast_expression $key, string $receiver, string $index, string $value): string;
}

/** Read/modify/write collections replace an approved element value without exposing an element reference. */
interface indexed_mutation_type extends index_read_type, index_replace_type
{
	public function lower_cpp_mutation_read(ast_expression $key, string $receiver, string $index): string;
}

/** Physical indexing is independent of permission to read, insert, or replace a slot. */
enum native_index_layout
{
	case dense;
	case table;

	public static function of(?type_definition $type): ?self
	{
		if (!$type instanceof native_index_storage_type) return null;
		return $type->collection_key() === null ? self::dense : self::table;
	}
}

/** Native checked slots retain separate permissions for insertion and replacement. */
interface native_index_storage_type extends standard_collection_arguments, indexed_mutation_type, readonly_index_lookup_type
{
	/** A standard provider may replace this storage only if it preserves the collection's access policy. */
	public function supports_standard_projection(): bool;
}

/** Native table providers publish an optional normalized word ABI for their key and value. */
interface native_table_storage_type extends native_index_storage_type
{
	public function normalized_word_table(): ?generic_collection_layout;
}

/** Member names use the same normalized keys and slot operations as bracket access. */
interface named_key_access_type extends indexed_mutation_type
{
}

/** A keyed write can descend through an existing slot, rechecking its saved key after user code. */
interface nested_index_storage_type extends indexed_mutation_type
{
	public function lower_cpp_key(ast_expression $syntax, string $key): string;
	public function lower_cpp_slot(string $receiver, string $key): string;
	public function lower_cpp_write(string $receiver, string $key, string $value): string;
}

/** Conditional indexed stores probe the saved key before evaluating a fallback. */
interface conditional_index_store_type extends index_write_type
{
	public function lower_cpp_key(ast_expression $syntax, string $key): string;
	public function lower_cpp_write(string $receiver, string $key, string $value): string;
	public function lower_cpp_entry_presence(string $receiver, string $key): string;
}

/** Collections whose normal read already rejects missing elements reuse that check for mutations. */
trait checked_indexed_mutation
{
	abstract public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string;

	public function lower_cpp_mutation_read(ast_expression $key, string $receiver, string $index): string
	{
		return $this->lower_cpp_index($key, $receiver, $index);
	}
}

/** Vectors, hashes and boxed collections normalize a key and replace through a runtime setter. */
trait collection_keyed_store
{
	abstract public function write_type(): type_definition;
	abstract public function lower_cpp_key(ast_expression $syntax, string $key): string;
	abstract public function lower_cpp_write(string $receiver, string $key, string $value): string;

	public function lower_cpp_replace(ast_expression $key, string $receiver, string $index, string $value): string
	{
		return $this->lower_cpp_write($receiver, $this->lower_cpp_key($key, $index), $value) . ';';
	}

	/** Borrow a local key only when evaluating the other operands cannot invalidate it. */
	public function lower_cpp_store(ast_index_assignment $write, string $receiver, string $key, string $value,
		?string $rhs_steps = null): string
	{
		$value = $this->write_type()->lower_cpp_exact_argument($write->value, $write->conversion(), $value);
		if ($rhs_steps === null && $write->receiver instanceof ast_name_expression
			&& $write->receiver->local_binding() instanceof ast_local_declaration
			&& $write->index instanceof ast_name_expression && $write->index->local_binding() instanceof ast_local_declaration
			&& self::stable_cpp_operand($write->value) && $write->value->type_def() === $this->write_type()
			&& $this->write_type()->copy_has_no_observable_effects()) {
			return $this->lower_cpp_stable_write($receiver, $this->lower_cpp_key($write->index, $key), $value) . ';';
		}
		if ($rhs_steps === null) return $this->lower_cpp_replace($write->index, $receiver, $key, $value);
		return '{ const auto write_key = ' . $this->lower_cpp_key($write->index, $key) . '; ' . $rhs_steps . ' '
			. $this->lower_cpp_write($receiver, 'write_key', $value) . '; }';
	}

	/** Providers with a borrowed-key store override this for plain, independent operands. */
	public function lower_cpp_stable_write(string $receiver, string $key, string $value): string
	{
		return $this->lower_cpp_write($receiver, $key, $value);
	}
}

/** Ordered stores snapshot the normalized key and converted value before invoking the runtime member. */
trait ordered_keyed_store
{
	abstract public function write_type(): type_definition;
	abstract public function lower_cpp_key(ast_expression $syntax, string $key): string;
	abstract public function lower_cpp_write(string $receiver, string $key, string $value): string;

	public function lower_cpp_replace(ast_expression $key, string $receiver, string $index, string $value): string
	{
		return $this->lower_cpp_write($receiver, $this->lower_cpp_key($key, $index), $value) . ';';
	}

	public function lower_cpp_store(ast_index_assignment $write, string $receiver, string $key, string $value, ?string $rhs_steps = null): string
	{
		$value = $this->write_type()->lower_cpp_exact_argument($write->value, $write->conversion(), $value);
		return '{ const auto write_key = ' . $this->lower_cpp_key($write->index, $key) . '; ' . ($rhs_steps === null ? '' : $rhs_steps . ' ') . 'const auto write_value = ' . $value . '; '
			. $this->lower_cpp_write($receiver, 'write_key', 'write_value') . '; }';
	}
}

/** Constant-label contracts shared by selection constructs. The strategy is canonical per type. */
enum constant_dispatch
{
	case integer_switch;
	case enum_switch;
	case byte_equality;

	/** A receiver-dependent name is an expression, even when it resolves to a constant. */
	private static function static_binding(ast_expression $label): ?name_binding
	{
		if ($label instanceof ast_qualified_data || $label instanceof ast_called_type_name) return null;
		return $label instanceof ast_name_expression ? $label->declaration() : null;
	}

	/** Read the prepared integer value of a literal or constant label. */
	public static function integer_label(ast_expression $label): ?int
	{
		if (!($label instanceof ast_integer_expression)) {
			$binding = self::static_binding($label);
			if (!($binding instanceof ast_constant_declaration || $binding instanceof runtime_integer_constant)) return null;
		}
		$value = $label->constant();
		return is_int($value) ? $value : null;
	}

	public static function enum_case_name(ast_expression $label): ?string
	{
		$binding = self::static_binding($label);
		return $binding instanceof ast_enum_case ? $binding->short_name : null;
	}

	public static function string_label_bytes(ast_expression $label): ?string
	{
		$binding = self::static_binding($label);
		$literal = $binding instanceof ast_constant_declaration ? $binding->initializer : $label;
		return $literal instanceof ast_string_expression ? $literal->bytes() : null;
	}
}

/** Storage of an ordinary resolved value, independent of temporary lifetime and native layout. */
enum value_storage_mode: int /** uint8 */
{
	case inline = 0;
	case shared = 1;
	case unique = 2;
	case weak = 3;
}

/** Canonical definitions with an ordinary payload and non-default value modifiers. */
interface modified_value
{
	public function value_modifiers(): int /** uint8 */;
	public function resolved_payload(): type_definition;
}

/** Allocation identity retained by a handle or a narrowed class view. */
interface record_owner_type
{
	public function record_owner(): record_handle_definition;
}

/** Query canonical storage without adding members to every generated type. */
final class Resolved_Value
{
	/** Low two bits encode storage. Bit two permits absence. */
	public const int ABSENT_ALLOWED /** uint8 */ = 4;

	/** Payload identity grants no permission to borrow, extract or dereference. */
	public static function payload(type_definition $type): ?type_definition
	{
		if ($type instanceof modified_value) return $type->resolved_payload();
		return $type->result_protocol() === null ? $type : null;
	}

	public static function storage_mode(type_definition $type): value_storage_mode
	{
		return $type instanceof modified_value ? value_storage_mode::from($type->value_modifiers() & 3) : value_storage_mode::inline;
	}

	public static function allows_absence(type_definition $type): bool
	{
		return $type instanceof modified_value && ($type->value_modifiers() & self::ABSENT_ALLOWED) !== 0;
	}

	public static function is_strong_owner(type_definition $type): bool
	{
		return in_array(self::storage_mode($type), [value_storage_mode::shared, value_storage_mode::unique], true);
	}

	/** Ordinary absence is independent of truth, indexed membership and result success. */
	public static function ordinary_presence(type_definition $type): bool
	{
		return $type instanceof ordinary_presence_type;
	}

	public static function record_owner(type_definition $type): ?record_handle_definition
	{
		return $type instanceof record_owner_type ? $type->record_owner() : null;
	}

	/** A nullable payload is stored inline. Optional shared and weak references use separate owner operations. */
	public static function optional_payload(?type_definition $type): ?type_definition
	{
		return $type !== null && self::allows_absence($type) && self::storage_mode($type) === value_storage_mode::inline
			? self::payload($type) : null;
	}

	public static function implicit_nullable_payload(type_definition $type): ?type_definition
	{
		return $type instanceof nullable_type_definition && $type->implicit_extraction() ? $type->resolved_payload() : null;
	}

	/** Union and intersection views borrow their base. Only the exact stored handle participates in owner joins. */
	public static function owner_mode(?type_definition $type): ?value_storage_mode
	{
		return $type !== null && self::record_owner($type) === $type ? self::storage_mode($type) : null;
	}

	public static function shared_payload(?type_definition $type): ?record_type_definition
	{
		return self::owner_mode($type) === value_storage_mode::shared ? $type->receiver_record() : null;
	}

	/** A required class or interface view excludes nullable handles and borrowed union arms. */
	public static function required_shared_payload(?type_definition $type): ?record_type_definition
	{
		return $type !== null && !self::allows_absence($type) ? self::shared_payload($type) : null;
	}

	/** Static qualification and construction can name a weak payload without borrowing it. */
	public static function record_layout(?type_definition $type): ?record_type_definition
	{
		return $type instanceof record_handle_definition ? $type->resolved_payload() : $type?->receiver_record();
	}

	/** Contextual literals and unresolved declarations can lack a selected type. */
	public static function declared_record(?type_definition $type): ?record_type_definition
	{
		if ($type === null) return null;
		return match (self::storage_mode($type)) {
			value_storage_mode::inline, value_storage_mode::shared => $type->receiver_record(),
			default => null,
		};
	}
}

/** Parenthesized provider spellings can precede a bracket literal. Preparation still checks the operation. */
interface bracket_cast_syntax
{
}

/** A declaration or storage owner can select its own zero-input operation without exposing its layout. */
interface default_construction_provider
{
	public function default_construction(): default_construction;
}

/** Zero-input source operation, independent of physical storage and copy support. */
enum default_construction
{
	case unavailable;
	case deferred;
	case record;
	case empty;
	case elements;
	case collection;
	case absent;
	case scalar;
	case promised;

	/** Select the operation without recursively demanding construction of inactive payloads. */
	public static function of(type_definition $type): self
	{
		return match (true) {
			$type instanceof default_construction_provider => $type->default_construction(),
			$type instanceof text_builder_type => self::empty,
			$type instanceof generic_parameter_type && $type->promises_default() => self::promised,
			in_array($type->scalar_kind(), [value_kind::boolean, value_kind::string, value_kind::null], true),
			type_registry::is_numeric_scalar($type) => self::scalar,
			default => self::unavailable,
		};
	}

	public function available(): bool
	{
		return $this !== self::unavailable && $this !== self::deferred;
	}
}

/** Call completion is independent of the native spelling used for the return slot. */
enum return_behavior
{
	case value;
	case no_value;
	case no_continuation;

	/** A condition-only selection joins truth values independently of the arm storage types. */
	public static function condition_type(): type_definition
	{
		return type_registry::boolean();
	}

	/** The canonical completion of a selection whose alternatives supply only effects. */
	public static function discarded(bool $continues): type_definition
	{
		return $continues ? type_void::instance() : type_never::instance();
	}
}

/** Canonical definitions own the resolved value view. Flow proofs belong to individual reads. */
abstract class type_definition
{
	/** PROPERTIES */
	private ?buffer_type_definition $buffer = null;
	private ?buffer_type_definition $wide_buffer = null;
	/** @var array<int,buffer_type_definition> Signed extent distinguishes the two counter policies. */
	private array $inline_buffers = [];
	public private(set) string $name;

	/** CONSTRUCTOR */
	protected function __construct(string $name)
	{
		$this->name = $name;
	}

	/** METHODS */
	/** Associated operations and the current receiver's access are still checked at use. */
	final public function supports_all(int $flags /** uint32 */, ?flavor $flavor = null): bool
	{
		if ($this instanceof generic_parameter_type) return $this->promises($flags);
		$observations = $flags & ~type_registry::CONSTRAINT_MASK;
		if ($observations && (Generic_Capabilities::observations($this) & $observations) !== $observations) return false;
		$constraints = $flags & type_registry::CONSTRAINT_MASK;
		return !$constraints || Generic_Capabilities::missing($this, Generic_Capabilities::closure($constraints), $flavor) === null;
	}

	/** The child generation owns its canonical buffer application. */
	public function buffer_type(bool $wide = false, int $inline = 0): buffer_type_definition
	{
		if ($inline) return $this->inline_buffers[$wide ? -$inline : $inline] ??= new buffer_type_definition($this, $wide, $inline);
		if ($wide) return $this->wide_buffer ??= new buffer_type_definition($this, true);
		return $this->buffer ??= new buffer_type_definition($this);
	}

	/** A callable component must be expressible in the callback signature without a private frame. */
	public function supports_callback_component(passing_mode $mode): bool
	{
		return true;
	}

	/** A private field adapter may provide native operations beyond standalone storage. */
	public function supports_composed_element_field(): bool
	{
		return false;
	}

	/** Most complete value slots have no additional retirement check. */
	public function require_write(ast_node $site, bool $clear): void
	{
	}

	/** One layer for operator selection after the use has been admitted. */
	public function operand_payload(): type_definition
	{
		return $this;
	}

	/** Ordinary operators use the value itself unless a carrier grants checked access. */
	public function operator_operand(ast_expression $site): type_definition
	{
		return $this;
	}

	/** Compound and update participation is narrower than read access. */
	public function update_operand(flavor $flavor, bool $direct = true): ?type_definition
	{
		return $this;
	}

	/** A declared call result may expose a receiver view specific to this occurrence. */
	public function call_result_type(ast_expression $site): type_definition
	{
		return $this;
	}

	public function return_behavior(): return_behavior
	{
		return return_behavior::value;
	}

	/** Whole result protocol, including both sentinel variants. */
	public function result_protocol(): ?result_type_definition
	{
		return null;
	}

	/** Record whose instance fields and methods this receiver exposes directly. */
	public function receiver_record(): ?record_type_definition
	{
		return null;
	}

	/** Null when this type has no structural inspection contract. */
	public function structural_encoding(): ?encoding_shape
	{
		return null;
	}

	/** Published Decoder operation for a scalar leaf. */
	public function structural_reader(): ?string
	{
		return null;
	}

	/** Canonical types match by identity. Callable contracts also compare their signature components. */
	public function matches(type_definition $other): bool
	{
		return $this === $other;
	}

	/** Source-facing spelling for diagnostics. */
	public function diagnostic_name(): string
	{
		return $this->name;
	}

	/** Stable identity for concrete recipes, including resolved specialization arguments. */
	public function concrete_identity(): string
	{
		return $this::class . ':' . $this->name;
	}

	/** A by-value parameter must own its storage until its coroutine frame releases it. */
	public function supports_async_parameter(): bool
	{
		return $this instanceof application_collection_type || type_registry::async_value($this);
	}

	/** Cooperative frames qualify incoming values independently of task result delivery. */
	public function supports_cooperative_parameter(): bool
	{
		if (!$this->supports_async_parameter()) return false;
		$payload = Resolved_Value::optional_payload($this);
		return $payload !== null ? Collection_Transport::matches('cooperative', 'parameter_nullable', $payload)
			: Collection_Transport::matches('cooperative', 'parameter_scalars', $this);
	}

	/** Cache a binding only for an eligible canonical runtime value requested by a producer. */
	public function async_task(): ?async_task_binding
	{
		static $bindings = [];
		if (isset($bindings[$this::class])) return $bindings[$this::class];
		if (!type_registry::async_value($this)) return null;
		$delivery = async_task_binding::cooperative_words() ? (type_registry::COOPERATIVE_DELIVERY[$this::class] ?? null) : null;
		if (!type_registry::HAS_ASYNC_FRAMES && ($delivery === null)) return null;
		return $bindings[$this::class] = new async_task_binding(cooperative_split_scalar: $delivery === 'split_scalar');
	}

	/** Exact label domain for a single constant selection. */
	public function dispatch_label_type(): type_definition
	{
		return $this;
	}

	public function constant_dispatch(): ?constant_dispatch
	{
		return null;
	}

	/** Semantic policy availability is independent of a native collection recipe. */
	public function has_hash_policy(): bool
	{
		return false;
	}

	public function hash_key_supported(): bool
	{
		return false;
	}

	public function lower_cpp_hash_key(string $key): ?string
	{
		return null;
	}

	public function lower_cpp_key_equal(string $left, string $right): ?string
	{
		return null;
	}

	public function keyed_collection_type(string $family, type_definition $value): ?type_definition
	{
		return null;
	}

	/** Null leaves a concrete lifecycle requirement unproven; native recipe assertions remain mandatory. */
	final public function concrete_storage_support(string $requirement): ?bool
	{
		return Value_Storage::evidence($this->storage_facts(), $requirement);
	}

	/** Physical eligibility alone never grants a destination or authorizes copying. */
	public function supports_storage(): bool
	{
		return (bool)($this->storage_facts() & Value_Storage::STORABLE);
	}

	/** A program-lifetime slot still requires a valid initializer and declaration permission. */
	final public function permits_program_storage(bool $static): bool
	{
		return ($this->supports_global_storage() || ($static && $this->supports_static_property())) && $this->supports_storage();
	}

	/** Published ordinary scalars own their lifecycle independently of collection recipes. */
	public function storage_facts(): int /** uint32 */
	{
		$kind = $this->scalar_kind();
		if ($kind === null) return 0;
		if ($kind === value_kind::null) return Value_Storage::STORABLE;
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::CARRIER | Value_Storage::OPTIONAL_ELEMENT | ($kind === value_kind::string ? Value_Storage::MANAGED : 0);
	}

	/** Local by-value copy alone does not require the generic value transport. */
	public function supports_generic_binding(): bool
	{
		return true;
	}

	/** Concrete providers require published copy evidence unless a layout supplies its own proof. */
	public function supports_collection_copy(): bool
	{
		return $this->scalar_kind() === null && $this->concrete_storage_support('copy_constructible') === true;
	}

	/** Source permission is independent of native nothrow evidence and copy permission. */
	public function supports_value_move(): bool
	{
		if (!$this->supports_storage() || ($this->storage_facts() & Value_Storage::IN_PLACE_ONLY)) return false;
		return $this->scalar_kind() !== null || $this instanceof native_snapshot_value
			|| $this instanceof private_value_transfer_type
			|| $this->concrete_storage_support('nothrow_move_constructible') === true;
	}

	/** Existing storage can accept a staged copy unless its lifetime is fixed in place. */
	public function supports_copy_assignment(): bool
	{
		return $this->supports_value_copy() && !($this->storage_facts() & Value_Storage::IN_PLACE_ONLY);
	}

	/** A consumed input may be published by a legal copy or a proven native transfer. */
	public function supports_move_assignment(): bool
	{
		return $this->supports_copy_assignment() || $this->concrete_storage_support('nothrow_move_assignable') === true;
	}

	/** Check source value copying independently of concrete collection recipe requirements. */
	public function supports_value_copy(): bool
	{
		return $this->scalar_kind() !== null;
	}

	/** Source storage identity; class declarations override this with their required shared value. */
	public function default_type(): type_definition
	{
		return $this;
	}

	/** Types without an approved concrete storage contract do not synthesize outer collections. */
	public function collection_type(string $family, ?type_definition $key): ?type_definition
	{
		return null;
	}

	/** Generated native member signature on this canonical type, independent of concrete publication location. */
	public function runtime_method(string $name): ?published_runtime_call
	{
		return $name === Stringable_Contract::METHOD ? $this->native_string_formatter() : null;
	}

	/** Published native formatter for the common to_string capability. */
	public function native_string_formatter(bool $fallback = false): ?runtime_function
	{
		return null;
	}

	/** Optional settled traversal capability; ordinary types are not iterable. */
	public function iteration(): ?iterable_type
	{
		return $this instanceof iterable_type ? $this : null;
	}

	public function iteration_output_type(): ?string
	{
		return null;
	}

	/** Definitions are canonical shared identities, not copyable per-expression records. */
	final protected function __clone(): void
	{
	}

	/** Current support for using this type as an inferred local declaration type. */
	public function supports_inferred_local(): bool
	{
		return false;
	}

	/** A branch result needs a joinable value. Local-only storage owners opt out. */
	public function supports_selection_result(): bool
	{
		return $this->supports_inferred_local();
	}

	/** Current support for global storage; independent of local/constant declarations. */
	public function supports_global_storage(): bool
	{
		return false;
	}

	/** Declaration eligibility for scalar instance fields, supplied by generated type definitions. */
	public function supports_instance_field(): bool
	{
		return false;
	}

	/** Built-in admission as the declared type of an enum case payload. */
	public function supports_enum_payload(): bool
	{
		return false;
	}

	/** Static storage admission is independent from instance initialization. */
	public function supports_static_property(): bool
	{
		return $this->supports_instance_field();
	}

	/** The PHP spelling with an omitted or explicit null initializer denotes the same empty slot. */
	public function null_static_syntax(): bool
	{
		return false;
	}

	/** Omission needs both static lifetime permission and a zero-input operation. */
	public function supports_default_static_property(): bool
	{
		return $this->supports_static_property() && default_construction::of($this)->available();
	}

	/** Whether scalar condition lowering is published for this type. */
	public function supports_scalar_condition(): bool
	{
		return false;
	}

	/** Null for types without a statically known scalar kind. */
	public function scalar_kind(): ?value_kind
	{
		return null;
	}

	/** Scalar copy, update and retirement cannot re-enter application code. */
	public function has_scalar_storage_effects(): bool
	{
		return in_array($this->scalar_kind(), [value_kind::integer, value_kind::floating, value_kind::boolean, value_kind::string], true);
	}

	/** Integer value bits excluding the sign bit. Null means this type has no integer representation. */
	public function integer_value_bits(): ?int /** ?uint8 */
	{
		return null;
	}

	/** A complete signed word can travel without promotion, narrowing or tag conversion. */
	final public function signed_word_scalar(): bool
	{
		return $this->scalar_kind() === value_kind::integer && $this->integer_is_signed()
			&& $this->integer_value_bits() === 63 && type_registry::is_numeric_scalar($this);
	}

	/** Whether the entire integer domain fits a signed int64. */
	public function integer_fits_int64(): bool
	{
		$bits = $this->integer_value_bits();
		return $bits !== null && $bits <= 63;
	}

	/** Signedness of an integer representation. */
	public function integer_is_signed(): bool
	{
		return false;
	}

	/** The published direct writer transport for this flavor, when available. */
	public function text_output(flavor $flavor): ?text_output_transport
	{
		return null;
	}

	/** @return string[] Public headers for the approved output strategy. */
	public function output_headers(): array /** list<string> */
	{
		return [];
	}

	/** Consume an approved operand; null spelling denotes a string literal handled without storage. */
	public function lower_cpp_output(ast_expression $value, ?string $operand): string
	{
		throw new \LogicException('Output was not approved');
	}

	public function accepts_name(string $name): bool
	{
		return $name === $this->name;
	}

	/** Unsupported literal kinds fail during preparation; successful overrides attach facts to the AST. */
	public function prepare_literal(ast_expression $syntax): void
	{
		throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported literal for type: ' . $this->name);
	}

	/** A same-type promise observes the whole value, independently of copy permission. */
	public function supports_identity(flavor $flavor): bool
	{
		return $this->calculation(binary_operator::identical, $this, $flavor)?->scalar_kind() === value_kind::boolean;
	}

	/** Resolve eager payload calculations without synthetic syntax or per-expression allocation.
	 * A writable destination has its own promotion domain and must authorize the final store. */
	final public function calculation(binary_operator $operator, type_definition $right, flavor $flavor, bool $compound = false,
		?type_definition &$execution = null, ?int &$left_conversion = null, ?int &$right_conversion = null, ?int &$write_back = null): ?type_definition
	{
		return Semantic_Operations::calculation($this, $operator, $right, $flavor, $compound,
			$execution, $left_conversion, $right_conversion, $write_back);
	}

	/** Attach ordinary binary facts through generated type admission. */
	public function prepare_binary(ast_binary_expression $value): void
	{
		$result = $this->calculation($value->operator, $value->right->value_type(), $value->source()->flavor, false, $execution, $lc, $rc);
		if ($value->left->value_type() !== $this || $result === null) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported binary operands or operator');
		}
		$value->settle_binary($result, $execution, $lc, $rc);
	}

	/** Generated flavor restrictions apply only when an operation has flavor-specific spelling. */
	public function binary_syntax_allowed(binary_operator $operator, flavor $flavor): bool
	{
		return true;
	}

	/** Generated operator admission without requiring synthetic syntax; null means the pair is unsupported. */
	public function binary_result(binary_operator $operator, type_definition $right): ?type_definition
	{
		return null;
	}

	/** Execution strategy for an already admitted plain arithmetic operation. */
	public function numeric_execution_strategy(binary_operator $operator): ?numeric_execution
	{
		return null;
	}

	/** Use an unsigned-byte comparison with a signed result for the admitted operation. */
	public function uses_byte_comparison(binary_operator $operator): bool
	{
		return false;
	}

	/** Use the owned-text append operation for the admitted operator. */
	public function uses_string_append(binary_operator $operator): bool
	{
		return false;
	}

	/** Checked byte replacement transport for an already admitted indexed store. */
	public function byte_replace_access(): ?byte_index_access
	{
		return null;
	}

	/** Reuse calculation discovery with the independently authorized write-back. */
	public function prepare_compound(ast_assignment_statement $value, type_definition $right): void
	{
		if ($this->calculation($value->operator, $right, $value->source()->flavor, true, $execution, $lc, $rc, $back) === null) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported compound operands or write-back type');
		}
		$value->settle_compound($execution, $lc, $rc, $back);
	}

	/** Generated carriers grant a plain-payload or throwing fallback. */
	public function supports_coalescing(): bool
	{
		return false;
	}

	/** Dynamic destinations prepare both operands together and check their tags at runtime. */
	public function requires_intact_compound_operands(): bool
	{
		return false;
	}

	/** Compound writes may remain unavailable even when ordinary arithmetic is supported. */
	public function supports_compound(binary_operator $operator): bool
	{
		return false;
	}

	public function lower_cpp_binary(binary_operator $operator, string $left, string $right, type_definition $right_type, bool $typed_initializer = false): string
	{
		throw new \LogicException('Binary lowering unavailable for type: ' . $this->name);
	}

	/** Compound execution consumes settled conversions; a type can also select a flavor-specific binding. */
	public function lower_prepared_compound(ast_assignment_statement $site, string $left, string $right): string
	{
		return $this->lower_cpp_binary($site->operator, $left, $right, $site->value->value_type());
	}

	/** Consume the original prepared operand types when selecting the native binding. */
	public function lower_prepared_binary(ast_binary_expression $expr, string $left, string $right, bool $typed_initializer = false,
		bool $bare_comparison = false): string
	{
		return $this->lower_cpp_binary($expr->operator, $left, $right, $expr->right->value_type(), $typed_initializer);
	}

	/** Observe presence in operand order, including effects from a null-typed expression. */
	protected function lower_null_presence_comparison(ast_binary_expression $expr, string $presence, string $null_value): string
	{
		$null_first = $expr->left->type_def()->scalar_kind() === value_kind::null;
		$null = $null_first ? $expr->left : $expr->right;
		$test = ($expr->operator === binary_operator::equal || $expr->operator === binary_operator::identical ? '!' : '') . $presence;
		if ($null instanceof ast_keyword_expression) return '(' . $test . ')';
		return $null_first ? '((void)(' . $null_value . '), ' . $test . ')'
			: '([&]() { const bool present_result = ' . $test . '; (void)(' . $null_value . '); return present_result; }())';
	}

	/** A known exact native result when emitted as an argument. Null leaves normalization to the consumer. */
	public function cpp_exact_binary_result(binary_operator $operator): ?type_definition
	{
		return null;
	}

	/** @return string[] Public includes needed by an approved binary operation. */
	public function binary_headers(binary_operator $operator): array /** list<string> */
	{
		return [];
	}

	/** Mutation through a reference changes its referent, not the stored binding. */
	public function mutates_referenced_value(): bool
	{
		return false;
	}

	/** Positive proof that copying and destroying an independent element has no observable effect. */
	public function copy_has_no_observable_effects(): bool
	{
		return false;
	}

	/** Only private backing-storage allocation failure may be lost by skipping this value copy. */
	public function private_copy_allocation_only(): bool
	{
		return false;
	}

	/** Backend property: copying a plain value cannot call user code, allocate or throw. */
	public function cpp_trivial_value(): bool
	{
		return false;
	}

	/** Published prefix operations can change the result domain. */
	public function unary_result(unary_operator $operator): ?type_definition
	{
		return null;
	}

	final public function prepare_unary(ast_unary_expression $value): void
	{
		$result = $this->unary_result($value->operator);
		if ($value->operand->value_type() !== $this || $result === null) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported unary operand or operator');
		}
		$value->settle_unary($result);
	}

	/** Conditions are a separate semantic boundary from typed boolean conversion. */
	public function prepare_condition(ast_expression $value): void
	{
		if (!$this->supports_scalar_condition()) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported condition type: ' . $this->name);
		}
		if ($value->value_type() !== $this) throw new \LogicException('Condition type does not match its prepared operand');
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		throw new \LogicException('Condition lowering is unavailable for type: ' . $this->name);
	}

	/** @return string[] Public includes needed by this type's condition operation. */
	public function condition_headers(): array /** list<string> */
	{
		return [];
	}

	/** Generated capability for discarded-value updates; unsupported types reject by default. */
	public function supports_update(update_operator $operator): bool
	{
		return false;
	}

	public function lower_cpp_update(update_operator $operator, string $target, bool $postfix): string
	{
		throw new \LogicException('Update lowering unavailable for type: ' . $this->name);
	}

	/** Native representation of an already resolved language type. */
	abstract public function cpp_type(): string;

	/** Lower only settled literals; a missing implementation is an internal error, not source admission. */
	public function lower_cpp_literal(ast_expression $syntax): string
	{
		throw new \LogicException('Literal lowering is unavailable for type: ' . $this->name);
	}

	/** Generated destinations override this for explicit boolean casts. */
	public function explicit_boolean_conversion(): ?int /** ?uint16 */
	{
		return $this === type_bool::instance() ? value_conversion::identity : null;
	}

	/** Initialize owned storage from a binding using its published copy contract or its source conversion rules. */
	final public function prepare_local_initializer(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$result = $value->type_def()->result_protocol();
		if ($context === conversion_context::typed_destination && ($optional = Resolved_Value::optional_payload($result?->payload_type)) !== null
			&& ($this === $result->payload_type || ($value->source()->flavor === flavor::php && $result->has_error_alternative()
				&& type_registry::is_integer_word($this) && $this === $optional))) {
			$value->project_result_payload();
			return $this->prepare_conversion($value, $context);
		}
		if ($result?->consumes_payload()
			&& ($value instanceof ast_name_expression || $this !== $result)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Use take to consume a move-only result');
		}
		if ($result !== null && $context === conversion_context::typed_destination && $result->payload_type === $this) {
			$result->require_extraction($value, $context);
			return value_conversion::EXTRACT | value_conversion::identity;
		}
		return $this->prepare_declaration_conversion($value, $context);
	}

	/** A written declaration can request the destination's published text parser. */
	final public function prepare_declaration_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($context === conversion_context::typed_destination && ($value->value_type()->scalar_kind() === value_kind::string)
			&& $this->from_string_policy($value->source()->flavor, conversion_context::written_declaration) !== null) {
			$context = conversion_context::written_declaration;
		}
		return $this->prepare_conversion($value, $context);
	}

	/** An opaque result must explicitly grant an identity extraction into its private destination. */
	protected function accepts_result_extraction(type_definition $source, conversion_context $context): bool
	{
		return false;
	}

	/** A destination may transport a wrapper intact instead of extracting its payload first. */
	protected function prepare_carrier_input(type_definition $source, ast_expression $value): ?int /** ?uint16 */
	{
		return null;
	}

	/** Scalar payloads have to be admitted separately after a checked projection. */
	protected function boxes_scalar(type_definition $source): bool
	{
		return false;
	}

	/** Null denotes an ordinary source. Only checked boxed sources can supply an unboxing operation. */
	protected function prepare_unboxing(type_definition $target, ast_expression $value, conversion_context $context,
		int $transport /** uint16 */): ?int /** ?uint16 */
	{
		return null;
	}

	/** Select scalar work once, with carrier transport encoded independently in the prepared integer. */
	final public function prepare_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($source->result_protocol() !== null && $context !== conversion_context::explicit_cast
			&& ($source !== $this || $context === conversion_context::value_argument || $context === conversion_context::assignment)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Extract the result payload with take or an explicit cast');
		}
		if ($context === conversion_context::value_argument) {
			if ($value->source()->flavor === flavor::php && $source !== $this
				&& ($this->result_protocol() !== null || Resolved_Value::optional_payload($this) !== null)) {
				$payload = Resolved_Value::optional_payload($this);
				if ($payload === null || ($source->operand_payload() !== $source && $source->operand_payload() !== $payload)) {
					throw new diagnostic($value->source(), $value->byte_start(),
						'Cannot pass ' . $source->name . ' to a parameter of type ' . $this->name);
				}
				$argument = $source->prepare_unboxing($this, $value, $context, 0);
				if ($argument !== null) return $argument;
			}
			// Scalar conversion, checked extraction and wrapping reuse the typed-destination plan.
			$context = conversion_context::typed_destination;
		}
		if ($source !== $this && ($success = $this->result_protocol()?->success_payload($source)) !== null) {
			if ($this->result_protocol()->consumes_payload() && $value instanceof ast_name_expression && $source === $success) {
				throw new diagnostic($value->source(), $value->byte_start(), 'Move a named owner into the result with move()');
			}
			return value_conversion::RESULT_SUCCESS | $success->prepare_conversion($value, $context);
		}
		$transport = 0;
		if ($source instanceof carrier_type_definition) {
			if ($source->payload_type === $this && $this->accepts_result_extraction($source, $context)) {
				$source->require_extraction($value, $context);
				return value_conversion::EXTRACT | value_conversion::identity;
			}
			if ($source === $this) return $this->prepare_identity($value);
			$input = $this->prepare_carrier_input($source, $value);
			if ($input !== null) return $input;
			$source->require_extraction($value, $context);
			$transport = value_conversion::EXTRACT;
			if ($source->result_protocol()?->success_payload() === $this) return $transport | value_conversion::identity;
			if (($context === conversion_context::explicit_cast) && $source->result_protocol()?->has_error_alternative()
				&& ($source->payload_type->scalar_kind() === value_kind::string)
				&& $this->from_string_policy($value->source()->flavor, $context) !== null) {
				$source = $source->operand_payload();
			} elseif ($value->source()->flavor === flavor::php && $context !== conversion_context::inference) {
				$source = carrier_operand_payload($source)
					?? throw new diagnostic($value->source(), $value->byte_start(), 'Carrier does not participate in payload conversion');
				if ($source === $this) return $transport | value_conversion::identity;
				if ($this->boxes_scalar($source)) return $transport | value_conversion::box_scalar;
			}
		}
		if (($source->scalar_kind() === value_kind::string)
			&& ($policy = $this->from_string_policy($value->source()->flavor, $context)) !== null) {
			return match ($policy) {
				from_string_policy::signed_int64_decimal => self::prepare_signed_decimal_text($value, $transport),
			};
		}
		// PHP applies the conversion to the active payload. Other flavors first consult the source.
		$wrap = $this->result_protocol() !== null || Resolved_Value::optional_payload($this) !== null;
		if ($wrap && $value->source()->flavor === flavor::php) return $this->prepare_construction($value, $context);
		if ($source !== $this) {
			$unbox = $source->prepare_unboxing($this, $value, $context, $transport);
			if ($unbox !== null) return $unbox;
		}
		if ($wrap) return $this->prepare_construction($value, $context);
		if ($source !== $this && ($source->result_protocol()?->payload_type === $this || Resolved_Value::optional_payload($source) === $this)) return value_conversion::identity | value_conversion::EXTRACT;
		$conversion = Semantic_Operations::conversion($this, $value, $context, $source);
		return $conversion | $transport;
	}

	/** Return the selected literal check when this destination publishes a text parser. */
	protected function from_string_policy(flavor $flavor, conversion_context $context): ?from_string_policy
	{
		return null;
	}

	/** Lower a prepared operand for an overload requiring this exact native representation. */
	public function lower_cpp_exact_argument(ast_expression $syntax, int $conversion /** uint16 */, string $operand): string
	{
		return $this->lower_cpp_conversion($conversion, $operand, $syntax);
	}

	/** A concrete adapter request for an already-prepared conversion; ordinary conversions need none. */
	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		return null;
	}

	/** Consume transport flags and the already-approved scalar operation; never re-decide admission. */
	final public function lower_cpp_conversion(int $conversion /** uint16 */, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		$source = $source_type ?? $syntax?->type_def();
		$request = $this->cpp_conversion_adapter($conversion, $source);
		if ($request !== null) {
			throw new \LogicException('Concrete conversion requires private adapter lowering');
		}
		if (($conversion & value_conversion::EXTRACT) !== 0) {
			if (!($source instanceof carrier_type_definition)) {
				throw new \LogicException('Checked extraction requires its source carrier type');
			}
			$value = $source->lower_cpp_extract($value);
			$source = $source->payload_type;
			$conversion &= ~value_conversion::EXTRACT;
			if (($conversion & value_conversion::OPERATION_MASK) !== value_conversion::box_scalar) $syntax = null;
		}
		if ($conversion === value_conversion::decimal_literal) {
			$integer = (int)constant_dispatch::string_label_bytes($syntax);
			return $integer === \PHP_INT_MIN ? '(-9223372036854775807LL - 1LL)' : $integer . 'LL';
		}
		if ($conversion === value_conversion::box_nullable && $this instanceof boxed_type_definition
			&& $source instanceof carrier_type_definition && $syntax !== null) {
			$present = $source->lower_cpp_presence('slot');
			$boxed = $this->box_cpp($syntax, $source->lower_cpp_borrow('slot'));
			return '([](const auto& slot) { return ' . $present . ' ? ' . $boxed . ' : ' . $this->cpp_type() . '{}; }(' . $value . '))';
		}
		if ($conversion === value_conversion::box_scalar && $this instanceof boxed_type_definition && $syntax !== null) {
			return $this->box_cpp($syntax, $value);
		}
		if ($source instanceof boxed_type_definition && in_array($conversion,
			[value_conversion::unbox_explicit, value_conversion::unbox_typed, value_conversion::unbox_assignment], true)) {
			$context = match ($conversion) {
				value_conversion::unbox_typed => 'typed_destination',
				value_conversion::unbox_explicit => 'explicit_cast',
				value_conversion::unbox_assignment => 'assignment',
			};
			return 'scpp::boxed_' . $source->name . '_' . $context . '_' . $this->name . '(' . $value . ')';
		}
		if ($this instanceof carrier_type_definition) {
			if ($conversion === value_conversion::forwarded_error) {
				if ($source instanceof shared_record_type_definition) {
					throw new \LogicException('Forwarded record error requires private adapter lowering');
				}
				return $this->cpp_type() . '{' . $value . '}';
			}
			if ($conversion === value_conversion::sentinel_carrier) {
				if (!($source instanceof carrier_sentinel_type_definition)) {
					throw new \LogicException('Sentinel conversion requires its source identity');
				}
				return $this->cpp_type() . '::' . $this->sentinel_factory($source->state) . '()';
			}
			if ($conversion === value_conversion::empty_carrier) {
				return '((void)(' . $value . '), ' . $this->cpp_type() . '{})';
			}
			if (($conversion & value_conversion::WRAP) !== 0) {
				$value = $this->payload_type->lower_cpp_conversion($conversion & value_conversion::OPERATION_MASK, $value, $syntax, $source);
				return $this->cpp_type() . '{static_cast<' . $this->payload_type->cpp_type() . '>(' . $value . ')}';
			}
		}
		return $this->lower_scalar_conversion($conversion & value_conversion::OPERATION_MASK, $value, $syntax, $source);
	}

	/** Evaluate a conversion with its prepared source type. Empty carriers and unavailable facts have no scalar payload. */
	final public function evaluate_constant(int $conversion /** uint16 */, ast_expression $source): int|float|bool|null|constant_evaluation /** int64|float64|bool|null|constant_evaluation */
	{
		if ($conversion === value_conversion::decimal_literal) return (int)constant_dispatch::string_label_bytes($source);
		if ($this instanceof generic_parameter_type || !$source->constant_known() || $conversion === value_conversion::stringable_text
			|| ($this instanceof boxed_type_definition) || ($conversion >= value_conversion::unbox_explicit && $conversion <= value_conversion::unbox_assignment)
			|| ($this instanceof carrier_type_definition) || (($conversion & value_conversion::EXTRACT) !== 0)) {
			return constant_evaluation::unavailable;
		}
		return $this->convert_scalar_constant($conversion, $source);
	}

	/** @return string[] Includes for the prepared payload conversion and destination carrier. */
	final public function conversion_headers(int $conversion /** uint16 */): array /** list<string> */
	{
		if ($this instanceof carrier_type_definition) {
			return ($conversion & value_conversion::WRAP) !== 0
				? array_merge($this->cpp_headers(), $this->payload_type->scalar_conversion_headers($conversion & value_conversion::OPERATION_MASK))
				: $this->cpp_headers();
		}
		return $this->scalar_conversion_headers($conversion & value_conversion::OPERATION_MASK);
	}

	/** Direct protocol forwarding is distinct from reading an ordinary named value. */
	final public function prepare_identity(ast_expression $value): int /** uint16 */
	{
		if ($value instanceof ast_name_expression && $value->parent instanceof ast_return_statement
			&& $value->local_binding() instanceof ast_local_declaration && $this->result_protocol() !== null) return value_conversion::identity;
		if (value_delivery::of($value) === value_delivery::copy) $this->require_value_copy($value);
		return value_conversion::identity;
	}

	final public function require_value_copy(ast_node $value): void
	{
		if (!$this->supports_value_copy()) {
			throw new diagnostic($value->source(), $value->byte_start(), $this->result_protocol() !== null
				? 'Cannot copy a whole result. Extract the payload or forward the result'
				: 'Copying an existing value requires Copyable: ' . $this->diagnostic_name());
		}
	}

	/** Same-type initialization needs no work; other rules are generated on the destination definition. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($value->value_type() === $this) {
			return $this->prepare_identity($value);
		}
		throw new diagnostic($value->source(), $value->byte_start(),
			'Unsupported ' . (in_array($context, [conversion_context::explicit_cast, conversion_context::typed_destination], true) ? 'explicit' : 'implicit') . ' conversion from '
			. $value->value_type()->diagnostic_name() . ' to ' . $this->diagnostic_name());
	}

	public function lower_scalar_conversion(int $conversion /** uint16 */, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		return $conversion === value_conversion::identity ? $value
			: throw new \LogicException('Conversion does not belong to this destination type');
	}

	/** Convert only an already-checked constant; null also carries an unknown payload beside its known flag. */
	public function convert_scalar_constant(int $conversion /** uint16 */, ast_expression $source): int|float|bool|null|constant_evaluation /** int64|float64|bool|null|constant_evaluation */
	{
		return $conversion === value_conversion::identity ? $source->constant()
			: throw new \LogicException('Constant conversion does not belong to this destination type');
	}

	/** @return string[] Public runtime includes required by storage of this type. */
	public function cpp_headers(): array /** list<string> */
	{
		return [];
	}

	/** @return string[] Public runtime includes required by the selected conversion only. */
	public function scalar_conversion_headers(int $conversion /** uint16 */): array /** list<string> */
	{
		return [];
	}

	/** STATIC METHODS */
	/** A literal or a plain storage read cannot modify a sibling's borrowed value. */
	protected static function stable_cpp_operand(ast_expression $operand): bool
	{
		return ($operand instanceof ast_name_expression && $operand->local_binding() !== null)
			|| $operand instanceof ast_integer_expression || $operand instanceof ast_float_expression
			|| $operand instanceof ast_string_expression || $operand instanceof ast_keyword_expression;
	}

	protected static function checked_integer_operand(?ast_expression $syntax, string $value, string $parameter): string
	{
		if ($syntax instanceof ast_call_expression && $syntax->cardinality === null
			&& $syntax->type_def()->cpp_type() === $parameter) {
			return $value;
		}
		return 'static_cast<' . $parameter . '>(' . $value . ')';
	}

	/** Validate and fold known text with the PHP parser's signed decimal and range rules. */
	private static function prepare_signed_decimal_text(ast_expression $value, int $transport /** uint16 */): int /** uint16 */
	{
		$bytes = constant_dispatch::string_label_bytes($value);
		if ($bytes === null) return $transport | value_conversion::decimal_text;
		if (!preg_match('/\A[+-]?[0-9]+\z/', $bytes)) throw new diagnostic($value->source(), $value->byte_start(), 'Invalid decimal integer text');
		$digits = ltrim($bytes, '+-0');
		$limit = $bytes[0] === '-' ? '9223372036854775808' : '9223372036854775807';
		if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Decimal text is outside int64 range');
		}
		return value_conversion::decimal_literal;
	}
}

/** Nominal source bases and the built-in exception root share one inheritance link. */
abstract class inheritable_type_definition extends type_definition
{
	abstract public function exception_descendant(): bool;
}
