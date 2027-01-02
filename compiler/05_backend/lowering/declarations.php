<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/stored_value.php';

/**
 * A target layout observation over a lowered record declaration.
 * Stage 3: resolve field observations against the applied layout without evaluating a receiver.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS)]
#[MigrationPending('M02')]
final class lowered_layout_query implements lowered_operation
{
	/** PROPERTIES */
	public private(set) layout_query $query;
	public private(set) lowered_layout $layout;
	public private(set) ?string $field;
	public private(set) scalar_place $result;

	/** CONSTRUCTOR */
	public function __construct(layout_query $query, lowered_layout $layout, ?string $field, scalar_place $result)
	{
		$this->query = $query;
		$this->layout = $layout;
		$this->field = $field;
		$this->result = $result;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * One authored destructor in the construction order of an aggregate.
 * Stage 3: preserve subobject paths and destructor order when composing aggregate cleanup.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final readonly class lowered_subobject_drop
{
	/** @param list<string> $path */
	public function __construct(public array $path, public string $record, public string $layout)
	{
	}
}

/**
 * Concrete field types in storage order. Names are retained for symbolic projections.
 * Stage 3: reuse settled layouts when binding concrete and descriptor storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M02')]
final class lowered_layout
{
	/** CONSTANTS */
	/** Outside the source identifier alphabet; keeps a field named base independent. */
	public const string BASE = '@base';
	public const string COMPLETE = '@complete_';
	public const string UNION_ACTIVE = '@union_active';
	/** Private record_field discriminator shared with buffer_record.hpp. */
	public const int DIRECT_FIELD /** uint8 */ = 0;
	public const int TAGGED_FIELD /** uint8 */ = 1;
	public const int SPARSE_FIELD /** uint8 */ = 2;
	public const array DIRECT_WORDS = ['i64', 'u64', 'f64', ...self::NARROW_WORDS];
	public const array NARROW_WORDS = ['i8', 'u8', 'i16', 'u16', 'i32', 'u32'];
	/** Checked results whose successful payload is passed through a storage address. */
	public const array INDIRECT_PAYLOADS = ['result_string' => 'string', 'result_mixed' => 'mixed', 'result_dynamic' => 'dynamic'];
	/** Packed payloads use the same checked conversion and word load as their scalar type. */
	public const array NARROW_NULLABLE_PAYLOADS = [
		'ir_nullable_i8' => type_int8::class, 'ir_nullable_u8' => type_uint8::class,
		'ir_nullable_i16' => type_int16::class, 'ir_nullable_u16' => type_uint16::class,
		'ir_nullable_i32' => type_int32::class, 'ir_nullable_u32' => type_uint32::class,
	];

	/** Word conversion for each physical split layout, including both sentinel protocols. */
	public const array SPLIT_PAYLOADS = [
		...self::NARROW_NULLABLE_PAYLOADS,
		'ir_nullable_int64' => type_int64::class, 'ir_nullable_bool_t' => type_bool::class, 'ir_nullable_float64' => type_float64::class,
		'ir_false_bool' => type_bool::class, 'ir_bool_sentinel_bool' => type_bool::class,
		'ir_false_int64' => type_int64::class, 'ir_bool_sentinel_int64' => type_int64::class,
		'ir_false_float64' => type_float64::class, 'ir_bool_sentinel_float64' => type_float64::class,
		'ir_false_int32' => type_int32::class,
		'ir_false_uint8' => type_uint8::class, 'ir_false_uint32' => type_uint32::class,
	];

	/** Native vector fields with nonthrowing move replacement in both emitters. */
	public const array VECTOR_MEMBERS = ['vector', 'vector_string', 'vector_bool_t'];
	public const array OPTIONAL_COLLECTION_WORDS = ['optional_sequence' => 4, 'optional_owner_hash' => 2];
	public const array NATIVE_FIELDS = type_registry::MODULE_VALUE_HEADERS + type_registry::BUILDER_HEADERS + self::NATIVE_POINTER_FIELDS;
	public const array NATIVE_POINTER_FIELDS = type_registry::RESOURCE_HANDLE_HEADERS + type_registry::OPTIONAL_COLLECTION_HEADERS + [
		'json_document' => 'scpp/json/document.hpp',
		'json_node' => 'scpp/json/document.hpp',
		'exception' => 'scpp/exception.hpp',
		'result_bool_t' => 'scpp/carriers.hpp',
		'result_float64' => 'scpp/carriers.hpp',
		'result_or_false_float64' => 'scpp/carriers.hpp',
		'result_or_false_string' => 'scpp/carriers.hpp',
	];
	public const array APPLICATION_HASH_MEMBERS = ['hash_owner', 'hash_vector', 'hash_nested_string', 'hash_nested_integer', 'hash_callable', 'hash_identity_owner', 'hash_integer_owner', 'hash_string_vector', 'hash_string_vector_string', 'hash_string_integer_table_map', 'hash_string_text_table', 'hash_optional_text', 'hash_integer_optional_text', 'hash_integer_optional_vector', 'hash_string_optional_vector', 'hash_optional_word', 'hash_string_optional_word', 'hash_optional_text_table', 'hash_string_observer_table', 'hash_string_integer_owner_table', 'hash_integer_observer_table', 'hash_integer_grouped_owner_table', 'hash_integer_name_owner_table', 'hash_integer_flag_table', 'weak_identity_flags', 'weak_identity_owners', 'hash_string_owner_table', 'hash_string_vector_table', 'hash_integer_sequence', 'hash_string_sequence', 'hash_weak_string', 'hash_weak_integer', 'hash_live_weak_string', 'hash_live_weak_integer', 'hash_weak_owner', 'hash_live_weak_owner'];
	public const array HASH_MEMBERS = ['hash_int64', 'hash_string', 'hash_byte', 'hash_string_int64', 'hash_string_string', 'hash_record', 'hash_record_string'];

	/** PROPERTIES */
	public private(set) string $name;
	/** @var array<string,string> */
	public private(set) array $fields;
	/** @var array<string,scalar_signature> */
	public private(set) array $slots;
	/** @var array<string,string|compact_buffer> */
	public private(set) array $sequence_elements;
	public private(set) bool $managed_value;
	/** @var list<lowered_subobject_drop> */
	public private(set) array $subobject_drops;
	/** @var array<string,array<string,string>> */
	public private(set) array $completed_members;
	public private(set) bool $owned_base;
	public private(set) bool $owned_member;
	public private(set) ?lowered_stored_value $stored_value;
	public private(set) int $union_words /** uint32 */;
	public private(set) ?string $optional_payload;
	public private(set) bool $has_optional_fields;
	/** @var array<string,int> */
	public private(set) array $indices;
	/** @var array<string,lowered_record_table> */
	public private(set) array $record_tables;
	/** @var array<string,string> Heap subobject field to its construction-completion slot. */
	public private(set) array $owned_subobjects;
	/** Lexical member guards must interleave native and authored cleanup. */
	public private(set) bool $ordered_inline_cleanup;
	/** @var array<string,array{string,int,int}>|null Physical slot, mode and extent, only for published ranges. */
	public private(set) ?array $range_fields = null;
	/** Shared ownership of settled evidence for a concrete range. Synthetic and unbound layouts have no source product. */
	public private(set) ?physical_type_description $physical = null;

	/** CONSTRUCTOR */
	/**
	 * @param array<string,string> $fields @param array<string,scalar_signature> $slots
	 * @param array<string,string|compact_buffer> $sequence_elements @param list<lowered_subobject_drop> $subobject_drops
	 * @param array<string,array<string,string>> $completed_members
	 * @param array<string,lowered_record_table> $record_tables Storage contracts keyed by lowered table type.
	 * @param array<string,string> $owned_subobjects Tracked heap subobjects and their completion slots.
	 * @param ?string $optional_payload Source record identity for presence-guarded destruction.
	 * @param array<string,list<int>> $active_cases Tags by physical field, ordered by payload position.
	 * @param bool $has_optional_fields Whether nested field cleanup uses a presence guard.
	 * @param ?string $reserved_owner Target catalog key for a reserved collection layout.
	 * @param bool $nullable_reserved_element Consumer-side Element descriptor for a qualified nullable collection owner.
	 * @param bool $nullable_inline_element Consumer-side Element descriptor for an inline record with guarded fields.
	 * @param ?string $checked_result_service Capability for an aggregate using exact-root error ownership.
	 * @param array<string,true> $root_exception_fields Exact-root owner members in ordinary source records.
	 * @param ?string $aggregate_transport_service Capability for the prepared aggregate transfer.
	 * @param ?string $sentinel_result_service Capability for an aggregate using an ordinary alternative word.
	 * @param ?lowered_slot_layout $scalar_union_slot Prepared whole-slot geometry for the qualified scalar overlay.
	 * @param ?lowered_slot_layout $cooperative_record_slot Whole-slot geometry of a qualified direct inline task value.
	 * @param array<string,string> $element_captures Owned tail fields mapped to their descriptor slots.
	 * @param ?int $tagged_text_empty_case The inactive tag of the prepared single text slot.
	 */
	public function __construct(string $name, array $fields, array $slots = [], array $sequence_elements = [],
		bool $managed_value = false, array $subobject_drops = [], array $completed_members = [], bool $owned_base = false,
		bool $owned_member = false, ?lowered_stored_value $stored_value = null, array $record_tables = [], array $owned_subobjects = [],
		int $union_words /** uint32 */ = 0, ?string $optional_payload = null, bool $has_optional_fields = false, bool $ordered_inline_cleanup = false,
		public private(set) bool $composed_range = false, public private(set) ?string $range_source = null,
		public private(set) array $active_cases = [], public private(set) ?library_value $provider = null,
		public private(set) ?string $reserved_owner = null, public private(set) bool $nullable_reserved_element = false,
		public private(set) bool $nullable_inline_element = false, public private(set) ?string $checked_result_service = null,
		public private(set) array $root_exception_fields = [], public private(set) ?string $aggregate_transport_service = null,
		public private(set) ?string $sentinel_result_service = null, public private(set) ?lowered_slot_layout $scalar_union_slot = null,
		public private(set) ?lowered_slot_layout $cooperative_record_slot = null,
		public private(set) ?int $tagged_text_empty_case /** int64 */ = null, public private(set) array $element_captures = [])
	{
		if ($provider) {
			$physical = $fields;
			foreach ($sequence_elements as $field => $owner) {
				if (!$owner instanceof compact_buffer || $owner->sparse) throw new \LogicException('Expected compact storage');
				$physical[$field] = $owner->element;
			}
			if ($physical !== $provider->fields() || $slots || $subobject_drops) throw new \LogicException("Incompatible provider layout for $name");
		}
		$this->name = $name;
		$this->fields = $fields;
		$this->slots = $slots;
		$this->sequence_elements = $sequence_elements;
		$this->managed_value = $managed_value;
		$this->subobject_drops = $subobject_drops;
		$this->completed_members = $completed_members;
		$this->owned_base = $owned_base;
		$this->owned_member = $owned_member;
		$this->stored_value = $stored_value;
		$this->union_words = $union_words;
		$this->optional_payload = $optional_payload;
		$this->has_optional_fields = $has_optional_fields;
		$this->indices = $union_words === 0 ? array_flip(array_keys($fields))
			: [self::UNION_ACTIVE => 0] + array_fill_keys(array_keys($fields), 1);
		$this->record_tables = $record_tables;
		$this->owned_subobjects = $owned_subobjects;
		$this->ordered_inline_cleanup = $ordered_inline_cleanup;
	}

	/** METHODS */
	public function nullable_element(): bool
	{
		return $this->nullable_reserved_element || $this->nullable_inline_element;
	}

	/** Share one settled product with embedded records, including payloads behind a presence word.
	 * @param array<string,lowered_layout> $layouts
	 */
	private function select_product(physical_type_description $description, array $layouts): void
	{
		if ($this->physical !== null || $this->provider !== null) return;
		$this->physical = $description;
		foreach ($description->composition?->children ?? [] as $field => $child) {
			if ($child->composition === null) continue;
			$kind = $this->fields[$field] ?? null;
			if (isset($layouts[$kind])) $layouts[$kind]->select_product($child, $layouts);
		}
	}

	/** Publish the transitive lifetime data only for records used as physical elements.
	 * @param array<string,lowered_layout> $layouts
	 */
	public function require_range(array $layouts, bool $projected = false,
		record_type_definition|nullable_record_type_definition|null $type = null): void
	{
		if ($type !== null && $this->physical === null && $this->provider === null && Generic_Policy::compact_buffers()) {
			$record = $type instanceof nullable_record_type_definition ? $type->payload_type : $type;
			if ($record->layout_ready() && $record->supports_inline_layout()) {
				$description = Physical_Storage::describe($type, physical_position::value);
				if ($description !== null) $this->select_product($description, $layouts);
			}
		}
		if ($projected) $this->composed_range = true;
		if (!$this->composed_range || $this->range_fields !== null) return;
		$this->range_fields = $this->physical_fields();
		foreach ($this->range_fields as [$child]) {
			$child = compact_buffer::child($child);
			if (isset($layouts[$child])) $layouts[$child]->require_range($layouts);
		}
	}

	/** Share field projection with statically used layouts that need no published range.
	 * @return array<string,array{string,int,int}>
	 */
	public function physical_fields(): array
	{
		if ($this->range_fields !== null) return $this->range_fields;
		$children = [];
		foreach ($this->fields as $field => $kind) {
			$slot = $this->buffer_slot($field);
			if (isset($this->root_exception_fields[$field])) $kind = 'shared';
			$guard = $this->physical?->composition?->children[$field]->guard_offset ?? Physical_Storage::guard_offset($kind);
			if (($guard && $slot !== null) || ($this->active_cases && ($guard || $slot !== null))) {
				throw new \LogicException('Incompatible record field lifetime modes');
			}
			$children[$field] = $slot === null ? [$kind, self::DIRECT_FIELD, $guard]
				: [compact_buffer::provider($slot), $this->sparse_field($field) ? self::SPARSE_FIELD : (compact_buffer::wide($slot) ? 64 : 32), compact_buffer::extent($slot)];
		}
		return $children;
	}

	/** Select children of an inline snapshot in layout order. Wide or inline owners need their own header operations.
	 * @return iterable<string,lowered_descriptor>
	 */
	public function descriptor_fields(): iterable
	{
		foreach ($this->physical_fields() as $field => [$kind]) {
			if (in_array($field, $this->owned_subobjects, true)) continue;
			$owner = $this->buffer_slot($field);
			if ($owner !== null && compact_buffer::erased_owner($owner)) {
				yield $field => lowered_descriptor::range($kind);
			} else {
				yield $field => new lowered_descriptor(descriptor_role::element, $owner === null ? $kind : "compact_$owner");
			}
		}
	}

	/** A trivial tagged aggregate can travel by value. Initialize even its inactive words. */
	public function inert_words(): bool
	{
		return $this->active_cases && !$this->managed_value;
	}

	/** A managed range selects the lifetime of the fields carried by the active tag. */
	public function tagged_range(): bool
	{
		return $this->active_cases !== [] && $this->managed_value && $this->composed_range;
	}

	/** Only ordinary fields have a default lifetime to end before fresh construction. */
	public function end_default(string $field): bool
	{
		[, $mode, $extent] = $this->range_fields[$field];
		return $mode === self::DIRECT_FIELD && !$extent && !$this->inert_words();
	}

	/** Publish the tag first so partial cleanup can always select the same fields.
	 * @return iterable<string,array{string,int,int}>
	 */
	public function range_entries(): iterable
	{
		if (!$this->active_cases) {
			yield from $this->range_fields;
			return;
		}
		yield 'case_tag' => $this->range_fields['case_tag'];
		foreach ($this->active_cases as $field => $tags) {
			foreach ($tags as $tag) yield $field => [$this->range_fields[$field][0], self::TAGGED_FIELD, $tag];
		}
	}

	public function buffer_slot(string $field): ?string
	{
		$element = $this->sequence_elements[$field] ?? null;
		return $element instanceof compact_buffer ? $element->element : null;
	}

	public function sparse_field(string $field): bool
	{
		$element = $this->sequence_elements[$field] ?? null;
		return ($element instanceof compact_buffer) && $element->sparse;
	}

	public function sequence_element(string $field): string
	{
		return $this->buffer_slot($field) ?? $this->sequence_elements[$field];
	}

	/** Native element policy for a scalar record containing owning or observing handle slots. */
	public function owner_element_type(): ?string
	{
		$members = [];
		foreach ($this->fields as $field => $kind) {
			if ($kind === 'weak' || $kind === 'shared') {
				$weak = $kind === 'weak' ? 'true' : 'false';
				$members[] = "scpp_ir::record_owner_member<&$this->name::f_$field, $weak>";
			} elseif (!in_array($kind, self::DIRECT_WORDS, true)) return null;
		}
		return $members ? "scpp_ir::owned_record_element<$this->name, " . implode(', ', $members) . '>' : null;
	}

	/** Native providers own element lifetime for these sequences. */
	public function uses_native_sequence_policy(): bool
	{
		return $this->optional_payload !== null || $this->stored_value !== null || $this->native_sequence_element() !== null;
	}

	/** Select a native sequence policy only when the complete member layout is known. */
	public function native_sequence_element(): ?string
	{
		if ($this->fields && array_all(array_keys($this->fields), fn($field) => $this->buffer_slot($field) !== null)) return $this->name;
		$members = array_keys(lowered_stored_value::NATIVE_MEMBERS);
		if (!array_intersect($this->fields, $members)) return $this->owner_element_type();
		return array_diff($this->fields, [...$members, ...self::DIRECT_WORDS]) ? null : $this->name;
	}

	/** Native value fields whose lifetimes begin in the owned payload. */
	public function has_native_fields(): bool
	{
		if ($this->managed_value || $this->owned_base || $this->owned_member || $this->record_tables || $this->sequence_elements) return true;
		foreach ($this->fields as $field => $kind) {
			if ($kind === 'weak' || ($kind !== 'sequence' && $this->native_field($field))) return true;
		}
		return false;
	}

	/** A heap payload with shared handles also needs its fields initialized before publication. */
	public function needs_owner_initialization(): bool
	{
		return $this->element_captures || $this->has_native_fields() || in_array('shared', $this->fields, true);
	}

	/** Heap fields with language-level cleanup must be destroyed in member order. */
	public function ordered_owned_fields(): bool
	{
		return $this->owned_subobjects !== [] || $this->has_optional_fields;
	}

	/** Managed inline values use lexical cleanup and leave their heap completion slots untouched. */
	public function has_heap_only_subobjects(): bool
	{
		return $this->owned_subobjects !== [] && !$this->managed_value;
	}

	/** A later fallible member acquisition must leave earlier destination fields intact.
	 * @param array<string,lowered_layout> $layouts */
	public function has_fallible_copy(array $layouts): bool
	{
		foreach ($this->fields as $kind) {
			// Both lowered_string_transfer and lowered_sequence_assignment allocate on copy.
			if ($kind === 'string' || $kind === 'sequence' || carrier_storage::reserved_layout($kind) !== null || (type_registry::NATIVE_STORAGE[$kind]['fallible_copy'] ?? false)) return true;
			if (($layouts[$kind]->managed_value ?? false) && $layouts[$kind]->has_fallible_copy($layouts)) return true;
		}
		return false;
	}

	/** One final-release order for both targets. Include only members with physical work.
	 * @param array<string,lowered_layout> $layouts
	 * @return \Generator<string,string>
	 */
	public function release_fields(array $layouts): \Generator
	{
		foreach (array_reverse($this->fields, true) as $field => $kind) {
			if (isset($this->element_captures[$field]) || isset($this->owned_subobjects[$field]) || ($field === self::BASE && $this->owned_base)
				|| ($layouts[$kind]->managed_value ?? false) || $this->native_field($field)
				|| in_array($kind, ['shared', 'weak'], true)) yield $field => $kind;
		}
	}

	/** Storage with a native field destructor, excluding raw owner pointers. */
	public function native_field(string $field): bool
	{
		$type = $this->fields[$field];
		return isset($this->record_tables[$type]) || isset(self::OPTIONAL_COLLECTION_WORDS[$type]) || isset(self::NATIVE_FIELDS[$type])
			|| in_array($type, ['string', 'nullable_string', ...self::VECTOR_MEMBERS, 'sequence', ...self::HASH_MEMBERS, ...self::APPLICATION_HASH_MEMBERS, ...array_keys(type_registry::BOXED_STORAGE)], true);
	}

	/** Inline collection slots copy the complete payload, including any embedded scalar-only records.
	 * @param array<string,lowered_layout> $layouts */
	public function scalar_fields_only(array $layouts, bool $allow_empty = false): bool
	{
		if ((!$allow_empty && $this->fields === []) || $this->subobject_drops || $this->optional_payload !== null) return false;
		foreach ($this->fields as $type) {
			if (in_array($type, self::DIRECT_WORDS, true)) continue;
			if (!isset($layouts[$type]) || !$layouts[$type]->scalar_fields_only($layouts, $allow_empty)) return false;
		}
		return true;
	}

	/** Raw owner fields need explicit destruction in addition to the native record destructor. @param array<string,lowered_layout> $layouts */
	public function has_raw_owner_members(array $layouts): bool
	{
		foreach ($this->fields as $type) {
			if (in_array($type, ['shared', 'weak'], true) || (isset($layouts[$type]) && $layouts[$type]->has_raw_owner_members($layouts))) return true;
		}
		return false;
	}

	/** STATIC METHODS */
	/** Compile-time checks shared by both native emitters. */
	public static function storage_checks(string $kind): string
	{
		$profile = type_registry::NATIVE_STORAGE[$kind];
		$type = "scpp::$kind";
		$default = $profile['fallible_default'] ? '' : ' noexcept';
		$copy = $profile['fallible_copy'] ? '' : ' noexcept';
		return "static_assert(sizeof($type) == {$profile['size']} && alignof($type) == {$profile['alignment']}\n"
			. "    && requires($type& dst, const $type& src) {\n"
			. "        { $type() }$default; { $type(src) }$copy; { dst = src }$copy;\n"
			. "        { $type(static_cast<$type&&>(dst)) } noexcept; { dst = static_cast<$type&&>(dst) } noexcept;\n"
			. "        { dst.~$kind() } noexcept;\n    });\n";
	}

	public static function direct_carrier(string $name): bool
	{
		return $name === 'nullable_string' || self::carrier_layout_name($name);
	}

	public static function carrier_layout_name(string $name): bool
	{
		return isset(self::SPLIT_PAYLOADS[$name]);
	}

	/** Nullable scalars reuse their split local layout for program-lifetime storage. */
	public static function nullable_word_name(string $name): bool
	{
		return str_starts_with($name, 'ir_nullable_') && self::carrier_layout_name($name);
	}

	public static function owned_text_global_name(string $name): bool
	{
		return $name === 'string' || $name === 'nullable_string';
	}

	/** The packed dynamic slot has the same physical layout as a local box. */
	public static function owned_dynamic_global_name(string $name): bool
	{
		return $name === 'dynamic' && inline_box_type_definition::has_private_packed_history();
	}

	public static function scalar_carrier(string $name): self
	{
		if (isset(self::NARROW_NULLABLE_PAYLOADS[$name])) {
			$payload = self::NARROW_NULLABLE_PAYLOADS[$name]::instance();
			return new self($name, ['present' => 'u8', 'payload' => Lowered_Declarations::integer_layout_kind($payload)]);
		}
		return new self($name, ['present' => 'i64', 'payload' => 'i64']);
	}
}

/**
 * Install the selected implementation in the concrete subobject's method slot.
 * Stage 3: install the selected method contract at the concrete subobject slot.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M05')]
final readonly class lowered_method_binding implements lowered_operation
{
	public function __construct(public scalar_place $slot, public scalar_signature $target)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * An initialized definition in exactly one unit. Other units can import its address.
 * Stage 3: keep one defining unit and share the same address with importing bodies.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
final class lowered_global
{
	/** PROPERTIES */
	/** Entry and the defining unit share one helper signature even for an inline literal. */
	public private(set) ?scalar_signature $text_startup;
	public private(set) bool $materialize_text;

	/** CONSTRUCTOR */
	/** @param list<int> $words
	 * @param array<string,lowered_layout> $layouts */
	public function __construct(public private(set) string $name, public private(set) int|string|null $initial,
		public private(set) string $type = 'i64', public private(set) array $words = [],
		public private(set) array $layouts = [], public private(set) ?scalar_signature $initializer = null,
		public private(set) ?string $owner_global_service = null)
	{
		$this->text_startup = lowered_layout::owned_text_global_name($type)
			? new scalar_signature('Q_startup_' . $name, [], null, true) : null;
		$this->materialize_text = $this->text_startup !== null && is_string($initial)
			&& strlen($initial) > lowered_slot_layout::TEXT_CAPACITY;
	}

	/** METHODS */
	public function dump(): string
	{
		if ($this->type === 'vector') return "global.vector $this->name = [" . implode(',', $this->words) . "]\n";
		$value = is_string($this->initial) ? 'bytes(' . bin2hex($this->initial) . ')' : ($this->initial ?? 'null');
		return "global.$this->type $this->name = $value\n";
	}

	/** Only source static collections carry a transitive compact buffer layout. */
	public function collection_layout(): ?lowered_layout
	{
		return $this->layouts[$this->type] ?? null;
	}

	/** These owners retire from the unit when app entry does not assume their cleanup. */
	public function needs_retirement(): bool
	{
		return $this->owner_global_service !== null || $this->text_startup !== null
			|| lowered_layout::owned_dynamic_global_name($this->type);
	}

	/** The defining unit materializes a long literal, while entry owns successful activation. */
	public function startup_body(): scalar_function
	{
		$fn = new scalar_function($this->text_startup ?? throw new \LogicException('Expected text global'));
		$fn->return_kind = scalar_return::absent;
		if ($this->materialize_text) {
			$slot = $fn->globals[$this->name] = new scalar_place($this->name, $this->type, global: true);
			// A present nullable uses the same canonical storage as plain text.
			$payload = new scalar_place($slot->name, 'string', global: true);
			$fn->instructions = [
				new lowered_region(),
				new lowered_member_init($payload),
				new lowered_cleanup_local(inline_member_reset::text, $payload),
				new lowered_string_bytes($payload, $this->initial),
				new lowered_scope_publish_record($payload),
			];
			(new Cleanup_Planner())->finish($fn);
		}
		return $fn;
	}
}

/**
 * Compute the address of a concrete field without reading its contents.
 * Stage 3: form the field address without loading a value or reevaluating the base.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M07')]
final readonly class lowered_projection implements lowered_operation
{
	public function __construct(public scalar_place $base, public lowered_layout $layout, public int $index, public string $field, public scalar_place $result, public bool $activate = false)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Start restricted-union storage in its empty state.
 * Stage 3: establish the empty union state before activating any concrete or projected arm.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION)]
#[MigrationPending('M08')]
final class lowered_union_init implements lowered_operation
{
	public function __construct(public private(set) scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Initialize a raw owner field before its enclosing allocation takes responsibility.
 * Stage 3: initialize the empty handle before the allocation assumes cleanup responsibility.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
final readonly class lowered_empty_field implements lowered_operation
{
	public function __construct(public scalar_place $field)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Published integer case values and reusable helper bodies for one lowering generation.
 * Stage 3: reuse case helpers only within the generation that published their values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::INVALIDATION)]
#[MigrationPending('M03')]
final class Lowered_Integer_Enum_Lookup
{
	/** @var array<string,lowered_constant> */
	public private(set) array $cases /** array<string,lowered_constant> */ = [];
	/** @var array<string,int> */
	public private(set) array $embeds = [];
	private ?lowered_native_adapter $membership = null;
	private ?lowered_native_adapter $names = null;

	/** Publish one prepared case before lowering any caller. */
	public function publish(string $name, string $key, lowered_constant $value): void
	{
		$this->cases[$name] = $value;
		$this->embeds[$key] = $value->value;
	}

	public function membership(type_definition $word): lowered_native_adapter
	{
		return $this->membership ??= $this->adapter($word, false);
	}

	public function names(): lowered_native_adapter
	{
		return $this->names ??= $this->adapter(type_int64::instance(), true);
	}

	/** Materialize each used lookup body once from the same declared case inventory. */
	private function adapter(type_definition $word, bool $names): lowered_native_adapter
	{
		$clauses = [];
		foreach ($this->cases as $name => $case) {
			$label = 'case ' . $case->cpp_word() . ':';
			$clauses[] = $names ? $label . ' return scpp::string{' . Cpp_String_Literals::bytes($name) . ', ' . strlen($name) . '};' : $label;
		}
		if (!$names) $clauses[] = 'return value;';
		$clauses[] = 'default: throw std::runtime_error("Invalid value for enum helper");';
		$recipe = new cpp_inline_adapter($names ? 'integer_enum_name' : 'checked_enum_value',
			[new cpp_adapter_parameter($word, 'value', cpp_adapter_mode::value)],
			$names ? type_string::instance() : $word, 'switch (value) { ' . implode(' ', $clauses) . ' }', false,
			headers: $names ? ['scpp/string.hpp', 'stdexcept'] : ['stdexcept']);
		return new lowered_native_adapter($recipe, shared: true);
	}
}

/**
 * Operand strategy for a payload slot selected during layout publication.
 * Stage 3: retain the selected operand mode when binding an applied case payload.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::ARGUMENTS)]
#[MigrationPending('M02')]
enum payload_enum_operand
{
	case word;
	case text;
	case text_snapshot;
	case owner;
}

/**
 * Lowered field and operand contract for one position of a prepared enum case.
 * Stage 3: preserve the prepared case position together with its physical field.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::STORAGE)]
#[MigrationPending('M02')]
final class lowered_payload_enum_slot
{
	public private(set) string $field;
	public private(set) string $storage;
	public private(set) type_definition $type;
	public private(set) payload_enum_operand $operand;

	public function __construct(string $field, string $storage, type_definition $type, payload_enum_operand $operand)
	{
		$this->field = $field;
		$this->storage = $storage;
		$this->type = $type;
		$this->operand = $operand;
	}
}

/**
 * Translate prepared declaration identities and memoize concrete layouts for this lowering pass.
 * Stage 3: reuse settled layouts when binding concrete and descriptor storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M02')]
final class Lowered_Declarations
{
	/** CONSTANTS */
	public const string OPTIONAL_RECORD_PREFIX = 'ir_optional_record_';
	public const string RESULT_RECORD_PREFIX = 'ir_result_record_';

	/** PROPERTIES */
	/** @var array<int,scalar_signature> One physical convention per demanded receiver binding. */
	private array $bound_methods = [];
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var \WeakMap<carrier_type_definition,lowered_carrier_descriptor>|null */
	private ?\WeakMap $carriers = null;
	/** @var array<string,lowered_cursor_contract> */
	public array $cursors = [];
	/** @var array<string,array<string,lowered_layout>> Embedded layouts in declaration order. */
	public array $required_layouts = [];
	/** @var array<string,lowered_destructor> */
	public array $destructors = [];
	/** @var array<string,lowered_constant_table> */
	public array $constant_tables = [];

	/** @var array<string,lowered_constant> */
	public array $constants = [];
	/** @var array<string,Lowered_Integer_Enum_Lookup> */
	private array $integer_enum_lookups = [];
	/** @var array<int,list<lowered_payload_enum_slot>> Published slots keyed by case identity. */
	private array $payload_enum_slots = [];
	/** @var array<int,scalar_signature> Body-independent borrowed entries keyed by prepared declaration identity. */
	public array $private_readers = [];

	/** @var array<string,scalar_signature> Private authored weak-key operations. */
	public array $weak_identity = [];
	public ?buffer_type_definition $weak_identity_cursor = null;

	/** CONSTRUCTOR */
	/** Source location constants are relative to the application entry module. */
	public function __construct(public private(set) ?string $source_root = null, private bool $authored_weak_identity = false)
	{
	}

	/** METHODS */
	/** A borrowed map aliases its field storage. An authored owner slot does not implement a by-value table copy. */
	public function application_hash_storage(type_definition $type, ?passing_mode $mode = null): ?string
	{
		$kind = Scalar_Function_Lowering::application_hash_field($type);
		if ($kind !== null && $this->authored_weak_identity && $type instanceof weak_identity_provider && $mode !== passing_mode::value) {
			return builtin_drop::shared->value;
		}
		return $kind;
	}

	/** Project a semantic receiver binding once within the lowering publication. */
	public function bound_method(generic_call_binding $binding): scalar_signature
	{
		$id = spl_object_id($binding);
		if (!isset($this->bound_methods[$id])) {
			$signature = Scalar_Lowering::signature($binding->generic_family->declaration(), $this, $binding);
			$signature->project_fields($binding->shared_plan, $binding);
			$this->bound_methods[$id] = $signature;
		}
		return $this->bound_methods[$id];
	}

	/** One immutable plan per requested carrier in this publication. */
	public function carrier(type_definition $type): ?lowered_carrier_descriptor
	{
		if (!$type instanceof carrier_type_definition) return null;
		$this->carriers ??= new \WeakMap();
		return $this->carriers[$type] ??= new lowered_carrier_descriptor($type);
	}

	/** Each consuming unit still registers its dependency, including on a cache hit. */
	public function split_layout(string $name): lowered_layout
	{
		return $this->layouts[$name] ??= lowered_layout::scalar_carrier($name);
	}

	/** Open one case inventory for publication alongside the declaration's constants. */
	public function publish_integer_enum_lookup(enum_type_definition $type): ?Lowered_Integer_Enum_Lookup
	{
		if (!self::integer_enum($type)) return null;
		$lookup = new Lowered_Integer_Enum_Lookup();
		$this->integer_enum_lookups[$type->name] = $lookup;
		return $lookup;
	}

	public function integer_enum_lookup(enum_type_definition $type): ?Lowered_Integer_Enum_Lookup
	{
		return $this->integer_enum_lookups[$type->name] ?? null;
	}

	/** @return list<lowered_payload_enum_slot> Slots in the prepared case's positional order. */
	public function payload_enum_slots(ast_payload_enum_case $case): array
	{
		return $this->payload_enum_slots[spl_object_id($case)] ?? throw new \LogicException('Unpublished payload enum case');
	}

	/** Collect embedded layouts before their parent, recording only this body's actual dependencies. */
	public function layout(record_type_definition $type, scalar_function $fn, bool $payload = false): lowered_layout
	{
		$name = 'r_' . self::symbol($type->declaration->name());
		if (!$payload && !$type->declaration instanceof ast_payload_enum_declaration
			&& ($type->declaration->method('__destruct') !== null || in_array('shared', $this->layouts[$name]->fields ?? [], true))) Scalar_Lowering::unsupported($type->declaration);
		if ($type->declaration->generic_origin !== null) $this->require_generic_layout($type);
		if (!isset($this->required_layouts[$name])) Scalar_Lowering::unsupported($type->declaration);
		return $this->use_layout($name, $fn);
	}

	/** A child body borrowing a previously selected receiver needs the same embedded layouts. */
	public function use_layout(string $name, scalar_function $fn): lowered_layout
	{
		$fn->layouts += $this->required_layouts[$name];
		foreach ($this->required_layouts[$name] as $layout) {
			$fn->record_tables += $layout->record_tables;
			$source = $layout->range_source ?? $layout->optional_payload ?? $layout->stored_value?->source_name;
			if ($source !== null && ($drop = $this->destructors[$source] ?? null) !== null) $fn->destructors[$drop->record] = $drop;
		}
		foreach ($this->layouts[$name]->subobject_drops as $step) {
			$drop = $this->destructors[$step->record];
			$fn->destructors[$drop->record] = $drop;
		}
		return $this->layouts[$name];
	}

	/** Materialize the layout of an already prepared generic record at its first lowered use. */
	public function require_generic_layout(record_type_definition $type): void
	{
		$name = 'r_' . self::symbol($type->name);
		if (isset($this->required_layouts[$name])) return;
		if (!$type->layout_ready()) throw new \LogicException('Unprepared generic record layout');
		$required = [];
		$this->collect_layout($type, $required);
		$this->required_layouts[$name] = $required;
	}

	/** Publish presence storage after the supported inline payload and its dependencies.
	 * @param array<string,lowered_layout> $layouts
	 */
	public function collect_optional_record_layout(nullable_record_type_definition|aggregate_result_type_definition $optional, array &$layouts, ast_node $site): lowered_layout
	{
		$name = $this->carrier($optional)->aggregate;
		if (isset($layouts[$name])) return $layouts[$name];
		$type = $optional->payload_type;
		if ($optional instanceof aggregate_result_type_definition) {
			if ($optional->has_reserved_text_alternatives()) {
				return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name, ['payload'=>'string'], managed_value: true);
			}
			$carrier = $this->carrier($type);
			$boxed_sentinel = aggregate_result_type_definition::authored_boxed_sentinel($optional->family, $type);
			$kind = $boxed_sentinel ? $type->name : (self::owner_kind($type)?->value ?? $carrier?->direct);
			if ($carrier?->split() !== null) {
				$layouts[$kind] = $this->split_layout($kind);
			} elseif ($type instanceof nullable_record_type_definition) {
				$kind = $this->collect_optional_record_layout($type, $layouts, $site)->name;
			} elseif ($type instanceof record_type_definition) {
				$kind = $this->collect_layout($type, $layouts)->name;
			} elseif ($kind === null) {
				$kind = match ($type->scalar_kind()) {
					value_kind::string => 'string',
					value_kind::floating => 'f64',
					default => 'i64',
				};
			}
			$fields = ['present' => 'i64', 'payload' => $kind];
			if ($optional->has_error_alternative()) $fields['error'] = 'exception';
			else $fields['alternate'] = 'i64';
			$local_transport = $type instanceof record_type_definition ? $type->source_result_transport($optional->family) : null;
			$checked_result_service = null;
			if (Generic_Policy::projected_locals() && isset($fields['error']) && $type instanceof nullable_type_definition) {
				$checked_result_service = type_registry::AUTHORED_AGGREGATE_RESULTS[$optional->name] ?? null;
			}
			if (Generic_Policy::projected_locals() && aggregate_result_type_definition::supports_word_enum($optional->family, $type)) {
				$checked_result_service = 'authored-result-enum';
			}
			$record_payload = $type instanceof nullable_record_type_definition ? $type->payload_type : $type;
			if (Generic_Policy::projected_locals() && isset($fields['error']) && $record_payload instanceof record_type_definition
				&& (!self::collection_record($record_payload)
					|| $local_transport === source_result_transport::compact_record)
				&& defined(type_registry::class . '::AUTHORED_RECORD_RESULTS')
				&& type_registry::AUTHORED_RECORD_RESULTS) {
				$checked_result_service = 'authored-result-record';
			}
			if (Generic_Policy::projected_locals() && isset($fields['error'])
				&& (aggregate_result_type_definition::authored_owner($type) || aggregate_result_type_definition::authored_checked_class($type)
					|| $site->root()->type_availability->json_owner_result($type))) {
				$checked_result_service = 'authored-result-owner';
			}
			$sentinel_result_service = $boxed_sentinel ? library_value::MIXED_SENTINEL_SERVICE : null;
			if (!$optional->has_error_alternative() && $local_transport === source_result_transport::compact_record) {
				$sentinel_result_service = 'authored-sentinel-compact-record';
			}
			if (Generic_Policy::projected_locals()
				&& ($service = aggregate_result_type_definition::authored_collection_service($optional->family, $type)) !== null) {
				if ($optional->has_error_alternative()) $checked_result_service = $service;
				else $sentinel_result_service = $service;
			}
			if (Generic_Policy::projected_locals()) {
				$sentinel_result_service ??= aggregate_result_type_definition::authored_inline_record_sentinel($optional->family, $type);
			}
			$unique_transport = Generic_Policy::projected_locals() && aggregate_result_type_definition::authored_unique($optional->family, $type)
				? 'authored-unique-results' : null;
			if ($unique_transport !== null && isset($fields['error'])) $checked_result_service = $unique_transport;
			$cooperative_slot = null;
			if ($optional->supports_cooperative_unique_result()) {
				if ($checked_result_service !== 'authored-unique-results'
					|| $fields !== ['present' => 'i64', 'payload' => 'unique', 'error' => 'exception']) {
					throw new \LogicException('Unqualified cooperative checked unique result layout');
				}
				$cooperative_slot = new lowered_slot_layout(new physical_geometry(24, 8));
			}
			return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name, $fields,
				managed_value: true, optional_payload: $type instanceof record_type_definition ? $type->name : null,
				checked_result_service: $checked_result_service, aggregate_transport_service: $unique_transport,
				sentinel_result_service: $sentinel_result_service, cooperative_record_slot: $cooperative_slot);
		}
		$payload = $this->collect_layout($type, $layouts);
		$reserved = nullable_record_type_definition::reserved_owner($type);
		if ($reserved !== null) {
			$family = $reserved['payload'];
			$width = sequence_header::compact->size();
			$offset = $payload->indices[$reserved['member']] ?? null;
			if (array_keys($payload->fields) !== array_keys($reserved['members']) || $offset === null
				|| $offset * $width !== $reserved['offset'] || count($payload->fields) * $width !== $reserved['size']
				|| $payload->subobject_drops || $type->declaration->method('__destruct')) {
				throw new diagnostic($site->source(), $site->byte_start(), "Nullable $family requires its qualified compact owners");
			}
			foreach ($reserved['members'] as $member => $fixed) {
				$owner = $payload->buffer_slot($member);
				if ($payload->fields[$member] !== 'sequence' || $owner === null || !compact_buffer::erased_owner($owner)
					|| compact_buffer::bytes($owner) !== $width || ($fixed !== null && $owner !== $fixed) || $payload->sparse_field($member)) {
					throw new diagnostic($site->source(), $site->byte_start(), "Invalid nullable $family owner: $member");
				}
			}
			return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name,
				['payload' => $payload->name], managed_value: true, optional_payload: $type->name,
				reserved_owner: 'nullable_' . $family, nullable_reserved_element: Element_Provider::nullable_reserved_element($optional));
		}
		$fields = ['present' => 'i64', 'payload' => $payload->name];
		return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name,
			$fields, managed_value: true, optional_payload: $type->name,
			composed_range: Element_Provider::composed_record($type),
			nullable_inline_element: Element_Provider::nullable_inline_element($optional),
			cooperative_record_slot: $payload->cooperative_record_slot?->with_record_presence());
	}

	/** @param array<string,lowered_layout> $layouts Publish dependencies shared by dense and sparse element providers. */
	private function collect_buffer_child(type_definition $child, string $word, array &$layouts, ast_node $site): void
	{
		while ($child instanceof buffer_type_definition) $child = $child->element_type;
		if ($child instanceof nullable_record_type_definition) $this->collect_optional_record_layout($child, $layouts, $site)->require_range($layouts, type: $child);
		if ($child instanceof record_type_definition) $this->collect_layout($child, $layouts)->require_range($layouts, type: $child);
		if (lowered_layout::carrier_layout_name($word)) $layouts[$word] ??= lowered_layout::scalar_carrier($word);
	}

	/**
	 * @param array<string,lowered_layout> $layouts Collect the transitive layouts needed by a consumer in definition order.
	 * Stage 3: collect one dependency order for ordinary and applied layouts.
	 */
	#[Migrated('M02')]
	#[Action('record_layout')]
	#[Consumes(Contract::SEMANTIC_TYPE)]
	#[Produces(Contract::PHYSICAL_TYPE)]
	public function collect_layout(record_type_definition $type, array &$layouts): lowered_layout
	{
		$record = $type->declaration;
		$name = 'r_' . self::symbol($record->name());
		if (isset($layouts[$name])) return $layouts[$name];
		if ($record instanceof ast_payload_enum_declaration) {
			if (isset($this->layouts[$name])) return $layouts[$name] = $this->layouts[$name];
			$fields = Physical_Storage::variant_fields($record);
			$managed = in_array('string', $fields, true) || in_array('shared', $fields, true);
			$positions = [];
			foreach ($record->variants as $variant) {
				$slots = self::variant_slots($variant);
				foreach ($slots as $position => $slot) {
					$positions[$position][$slot->field][] = $variant->tag;
				}
				$this->payload_enum_slots[spl_object_id($variant)] = $slots;
			}
			$active_cases = [];
			foreach ($positions as $position) $active_cases += $position;
			return $layouts[$name] = $this->layouts[$name] = new lowered_layout($name, $fields, managed_value: $managed,
				composed_range: Element_Provider::composed_record($type), active_cases: $active_cases,
				tagged_text_empty_case: Element_Provider::tagged_text_empty_case($type));
		}
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)) Scalar_Lowering::unsupported($record);
		$fields = [];
		$root_exception_fields = [];
		$drops = [];
		$owned_base = false;
		$owned_member = false;
		$has_optional_fields = false;
		$owned_subobjects = [];
		$struct_subobjects = $type->tracks_struct_subobjects();
		$ordered_struct = $struct_subobjects && ($type->polymorphic() || ($type->constructor() !== null && !$type->has_deferred_fields()));
		$inline_subobjects = !$ordered_struct && self::nested_drop_value($type) && $type->supports_inline_layout();
		$track_subobjects = $record->kind === record_kind::class_type || $struct_subobjects;
		if (($parent = $type->base()) !== null) {
			$base = $this->collect_layout($parent, $layouts);
			$has_optional_fields = $base->has_optional_fields;
			$authored_base_drop = $parent->declaration->method('__destruct') !== null;
			$owned_base = $base->needs_owner_initialization();
			$base_drops = $authored_base_drop || $base->subobject_drops;
			if ($track_subobjects && $base_drops) {
				$owned_subobjects[lowered_layout::BASE] = lowered_layout::COMPLETE . 'base';
				$owned_base = true;
			} elseif (($owned_base && $record->kind !== record_kind::class_type)
				|| ($authored_base_drop && ($parent->constructor() !== null || !$base->fields))) Scalar_Lowering::unsupported($record);
			$fields[lowered_layout::BASE] = $base->name;
			self::append_subobject_drops($drops, lowered_layout::BASE, $parent, $base);
		}
		$slots = [];
		$elements = [];
		$record_tables = [];
		foreach ($record->methods as $method) {
			if (!$method->has_virtual_dispatch()) continue;
			if ($method->is_async || $method->returns_reference || !self::dispatch_result($method->return_type_def())) Scalar_Lowering::unsupported($method);
			foreach ($method->parameters as $p) if (!self::dispatch_parameter($p)) Scalar_Lowering::unsupported($p);
			$key = '@method_' . $method->short_name;
			if ($method->is_override) {
				$ancestor = $type->base();
				while ($ancestor !== null && !isset($layouts['r_' . self::symbol($ancestor->name)]->slots[$key])) $ancestor = $ancestor->base();
				if ($ancestor !== null) continue;
			}
			$fields[$key] = 'method';
			$slots[$key] = Scalar_Lowering::signature($method, $this);
			$output = $slots[$key]->output;
			if (lowered_layout::carrier_layout_name($output)) {
				$layouts[$output] = $this->layouts[$output] ??= lowered_layout::scalar_carrier($output);
			}
		}
		$managed = !$ordered_struct && self::managed_record($type);
		foreach ($record->fields as $field) {
			$t = $field->type_def();
			if ($t instanceof nullable_record_type_definition) {
				if ($record->is_restricted_union || ($field->initializer !== null && $field->initializer->type_def()->scalar_kind() !== value_kind::null)) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $this->collect_optional_record_layout($t, $layouts, $field)->name;
				$owned_member = $has_optional_fields = true;
				continue;
			}
			if (($optional = Scalar_Function_Lowering::owner_optional($t)) !== null) {
				if ($record->kind !== record_kind::class_type || ($field->initializer !== null && $field->initializer->type_def()->scalar_kind() !== value_kind::null)) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $optional;
				continue;
			}
			if ($t instanceof native_field_value || Scalar_Function_Lowering::native_nullable_handle_signature($t) || $t instanceof published_collection_optional) {
				if ((!($t instanceof native_field_value) && $record->kind !== record_kind::class_type) || ($field->initializer !== null && $field->initializer->type_def()->scalar_kind() !== value_kind::null)) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = Scalar_Function_Lowering::native_value_name($t);
				if ($t instanceof type_exception && Generic_Policy::projected_locals() && !$type->exception_descendant()
					&& !$record->is_restricted_union && $record->generic_origin === null) {
					$root_exception_fields[$field->short_name] = true;
				}
				continue;
			}
			if ($t instanceof type_vector_bool_t && $field->initializer === null && $parent === null && !$slots) {
				$fields[$field->short_name] = 'vector_bool_t';
				continue;
			}
			if ($t instanceof weak_record_type_definition) {
				if (!$track_subobjects && !$managed) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = 'weak';
				continue;
			}
			if (($boxed = Scalar_Function_Lowering::box_kind($t)) !== null) {
				if ($field->initializer !== null || $parent !== null) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $boxed->value;
				continue;
			}
			if (($hash = $this->application_hash_storage($t)) !== null) {
				if (!self::default_hash_storage($field) || ($parent !== null && $record->kind !== record_kind::class_type)) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $hash;
				continue;
			}
			if (($hash = Scalar_Function_Lowering::word_hash_storage($t)) !== null || Scalar_Function_Lowering::string_hash($t)) {
				if ((!self::default_hash_storage($field) && !($hash !== null && $field->initializer instanceof ast_keyed_collection_expression)) || ($record->kind !== record_kind::class_type && ($parent !== null || $slots))) Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $hash?->value ?? Scalar_Function_Lowering::native_value_name($t);
				continue;
			}
			if (($hash = Scalar_Function_Lowering::record_hash($t)) !== null) {
				if ($t->value_type instanceof nullable_record_type_definition) Scalar_Lowering::unsupported($field);
				if (!self::default_hash_storage($field) || ($record->kind !== record_kind::class_type && ($type->constructor() !== null || $parent !== null || $slots))) Scalar_Lowering::unsupported($field);
				if (self::managed_record($t->value_type)) {
					$table = lowered_record_table::from($t);
					if ($table === null || $table->authored_drop) Scalar_Lowering::unsupported($field);
					$this->collect_layout($t->value_type, $layouts);
					$record_tables[$table->name] = $table;
					$fields[$field->short_name] = $table->name;
				} else {
					if ($t->value_type->declaration->method('__destruct') !== null
						|| !$this->collect_layout($t->value_type, $layouts)->scalar_fields_only($layouts)) Scalar_Lowering::unsupported($field);
					$fields[$field->short_name] = $hash->value;
				}
				continue;
			}
			if ($t instanceof sparse_buffer_type_definition)
			{
				$child = $t->element_type;
				if ($child instanceof record_type_definition) {
					$nested = $this->collect_layout($child, $layouts);
					$nested->require_range($layouts, projected: true, type: $child);
					$word = $nested->name;
				}
				else {
					$word = compact_buffer::slot($child);
					$this->collect_buffer_child($child, $word, $layouts, $field);
				}
				$elements[$field->short_name] = new compact_buffer($word, sparse: true);
				$fields[$field->short_name] = 'sequence';
				continue;
			}
			if ($t instanceof dense_storage_type && ($word = $t instanceof buffer_type_definition && !$t->element_type instanceof record_type_definition
				? Scalar_Function_Lowering::dense_slot($t) : Scalar_Function_Lowering::sequence_word_kind($t->element_type)) !== null) {
				if ($field->initializer !== null && !$field->initializer instanceof ast_collection_expression) Scalar_Lowering::unsupported($field);
				if ($t instanceof buffer_type_definition) {
					$this->collect_buffer_child($t->element_type, $word, $layouts, $field);
				}
				$elements[$field->short_name] = $t instanceof buffer_type_definition && Generic_Policy::compact_buffers()
					? new compact_buffer(compact_buffer::owner($t, $word)) : $word;
				$fields[$field->short_name] = 'sequence';
				continue;
			}
			if ($t instanceof nullable_type_definition && ($carrier = $this->carrier($t))->direct !== null) {
				if (($split = $carrier->split()) !== null) $layouts[$split] = $this->split_layout($split);
				$fields[$field->short_name] = $carrier->direct;
				continue;
			}
			if ($t->scalar_kind() === value_kind::string
				|| $t instanceof type_vector_int64 || $t instanceof type_vector_string) {
				if ($t instanceof dense_storage_type && $field->initializer !== null && !$field->initializer instanceof ast_collection_expression) {
					Scalar_Lowering::unsupported($field);
				}
				$fields[$field->short_name] = match (true) {
					$t->scalar_kind() === value_kind::string => 'string',
					$t instanceof type_vector_int64 => 'vector',
					default => 'vector_string',
				};
				continue;
			}
			if ($t instanceof dense_storage_type && (Scalar_Function_Lowering::nested_sequence($t) || $t->element_type instanceof record_type_definition || self::sequence_handle($t->element_type) !== null || Scalar_Function_Lowering::native_integer_hash($t->element_type) === builtin_drop::hash_string)) {
				if (($record->kind !== record_kind::class_type && !$managed) || ($field->initializer !== null && !($field->initializer instanceof ast_collection_expression && !$field->initializer->elements))) Scalar_Lowering::unsupported($field);
				$element = $t->element_type;
				if ($element instanceof record_type_definition) {
					if ($element->declaration->kind !== record_kind::structure && !($t instanceof buffer_type_definition && Element_Provider::composed_record($element))) Scalar_Lowering::unsupported($field);
					$nested = $this->collect_layout($element, $layouts);
					if ($t instanceof buffer_type_definition) $nested->require_range($layouts, type: $element);
					$compact = $t instanceof buffer_type_definition && Generic_Policy::compact_buffers();
					if (!($t instanceof buffer_type_definition && $nested->composed_range) && $nested->stored_value === null
						&& ((!$nested->scalar_fields_only($layouts, allow_empty: $compact) && !self::vector_value_record($element))
							|| $element->declaration->method('__destruct') !== null)) Scalar_Lowering::unsupported($field);
					$elements[$field->short_name] = $compact
						? new compact_buffer(compact_buffer::owner($t, $nested->name)) : $nested->name;
				} else $elements[$field->short_name] = match (true) {
					($handle = self::sequence_handle($element)) !== null => $handle->value,
					default => Scalar_Function_Lowering::sequence_collection_element($element) ?? Scalar_Lowering::unsupported($field),
				};
				$fields[$field->short_name] = 'sequence';
				continue;
			}
			if (($kind = self::addressable_word($t)) !== null) {
				if ($kind === 'u64') Scalar_Lowering::unsupported($field);
				$fields[$field->short_name] = $kind;
				continue;
			}
			if ($t instanceof fixed_array_type) {
				$fields[$field->short_name] = 'bytes_' . $t->bytes;
				continue;
			}
			$integer_word = self::integer_word_storage($t);
			if ($t->scalar_kind() === value_kind::floating || $integer_word === 'u64') {
				$fields[$field->short_name] = $integer_word ?? 'f64';
				continue;
			}
			if ($t instanceof record_type_definition) {
				$nested = $this->collect_layout($t, $layouts);
				if ($nested->has_heap_only_subobjects()) Scalar_Lowering::unsupported($field);
				if ($track_subobjects && ($t->declaration->method('__destruct') !== null || $nested->subobject_drops)) {
					$owned_subobjects[$field->short_name] = lowered_layout::COMPLETE . 'member_' . $field->short_name;
					$owned_member = true;
				}
				if ($nested->managed_value) {
					if (!$managed && $ordered_struct && !$type->polymorphic() && self::managed_record($type)) {
						$managed = $inline_subobjects = true;
					}
					if (!$managed && ($record->kind !== record_kind::class_type || $nested->has_raw_owner_members($layouts))) Scalar_Lowering::unsupported($field);
					$owned_member = true;
				}
				$fields[$field->short_name] = $nested->name;
				$has_optional_fields = $has_optional_fields || $nested->has_optional_fields;
				self::append_subobject_drops($drops, $field->short_name, $t, $nested);
				continue;
			}
			$fields[$field->short_name] = self::shared_slot($t) ? 'shared'
				: ($integer_word ?? ((self::integer($t) || $t->scalar_kind() === value_kind::boolean) ? 'i64' : Scalar_Lowering::unsupported($field)));
		}
		if ($values = compact_buffer::forward_values($type)) {
			$elements[$values->short_name] = new compact_buffer('forward_' . $elements[$values->short_name]->element);
		}
		if ($drops && !$owned_subobjects && ($record->kind !== record_kind::structure || $type->constructor() !== null || $slots)) Scalar_Lowering::unsupported($record);
		$completed = $drops && (!$owned_subobjects || $inline_subobjects) ? self::subobject_cleanup($fields, $layouts, $drops) : [];
		$ordered_inline_cleanup = $completed === null;
		if ($ordered_inline_cleanup && (!$inline_subobjects || !self::supports_ordered_inline_cleanup($fields, $elements, $layouts))) Scalar_Lowering::unsupported($record);
		foreach ($owned_subobjects as $flag) $fields[$flag] = 'i64';
		if ($record->is_restricted_union) {
			$bytes = 0;
			foreach ($fields as $kind) $bytes = max($bytes, self::union_storage($kind, $layouts)->size);
			$words = max(1, intdiv($bytes + 7, 8));
			$overlay = Element_Provider::scalar_union_slot($type);
			if ($overlay !== null && $overlay !== [8 * (1 + $words), 8]) throw new \LogicException('Scalar union overlay layout mismatch');
			return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name,
				[lowered_layout::UNION_ACTIVE => 'i64'] + $fields, union_words: $words,
				scalar_union_slot: $overlay === null ? null : new lowered_slot_layout(new physical_geometry(...$overlay)));
		}
		$cooperative_slot = async_task_binding::cooperative_words() && $type->supports_cooperative_inline_result()
			? lowered_slot_layout::cooperative_record($fields) : null;
		return $layouts[$name] = $this->layouts[$name] ??= new lowered_layout($name, $fields, $slots, $elements, $managed, $drops, $completed ?? [], $owned_base, $owned_member,
			$managed ? lowered_stored_value::from($type) : null, $record_tables, $owned_subobjects,
			has_optional_fields: $has_optional_fields, ordered_inline_cleanup: $ordered_inline_cleanup,
			composed_range: $managed ? Element_Provider::record_transfer($type)
				: ($fields === [] || $record->method('__destruct')) && Element_Provider::composed_record($type),
			provider: library_value::provider($type),
			range_source: Generic_Policy::compact_buffers() && $record->method('__destruct') ? $record->name() : null,
			root_exception_fields: $root_exception_fields, cooperative_record_slot: $cooperative_slot);
	}

	/** STATIC METHODS */
	/** A missing initializer and a written empty literal use the hash's default empty storage. */
	public static function default_hash_storage(ast_instance_field $field): bool
	{
		return $field->initializer === null || ($field->initializer instanceof ast_collection_expression && !$field->initializer->elements);
	}

	/** Native storage for a restricted union arm, including nested records and fixed arrays.
	 * @param array<string,lowered_layout> $layouts
	 */
	private static function union_storage(string $kind, array $layouts): physical_geometry
	{
		if (isset($layouts[$kind])) {
			$layout = $layouts[$kind];
			if ($layout->union_words !== 0) return new physical_geometry(8 * (1 + $layout->union_words), 8);
			$product = new physical_layout_builder();
			foreach ($layout->fields as $field) {
				$member = self::union_storage($field, $layouts);
				$product->append($member->stride, $member->alignment);
			}
			return $product->geometry();
		}
		if (($extent = lowered_slot_layout::fixed_extent($kind)) !== null) return new physical_geometry($extent, 1);
		if ($kind !== 'bool' && !in_array($kind, lowered_layout::DIRECT_WORDS, true)) {
			throw new \LogicException("Unexpected restricted union storage: $kind");
		}
		return lowered_slot_layout::scalar_geometry($kind);
	}

	/**
	 * Publish reverse member cleanup for independently managed sibling subobjects.
	 * Raw member guards remain responsible until the corresponding subobject completes.
	 * @return ?array<string,array<string,string>> Layout => fields in destruction order, or null when per-field guards are needed.
	 * @param array<string,string> $fields
	 * @param array<string,lowered_layout> $layouts
	 * @param lowered_subobject_drop[] $drops
	 */
	private static function subobject_cleanup(array $fields, array $layouts, array $drops): ?array
	{
		$branches = [];
		foreach ($fields as $field => $kind) {
			if (self::plain_subobject_storage($kind, $layouts)) continue;
			if (!($layouts[$kind]->managed_value ?? false) || $layouts[$kind]->ordered_inline_cleanup) return null;
			$branches[$field] = $layouts[$kind];
		}
		if (!$branches) return [];
		if (count($branches) === 1) {
			foreach ($drops as $step) if (!isset($branches[$step->path[0]])) return null;
			return reset($branches)->completed_members;
		}
		return self::completed_sibling_cleanup($branches, $layouts, $drops);
	}

	/**
	 * Walk nested branches to their authored resource owners. Each such subobject
	 * releases its own backing fields before the next sibling's destructor runs.
	 * @param array<string,lowered_layout> $branches
	 * @param array<string,lowered_layout> $layouts
	 * @param list<lowered_subobject_drop> $drops
	 * @return ?array<string,array<string,string>>
	 */
	private static function completed_sibling_cleanup(array $branches, array $layouts, array $drops): ?array
	{
		$authored = [];
		foreach ($drops as $step) if (count($step->path) === 1) $authored[$step->path[0]] = true;
		$completed = [];
		foreach ($branches as $field => $layout) {
			$members = $nested = [];
			foreach (array_reverse($layout->fields, true) as $member => $kind) {
				if (self::plain_subobject_storage($kind, $layouts)) continue;
				if (in_array($kind, ['string', 'vector', 'shared'], true)) $members[$member] = $kind;
				elseif ($layouts[$kind]->managed_value ?? false) $nested[$member] = $layouts[$kind];
				else return null;
			}
			// A parent's native fields and authored children need a joint ordering plan.
			if ($members && (!isset($authored[$field]) || $layout->subobject_drops)) return null;
			if ($members) $completed[$layout->name] = $members;
			$children = self::completed_sibling_cleanup($nested, $layouts, $layout->subobject_drops);
			if ($children === null) return null;
			$completed += $children;
		}
		return $completed;
	}

	/** Each managed field must have a reset that leaves its storage guard safe.
	 * @param array<string,string> $fields
	 * @param array<string,string|compact_buffer> $elements
	 * @param array<string,lowered_layout> $layouts
	 */
	private static function supports_ordered_inline_cleanup(array $fields, array $elements, array $layouts): bool
	{
		foreach ($fields as $field => $kind) {
			if (inline_member_reset::for_storage($kind, $elements[$field] ?? null) !== null
				|| self::plain_subobject_storage($kind, $layouts)) continue;
			$nested = $layouts[$kind] ?? null;
			if (!$nested?->managed_value || $nested->optional_payload !== null
				|| !self::supports_ordered_inline_cleanup($nested->fields, $nested->sequence_elements, $layouts)) return false;
		}
		return true;
	}

	/** Subobject transport currently supports words and fixed bytes throughout the payload.
	 * @param array<string,lowered_layout> $layouts */
	private static function plain_subobject_storage(string $kind, array $layouts): bool
	{
		if (!isset($layouts[$kind])) return in_array($kind, lowered_layout::DIRECT_WORDS, true) || str_starts_with($kind, 'bytes_');
		if (!$layouts[$kind]->fields || $layouts[$kind]->optional_payload !== null) return false;
		foreach ($layouts[$kind]->fields as $field) if (!self::plain_subobject_storage($field, $layouts)) return false;
		return true;
	}

	/** Append nested and immediate destructors in construction order. @param list<lowered_subobject_drop> $drops */
	private static function append_subobject_drops(array &$drops, string $field, record_type_definition $type, lowered_layout $layout): void
	{
		foreach ($layout->subobject_drops as $nested) $drops[] = new lowered_subobject_drop([$field, ...$nested->path], $nested->record, $nested->layout);
		if ($type->declaration->method('__destruct') !== null) $drops[] = new lowered_subobject_drop([$field], $type->name, $layout->name);
	}

	/** These managed structures use native member-wise lifetime for every field. */
	public static function native_member_record(type_definition $type): bool
	{
		if (!self::managed_record($type) || $type->declaration->method('__destruct') !== null) return false;
		$vectors = $type->declaration->kind === record_kind::structure && $type->base() === null;
		return $vectors ? lowered_stored_value::native_members($type, sequences: true) : self::word_and_string_fields($type);
	}

	/** Check whether native word and string fields cover the complete record. */
	public static function word_and_string_fields(type_definition $type): bool
	{
		foreach ($type->declaration->fields as $field) {
			if (!lowered_stored_value::direct_member($field->type_def(), false)) return false;
		}
		return true;
	}

	/** Scalar fields copy directly. Sequence storage can supply the element's own authored drop. */
	public static function scalar_value_record(type_definition $type, bool $element_drop = false): bool
	{
		if (!$type instanceof record_type_definition
			|| (!$element_drop && $type->declaration->method('__destruct') !== null)) return false;
		$base = $type->base();
		if ($base !== null && !self::scalar_value_record($base)) return false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			if (!self::integer($member) && !Scalar_Function_Lowering::word_scalar($member)
				&& !self::scalar_value_record($member)) return false;
		}
		return true;
	}

	/** Vector slots can retain direct strong or weak fields alongside plain scalar fields. */
	public static function vector_value_record(type_definition $type): bool
	{
		if (self::native_member_record($type)) return true;
		if (!self::managed_record($type) || $type->base() !== null || $type->constructor() !== null || $type->declaration->method('__destruct') !== null) return false;
		$has_owner = false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			if ($member instanceof shared_record_type_definition || $member instanceof weak_record_type_definition) $has_owner = true;
			elseif (!self::integer($member) && !Scalar_Function_Lowering::word_scalar($member)) return false;
		}
		return $has_owner;
	}

	/** Such value records need an owning snapshot at a by-value boundary. */
	public static function nested_drop_value(type_definition $type): bool
	{
		return ($type->storage_facts() & Value_Storage::NESTED_DROP) !== 0;
	}

	/** Published native vector storage shared by direct and named callback parameters. */
	public static function native_vector_storage(type_definition $type): ?string
	{
		$kind = vector_storage_kind::of($type);
		return $kind === vector_storage_kind::integers || $kind === vector_storage_kind::strings ? $kind->value : null;
	}

	/**
	 * Bind the caller's slot for native vectors and integer-valued hashes.
	 * @return array{string, 'view'|'place'}|null
	 */
	public static function collection_borrow(type_definition $type, passing_mode $mode): ?array
	{
		if ($mode === passing_mode::value) return null;
		$storage = self::native_vector_storage($type) ?? Scalar_Function_Lowering::native_integer_hash($type)?->value;
		return $storage === null ? null : [$storage, $mode === passing_mode::readonly_reference ? 'view' : 'place'];
	}

	/** Share the exact positional slots between inline sizing and layout publication.
	 * @return list<lowered_payload_enum_slot>
	 */
	public static function variant_slots(ast_payload_enum_case $variant): array
	{
		$slots = [];
		$last = array_key_last($variant->payloads);
		foreach ($variant->payloads as $position => $payload) {
			$slots[] = self::payload_enum_slot($payload->type, $position, $position === $last);
		}
		return $slots;
	}

	/** Settle the field and the operand strategy, including text reads followed by other arguments. */
	private static function payload_enum_slot(type_definition $type, int $position /** uint32 */, bool $last): lowered_payload_enum_slot
	{
		[$field, $storage] = Physical_Storage::variant($type, $position);
		$operand = match ($storage) {
			'shared' => payload_enum_operand::owner,
			'string' => $last ? payload_enum_operand::text : payload_enum_operand::text_snapshot,
			default => payload_enum_operand::word,
		};
		return new lowered_payload_enum_slot($field, $storage, $type, $operand);
	}

	/** A standard collection has an applied record layout after source admission. */
	public static function collection_record(?type_definition $type): bool
	{
		return $type instanceof record_type_definition && $type->application?->origin->standard_family !== null;
	}

	/** Identify structures requiring managed storage for a field or base subobject. */
	public static function managed_record(type_definition $type): bool
	{
		return $type instanceof record_type_definition && $type->supports_inline_layout()
			&& ($type->storage_facts() & Value_Storage::MANAGED) !== 0;
	}

	/** Use a separate ABI name from every source record layout. */
	public static function optional_record_name(nullable_record_type_definition|aggregate_result_type_definition $type): string
	{
		if ($type instanceof aggregate_result_type_definition) {
			return $type->has_reserved_text_alternatives() ? 'ir_bool_text' : $type->cpp_type();
		}
		return self::OPTIONAL_RECORD_PREFIX . self::symbol($type->payload_type->name);
	}

	/** Keep simple identifiers readable and encode all qualified names without collisions. */
	public static function symbol(string $name): string
	{
		return Link_Identity::symbol($name);
	}

	/** Direct handle storage. Inline records and narrowed views have no direct owner slot. */
	public static function owner_kind(type_definition $type): ?builtin_drop
	{
		return match (Resolved_Value::storage_mode($type)) {
			value_storage_mode::unique => builtin_drop::unique,
			value_storage_mode::weak => builtin_drop::weak,
			value_storage_mode::shared => builtin_drop::shared,
			value_storage_mode::inline => null,
		};
	}

	/** Ordinary synchronous owner signatures exclude the dedicated exception ABI. */
	public static function signature_owner(type_definition $type): ?builtin_drop
	{
		$kind = self::owner_kind($type);
		return $kind === builtin_drop::shared && Scalar_Function_Lowering::error_type($type) !== null ? null : $kind;
	}

	/** Captures and erased signatures keep a class view's base owner or a callable environment. */
	public static function retained_owner(type_definition $type): ?builtin_drop
	{
		if ($type instanceof owned_callable_type) return builtin_drop::shared;
		$owner = Resolved_Value::record_owner($type);
		return $owner === null ? null : self::signature_owner($owner);
	}

	/** These results use the same return convention for a direct call and a dispatch slot. */
	public static function dispatch_result(type_definition $type): bool
	{
		if (Type_Resolution::authored_value_call_collection($type, dispatch_result: true)) return true;
		if ($type instanceof aggregate_result_type_definition && $type->false_only_sentinel()) {
			$payload = $type->payload_type;
			if ($payload instanceof record_type_definition && $payload->name === 'file_stream'
				&& $payload->declaration->archive_owner === 'runtime-io'
				&& Library_Opaque_Record::has_single_owner_layout($payload) && self::managed_record($payload)) return true;
		}
		$type = Type_Resolution::published_collection($type) ?? $type;
		return $type->return_behavior() === return_behavior::no_value || $type->signed_word_scalar() || $type->scalar_kind() === value_kind::string
			|| in_array(vector_storage_kind::of($type), [vector_storage_kind::integers, vector_storage_kind::strings], true)
			|| Scalar_Function_Lowering::stored_native_handle($type) || Scalar_Function_Lowering::native_module_carrier($type)
			|| ($type instanceof dense_storage_type && !Scalar_Function_Lowering::published_text_collection($type) && Scalar_Function_Lowering::sequence_result_element($type, true))
			|| Scalar_Function_Lowering::string_hash($type) || Scalar_Function_Lowering::application_hash_result($type) !== null
			|| self::scalar_value_record($type) || Scalar_Function_Lowering::word_scalar($type) || carrier_storage::direct_name($type) !== null
			|| ($type instanceof enum_type_definition && self::integer_enum($type))
			|| Scalar_Function_Lowering::box_kind($type) !== null
			|| (Library_Opaque_Record::has_single_owner_layout($type) && self::managed_record($type))
			|| self::retained_owner($type) === builtin_drop::shared;
	}

	/** Erased receivers share ordinary parameter storage, including a qualified writable word address. */
	public static function dispatch_parameter(ast_parameter_declaration $parameter): bool
	{
		$type = $parameter->type_def();
		if (Scalar_Function_Lowering::word_hash_storage(Type_Resolution::published_collection($type) ?? $type) !== null) return true;
		if ($parameter->type_reference instanceof ast_variadic_type_reference && self::managed_record($type)) return true;
		if (Type_Resolution::authored_dispatch_snapshot($parameter)) return true;
		if (Type_Resolution::authored_dispatch_reference($parameter)) return true;
		return $parameter->mode === passing_mode::value && (self::integer($type) || $type->scalar_kind() === value_kind::string
			|| Scalar_Function_Lowering::stored_native_handle($type)
			|| carrier_storage::direct_name($type) !== null
			|| Scalar_Function_Lowering::word_scalar($type) || Scalar_Function_Lowering::box_kind($type) !== null
			|| (Library_Opaque_Record::has_single_owner_layout($type) && self::managed_record($type))
			|| self::retained_owner($type) === builtin_drop::shared);
	}

	/** Handle sequence slots have identical pointer storage and distinct retain policies. */
	public static function sequence_handle(type_definition $element): ?builtin_drop
	{
		$kind = self::retained_owner($element);
		return $kind === builtin_drop::unique ? null : $kind;
	}

	public static function shared_slot(type_definition $type): bool
	{
		return self::sequence_handle($type) === builtin_drop::shared;
	}

	public static function handle(type_definition $type): bool
	{
		return $type instanceof owned_callable_type || Resolved_Value::record_owner($type) !== null;
	}

	/** Storage for the full integer domain in the private IR. */
	public static function integer_word_storage(type_definition $type): ?string
	{
		if ($type->integer_fits_int64()) return 'i64';
		return $type->integer_value_bits() === null ? null : 'u64';
	}

	/** One normalized private call word, independent of the width of a borrowed slot. */
	public static function word_value(type_definition $type): bool
	{
		return $type->integer_fits_int64() || self::integer($type)
			|| in_array($type->scalar_kind(), [value_kind::boolean, value_kind::floating], true);
	}

	/** Select the scalar reference spelling only when it differs from the ordinary i64 word. */
	public static function reference_word(type_definition $type): ?string
	{
		$kind = $type->scalar_kind() === value_kind::floating ? 'f64' : self::addressable_word($type);
		return $kind === 'i64' ? null : $kind;
	}

	/** Addressable locals and fields must agree on the width of a borrowed slot. */
	public static function addressable_word(type_definition $type): ?string
	{
		if ($type instanceof enum_type_definition) return self::integer_layout_kind($type->storage());
		return Physical_Storage::byte_member($type) ? self::integer_layout_kind($type) : null;
	}

	/** Normalized scalar storage, including the null placeholder. Field layout may use narrower slots. */
	public static function scalar_storage(type_definition $type): ?string
	{
		return match ($type->scalar_kind()) {
			value_kind::integer => self::integer_word_storage($type),
			value_kind::floating => 'f64',
			value_kind::boolean, value_kind::null => 'i64',
			default => null,
		};
	}

	/** Storage shared by ordinary text locals, parameters, and results. */
	public static function owned_text_storage(type_definition $type): ?string
	{
		return $type->scalar_kind() === value_kind::string ? 'string' : null;
	}

	/** @return array{int,int} Bounds of a normalized signed or unsigned integer word. */
	public static function integer_bounds(string $kind): array
	{
		$signed = $kind[0] === 'i';
		$bits = (int)substr($kind, 1) - (int)$signed;
		$high = PHP_INT_MAX >> (63 - $bits);
		return [$signed ? ~$high : 0, $high];
	}

	/** Exact-width layout for integer storage that keeps its native representation. */
	public static function integer_layout_kind(type_definition $type): ?string
	{
		$bits = $type->integer_value_bits();
		if ($bits === null) return null;
		$signed = $type->integer_is_signed();
		return ($signed ? 'i' : 'u') . ($bits + (int)$signed);
	}

	/** The integer domain needs fewer value bits than the signed IR word. */
	public static function subword_integer(type_definition $type): bool
	{
		$bits = $type->integer_value_bits();
		return $bits !== null && $bits < 63;
	}

	/** Byte has dedicated storage. Other narrow integers use normalized word storage. */
	public static function narrow_integer(type_definition $type): bool
	{
		return !Physical_Storage::byte_member($type) && self::subword_integer($type);
	}

	/** Exact integer keys identified by their 64-bit representation. */
	public static function word_hash_key(type_definition $type): bool
	{
		return self::integer_word_storage($type) !== null;
	}

	public static function integer_enum(enum_type_definition $type): bool
	{
		return $type->backing()->integer_fits_int64();
	}

	public static function integer(type_definition $type): bool
	{
		return $type->signed_word_scalar() || ($type instanceof enum_type_definition && (self::integer_enum($type) || $type->backing()->scalar_kind() === value_kind::string));
	}

	/** Emit a definition only for a storage shape we implement. */
	public static function storage(ast_global_declaration $global, self $layouts): lowered_global
	{
		if ($global instanceof ast_enum_global_declaration) {
			return new lowered_global('g_' . self::symbol($global->name()), $global->initial_tag ?? throw new \LogicException('Unprepared enum global'));
		}
		$type = $global->type_def();
		if (($layout = $layouts->carrier($type)?->direct) !== null) {
			$source = $global->initializer;
			$initial = null;
			if ($source !== null && $global->initialization() !== value_conversion::empty_carrier) {
				$value = $source instanceof ast_string_expression ? $source->bytes()
					: $type->payload_type->evaluate_constant($global->initialization() & ~value_conversion::WRAP, $source);
				if (!is_scalar($value)) Scalar_Lowering::unsupported($global);
				$initial = is_float($value) ? Scalar_Function_Lowering::float_bits($value) : (is_bool($value) ? (int)$value : $value);
			}
			return new lowered_global('g_' . self::symbol($global->name()), $initial, $layout);
		}
		if ($global->parent instanceof ast_record_declaration && self::collection_record($type)) {
			$layouts->require_generic_layout($type);
			$name = 'g_' . self::symbol($global->name());
			$kind = 'r_' . self::symbol($type->name);
			$layout = $layouts->layouts[$kind];
			// A zero-initialized owner is fresh only for compact, descriptor-free buffers.
			foreach ($layout->fields as $field => $_) if ($layout->buffer_slot($field) === null) Scalar_Lowering::unsupported($global);
			$initialize = $global->initializer?->record_call?->initializers ? new scalar_signature('Q_initialize_' . $name, [], null, true) : null;
			return new lowered_global($name, null, $kind, layouts: $layouts->required_layouts[$kind], initializer: $initialize);
		}
		if ($global->parent instanceof ast_record_declaration && $type instanceof type_vector_int64
			&& ($global->initializer === null || $global->initializer instanceof ast_collection_expression)) {
			$words = [];
			foreach ($global->initializer?->elements ?? [] as $i => $element) {
				$value = $type->element_type->evaluate_constant($global->initializer->element_conversion($i), $element);
				if (!is_int($value)) Scalar_Lowering::unsupported($element);
				$words[] = $value;
			}
			return new lowered_global('g_' . self::symbol($global->name()), null, 'vector', $words);
		}
		if ($global->parent instanceof ast_record_declaration && $type instanceof hash_type_definition
			&& ($global->initializer === null || ($global->initializer instanceof ast_collection_expression && !$global->initializer->elements))) {
			$kind = Scalar_Function_Lowering::string_hash($type) ? Scalar_Function_Lowering::native_value_name($type)
				: (Scalar_Function_Lowering::word_hash_storage($type)?->value ?? Scalar_Function_Lowering::application_hash_field($type) ?? (self::scalar_value_record($type->value_type) ? Scalar_Function_Lowering::record_hash($type)?->value : null));
			if ($kind !== null) return new lowered_global('g_' . self::symbol($global->name()), null, $kind);
		}
		if ($type->scalar_kind() === value_kind::string
			&& ($global->initializer === null || ($global->initializer instanceof ast_string_expression && $global->initialization() === value_conversion::identity))) {
			return new lowered_global('g_' . self::symbol($global->name()), $global->initializer?->bytes() ?? '', 'string');
		}
		if ($global->parent instanceof ast_record_declaration && $type instanceof boxed_type_definition && $type->supports_default_static_property() && ($global->initializer === null || $global->initializer->type_def()->scalar_kind() === value_kind::null))
			return new lowered_global('g_' . self::symbol($global->name()), null, $type->name);
		if ($global->parent instanceof ast_record_declaration) {
			if ($type instanceof shared_record_type_definition && !$type->required
				&& ($global->initializer === null || $global->initializer->type_def()->scalar_kind() === value_kind::null)) {
				return new lowered_global('g_' . self::symbol($global->name()), null, 'shared', owner_global_service: 'nullable-shared-owner-globals');
			}
			if ($type instanceof owned_callable_type && $global->initializer === null) {
				$service = Lowered_Callables::synchronous_named($type->signature) ? Lowered_Callables::SYNCHRONOUS_NAMED : null;
				return new lowered_global('g_' . self::symbol($global->name()), null, 'shared', owner_global_service: $service);
			}
		}
		if ($global->initializer !== null && $type->scalar_kind() === value_kind::floating) {
			$value = $type->evaluate_constant($global->initialization(), $global->initializer);
			if (!is_float($value)) Scalar_Lowering::unsupported($global);
			return new lowered_global('g_' . self::symbol($global->name()), Scalar_Function_Lowering::float_bits($value), 'f64');
		}
		if ($global->initializer !== null && $type->scalar_kind() === value_kind::null) {
			return new lowered_global('g_' . self::symbol($global->name()), 0);
		}
		// Prepared integers fit the existing signed word and retain their source identity on the declaration.
		if ($global->initializer === null || ($type->scalar_kind() !== value_kind::integer && $type->scalar_kind() !== value_kind::boolean)) Scalar_Lowering::unsupported($global);
		$value = $type->evaluate_constant($global->initialization(), $global->initializer);
		if (!is_int($value) && !is_bool($value)) Scalar_Lowering::unsupported($global);
		return new lowered_global('g_' . self::symbol($global->name()), (int)$value);
	}
}
