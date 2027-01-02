<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical evidence for an admitted compact owner. No lowering or emitter state is required.
 * Unbound parameters are deferred until substitution. Never cache across declaration edits.
 */
final class Physical_Storage
{
	/** PROPERTIES */
	/** @var array<int,physical_type_description> Owns settled children within this query only. */
	private array $records = [];
	/** @var array<int,true> Active inline layout dependencies. */
	private array $building = [];
	/** A rejected nested owner must propagate its budget failure through enclosing products. */
	private bool $oversized = false;
	private bool $projection;
	private bool $with_lifetime;

	/** CONSTRUCTOR */
	/** A published projection uses the target's reserved nullable-text field. */
	private function __construct(bool $projection = false, bool $with_lifetime = false)
	{
		$this->projection = $projection;
		$this->with_lifetime = $with_lifetime;
	}

	/** METHODS */
	/** Saturate rejected extents before multiplying, including nested owners. */
	private function owner_bytes(buffer_type_definition $type): int
	{
		$header = $type->wide ? sequence_header::wide : sequence_header::compact;
		if (!$type->inline) return $header->size();
		$layout = self::compact_nullable_text($type) ? new physical_geometry(8, 8) : $this->slot($type->element_type)?->geometry;
		if (!$layout) return $this->oversized ? Generic_Capabilities::INLINE_OWNER_BYTES + 1 : 0;
		$stride = $layout->stride;
		$alignment = $layout->alignment;
		if ($stride > intdiv(Generic_Capabilities::INLINE_OWNER_BYTES, $type->inline)) return Generic_Capabilities::INLINE_OWNER_BYTES + 1;
		return $header->layout($stride, $alignment, $type->inline)['size'];
	}

	/** Geometry-only queries during layout preparation never request capability publication. */
	private function description(type_definition $type, physical_representation $representation, physical_geometry $geometry,
		?physical_encoding $encoding = null, int $guard_offset /** uint32 */ = 0, ?physical_composition $composition = null): physical_type_description
	{
		return new physical_type_description($representation, $geometry, $encoding, $guard_offset, $composition,
			$this->with_lifetime ? self::lifetime($type) : null);
	}

	/** Select one physical representation without deriving any semantic permission. */
	private function slot(type_definition $type, bool $field = false): ?physical_type_description
	{
		if ($type instanceof generic_parameter_type) return null;
		if ($type instanceof record_type_definition) return $this->record($type);
		if ($type instanceof nullable_record_type_definition) return $this->optional_record($type);
		if ($type instanceof sparse_buffer_type_definition) {
			return $this->description($type, physical_representation::buffer, new physical_geometry(24, 8));
		}
		if ($type instanceof buffer_type_definition)
		{
			$size = $this->owner_bytes($type);
			if (!$size) return null;
			if ($size > Generic_Capabilities::INLINE_OWNER_BYTES) {
				$this->oversized = true;
				return null;
			}
			return $this->description($type, physical_representation::buffer, new physical_geometry($size, 8));
		}
		if ($type instanceof enum_type_definition) {
			$slot = self::enum_slot($type, $field);
			return $slot === null ? null : $this->slot($slot);
		}
		if (Generic_Policy::projected_locals() && type_exception::uses_handle($type)) {
			return $this->description($type, physical_representation::handle, new physical_geometry(8, 8));
		}
		$kind = $type instanceof native_snapshot_value ? $type->name : self::managed_kind($type);
		if ($kind !== null)
		{
			$profile = type_registry::NATIVE_STORAGE[$kind] ?? type_registry::BOXED_STORAGE[$kind] ?? null;
			if ($profile === null) return null;
			$guard = $field ? self::guard_offset($kind) : 0;
			$alignment = $profile['alignment'];
			$geometry = new physical_geometry($profile['size'] + ($guard ? $alignment : 0), $alignment);
			return $this->description($type, physical_representation::opaque, $geometry, guard_offset: $guard);
		}
		if (($type instanceof record_owner_type) || ($type instanceof owned_callable_type)) {
			return $this->description($type, physical_representation::handle, new physical_geometry(8, 8));
		}
		if ($type instanceof nullable_type_definition) return $this->optional_leaf($type);
		if ($type->scalar_kind() === value_kind::string) {
			$profile = type_registry::STRING_PROVIDER;
			return $this->description($type, physical_representation::opaque,
				new physical_geometry($profile['size'], $profile['alignment']));
		}
		$encoding = null;
		if ($type->integer_value_bits() !== null) {
			$width = self::integer_stride($type);
			$encoding = new physical_encoding(8 * $width, $type->integer_is_signed());
			if ($field && !self::byte_member($type)) $width = 8;
		}
		elseif ($type->scalar_kind() === value_kind::boolean) $width = $field ? 8 : 1;
		elseif ($type->scalar_kind() === value_kind::floating) $width = 8;
		else return null;
		return $this->description($type, physical_representation::scalar, new physical_geometry($width, $width), $encoding);
	}

	/** Published nullable text can reserve a byte inside the payload. Compact cells retain a handle. */
	private function optional_leaf(nullable_type_definition $type): ?physical_type_description
	{
		if (self::published_optional_text($type) && ($this->projection || Generic_Policy::projected_locals())) {
			$layout = nullable_type_definition::reserved_layout('nullable_string');
			if ($layout === null) return null;
			return $this->description($type, physical_representation::tagged,
				new physical_geometry($layout['size'], $layout['alignment']));
		}
		$payload = $type->operand_payload();
		if (($type instanceof published_collection_optional) || ($payload->scalar_kind() === value_kind::string)) {
			return $this->description($type, physical_representation::handle, new physical_geometry(8, 8));
		}
		return $this->description($type, physical_representation::tagged, self::split_scalar($payload));
	}

	/** A reserved owner reuses the whole payload. Other optional records have a leading presence word. */
	private function optional_record(nullable_record_type_definition $type): ?physical_type_description
	{
		$payload = $this->record($type->payload_type);
		if ($payload === null) return null;
		$geometry = $payload->geometry;
		$owner = nullable_record_type_definition::reserved_owner($type->payload_type);
		if ($owner !== null) {
			if (($geometry->size !== $owner['size']) || ($geometry->alignment !== $owner['alignment'])) return null;
			$composition = new physical_composition(['payload'=>0], ['payload'=>$payload]);
		}
		else {
			$layout = new physical_layout_builder();
			$present = $layout->append(8, 8);
			$offset = $layout->append($geometry->stride, $geometry->alignment);
			$geometry = $layout->geometry();
			$composition = new physical_composition(['present'=>$present, 'payload'=>$offset], ['payload'=>$payload]);
		}
		return $this->description($type, physical_representation::tagged, $geometry, composition: $composition);
	}

	/** Cache settled products only within this layout query. Indirect storage ends inline recursion. */
	private function record(record_type_definition $type): ?physical_type_description
	{
		$key = spl_object_id($type);
		if (isset($this->records[$key])) return $this->records[$key];
		if (isset($this->building[$key]) || !$type->layout_ready()) return null;
		$this->building[$key] = true;
		try {
			$result = $this->compose($type);
			if ($result !== null) $this->records[$key] = $result;
			return $result;
		}
		finally {
			unset($this->building[$key]);
		}
	}

	/** Align ordinary members in declaration order. Completion words follow all ordinary fields. */
	private function compose(record_type_definition $type): ?physical_type_description
	{
		$record = $type->declaration;
		if ($record instanceof ast_payload_enum_declaration) return $this->variants($type, $record);
		if ($record->is_restricted_union) {
			$overlay = self::scalar_union_overlay($type);
			if ($overlay === null) return null;
			return $this->description($type, physical_representation::tagged, new physical_geometry(...$overlay));
		}
		$layout = new physical_layout_builder();
		$offsets = $children = $completion = [];
		$track = Generic_Policy::projected_locals() && $type->tracks_struct_subobjects();
		foreach ($record->fields as $field)
		{
			$member = $field->type_def();
			$child = $this->slot($member, true);
			if ($child === null) return null;
			$name = $field->short_name;
			$children[$name] = $child;
			$offsets[$name] = $layout->append($child->geometry->stride, $child->geometry->alignment);
			if ($track && ($member instanceof record_type_definition)
				&& ($member->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)) {
				$completion[$name] = 0;
			}
		}
		foreach ($completion as $name => $_) $completion[$name] = $layout->append(8, 8);
		return $this->description($type, physical_representation::product, $layout->geometry(),
			composition: new physical_composition($offsets, $children, $completion));
	}

	/** Alternatives share a payload position only within the same physical family. */
	private function variants(record_type_definition $type, ast_payload_enum_declaration $record): physical_type_description
	{
		$layout = new physical_layout_builder();
		$offsets = $children = [];
		foreach (self::variant_fields($record) as $field => $kind)
		{
			$child = match ($kind) {
				'string' => $this->slot(type_string::instance()),
				'shared' => new physical_type_description(physical_representation::handle, new physical_geometry(8, 8)),
				'f64' => $this->slot(type_float64::instance()),
				'i64' => $this->slot(type_int64::instance()),
			};
			$children[$field] = $child;
			$offsets[$field] = $layout->append($child->geometry->stride, $child->geometry->alignment);
		}
		return $this->description($type, physical_representation::tagged, $layout->geometry(),
			composition: new physical_composition($offsets, $children));
	}

	/** STATIC METHODS */
	/** A pending declaration has no physical proof. Handles never query the target allocation. */
	public static function lifetime(type_definition $type): ?physical_lifetime
	{
		if ($type instanceof generic_parameter_type) return null;
		if ($type instanceof record_type_definition) return $type->physical_lifetime();
		if ($type instanceof nullable_record_type_definition) return Lifetime_Evidence::optional($type);
		$payload = $type instanceof nullable_enum_type_definition ? $type->payload_type : $type;
		if (($payload instanceof enum_type_definition) && !$payload->prepared()) return null;
		return new physical_lifetime($type->storage_facts());
	}

	/** A projected exception occupies a shared handle. Other managed slots need a complete snapshot. */
	public static function managed_snapshot(type_definition $type): ?string
	{
		if (Generic_Policy::projected_locals() && type_exception::uses_handle($type)) {
			return 'shared';
		}
		$slot = self::managed_kind($type);
		if ($slot === null) return null;
		return self::fits_snapshot($type) ? $slot : null;
	}

	/** Borrow a live address without imposing the fixed snapshot budget. Binders forward a descriptor. */
	public static function element_address(type_definition $type): bool
	{
		if ($type instanceof generic_parameter_type || $type instanceof retained_element_provider
			|| $type instanceof record_type_definition || $type instanceof native_field_value || $type instanceof stored_callable_source) return true;
		if (self::leaf_slot($type)) return true;
		if (value_projection::resolve($type) === value_projection::nullable) {
			$payload = $type->operand_payload();
			return $type instanceof nullable_record_type_definition || $payload instanceof retained_element_provider
				|| $payload->scalar_kind() === value_kind::string;
		}
		if (self::managed_kind($type) !== null)
			return self::address_geometry($type, physical_position::value);
		return generic_collection_layout::of($type) !== null;
	}

	/** Native range operations use dense stride and alignment, independent of fixed snapshot capacity. */
	public static function native_range(type_definition $type): bool
	{
		return isset(type_registry::NATIVE_STORAGE[$type->name]) && self::address_geometry($type, physical_position::dense_element);
	}

	private static function address_geometry(type_definition $type, physical_position $position): bool
	{
		return self::describe($type, $position)?->geometry->fits_shared_storage(null) === true;
	}

	/** Scalar and handle conventions shared by direct addresses and fixed copies. */
	private static function leaf_slot(type_definition $type): bool
	{
		if (self::normalized_word_slot($type) || $type->integer_value_bits() === 64
			|| $type->scalar_kind() === value_kind::string) return true;
		if ($type instanceof enum_type_definition) return $type->storage()->integer_fits_int64();
		if (value_projection::resolve($type) === value_projection::nullable) {
			$payload = $type->operand_payload();
			return self::normalized_word_slot($payload) || $payload instanceof enum_type_definition;
		}
		if ($owner = Resolved_Value::record_owner($type)) return Resolved_Value::storage_mode($owner) !== value_storage_mode::unique
			&& !$owner->payload->exception_descendant();
		return false;
	}

	/** Fixed descriptor shapes after admission. The Element grant already requires value copy.
	 * The caller checks any materialized snapshot against its own budget.
	 */
	public static function fixed_element(type_definition $type): bool
	{
		if ($type instanceof generic_parameter_type || self::leaf_slot($type) || self::managed_snapshot($type) !== null
			|| generic_collection_layout::of($type) !== null) return true;
		if ($type instanceof native_module_value) {
			$profile = type_registry::NATIVE_STORAGE[$type->name] ?? null;
			return $profile && $profile['inert_default'] && !$profile['fallible_copy']
				&& self::fits_snapshot($type);
		}
		if (!$type instanceof record_type_definition || $type->base() || $type->declaration->is_restricted_union
			|| $type->declaration instanceof ast_payload_enum_declaration || $type->declaration->method('__destruct')) return false;
		$fields = $type->declaration->fields;
		if (count($fields) === 1 && current($fields)->type_def()->scalar_kind() === value_kind::string) return true;
		return count($fields) > 0 && count($fields) <= 3 && array_all($fields, static fn($f): bool =>
			self::normalized_word_slot($f->type_def()));
	}

	/** A live member can be replaced without acquiring or retiring its siblings. */
	public static function writable_product(record_type_definition $element): bool
	{
		return $element->supports_inline_layout() && !$element->declaration->is_restricted_union
			&& !($element->storage_facts() & (Value_Storage::AUTHORED_DROP_MASK | Value_Storage::IN_PLACE_ONLY));
	}

	/** Only canonical built-ins have ABI slots independent of a declaration generation.
	 * @return array<string,type_definition> */
	private static function fixed_providers(): array
	{
		static $providers;
		return $providers ??= ['word'=>type_registry::integer(), 'text'=>type_string::instance(), 'bool'=>type_bool::instance()];
	}

	public static function fixed_provider(int|string $slot): ?type_definition
	{
		return is_string($slot) ? (self::fixed_providers()[$slot] ?? null) : null;
	}

	/** Match canonical declaration identity before considering the fixed provider slots.
	 * @param array<int|string,type_definition> $binders */
	public static function binding_position(type_definition $type, array $binders): int|string|null
	{
		$i = array_search($type, $binders, true);
		if ($i !== false) return $i;
		$slot = array_search($type, self::fixed_providers(), true);
		return $slot === false ? null : $slot;
	}

	/** An unbound parameter cannot borrow the promises of a similarly named declaration.
	 * @param array<int|string,type_definition> $binders */
	public static function symbolic(type_definition $type, array $binders): ?physical_binder
	{
		if (!$type instanceof generic_parameter_type) return null;
		$slot = self::binding_position($type, $binders);
		return $slot === null ? null : new physical_binder($type, $slot);
	}

	/** Preserve an explicit width even when it aliases the default word. */
	public static function enum_storage(type_definition $backing, bool $fixed,
		int $minimum /** int64 */, int $maximum /** int64 */): type_definition
	{
		return $fixed ? $backing : type_registry::compact_enum_storage($minimum, $maximum);
	}

	/** Dense string-backed enums carry an ordinal. Fields use the prepared compact storage. */
	private static function enum_slot(enum_type_definition $type, bool $field): ?type_definition
	{
		if (!$type->prepared()) return null;
		$slot = $field ? $type->storage() : $type->backing();
		return $slot->scalar_kind() === value_kind::string ? type_int64::instance() : $slot;
	}

	/** Split scalar carriers reserve one payload-width slot for presence and one for the value. */
	public static function split_scalar(type_definition $payload): physical_geometry
	{
		$width = $payload->integer_value_bits() === null ? 8 : self::integer_stride($payload);
		return new physical_geometry(2 * $width, $width);
	}

	/** A query owns its recursion state and never retains a declaration across edits. */
	public static function describe(type_definition $type, physical_position $position): ?physical_type_description
	{
		return (new self(with_lifetime: true))->slot($type, $position === physical_position::field);
	}

	/** The inline intrinsic can use a retained cell without changing standalone nullable text. */
	public static function compact_nullable_text(buffer_type_definition $type): bool
	{
		return self::compact_text_cell($type->element_type, $type->inline > 0);
	}

	/** The owner and its operations must agree on the projected inline encoding. */
	public static function compact_text_cell(type_definition $element, bool $inline): bool
	{
		return $inline && Generic_Policy::projected_locals() && self::published_optional_text($element);
	}

	/** Scalar kind alone cannot authorize an optional payload's reserved representation. */
	public static function published_optional_text(type_definition $type): bool
	{
		$payload = Resolved_Value::payload($type);
		return $payload?->scalar_kind() === value_kind::string && type_registry::specialize('nullable', $payload) === $type;
	}

	/** Scalar and inline signed-word record arms share a word-aligned payload after the tag.
	 * @return array{int,int}|null
	 */
	public static function scalar_union_overlay(record_type_definition $type): ?array
	{
		$record = $type->declaration;
		if (!$record->is_restricted_union || !$type->supports_inline_layout() || $type->base() !== null
			|| $type->polymorphic() || $record->methods !== [] || !$record->fields) return null;
		$bytes = 8;
		foreach ($record->fields as $field) {
			$arm = $field->type_def();
			if ($arm->scalar_kind() === value_kind::boolean || type_registry::is_numeric_scalar($arm)) continue;
			if (!$arm instanceof record_type_definition || !$arm->supports_inline_layout() || $arm->base() !== null
				|| $arm->declaration->kind !== record_kind::structure || $arm->declaration->is_restricted_union
				|| $arm->polymorphic() || $arm->declaration->methods !== [] || !$arm->declaration->fields
				|| !array_all($arm->declaration->fields, static fn(ast_instance_field $member): bool =>
					in_array($member->type_def(), [type_int64::instance(), type_int16::instance()], true))) return null;
			$layout = (new self())->record($arm);
			if (!$layout || ($layout->geometry->alignment !== 8) || ($layout->geometry->size > Generic_Capabilities::FRAME_BYTES - 8)) return null;
			if (array_values($layout->composition->offsets) !== range(0, $layout->geometry->size - 8, 8)) return null;
			$bytes = max($bytes, $layout->geometry->size);
		}
		return [8 + (($bytes + 7) & -8), 8];
	}

	/** A 32-bit dense header has no inline tail. Its element may still be an open binder. */
	public static function compact_header(type_definition $type, ?type_definition $element = null): bool
	{
		return $type instanceof buffer_type_definition && !$type->wide && $type->inline === 0
			&& ($element === null || $type->element_type === $element);
	}

	/** Requires initialize() to have validated every compact header, including saved hashes and buckets. */
	public static function reset_headers(record_type_definition $type, string $values, ?string $keys,
		type_definition $element, ?type_definition $key): bool
	{
		$fields = $type->declaration->fields;
		if (count($fields) !== ($key === null ? 1 : 4) || !self::lifetime($type)?->can_reset()) return false;
		return isset($fields[$values]) && self::compact_header($fields[$values]->storage_type(), $element)
			&& ($key === null || (isset($fields[$keys]) && self::compact_header($fields[$keys]->storage_type(), $key)));
	}

	/** Bind only the dense fields named by the published projection. Private lookup storage can differ. */
	public static function dense_prefix(record_type_definition $type, string $values_name, ?string $keys): ?structural_collection
	{
		$values = $type->declaration->fields[$values_name]->type_def();
		if (!self::compact_header($values)) return null;
		if ($keys === null) return new structural_collection($values->element_type, $values_name);
		$index = $type->declaration->fields[$keys]->type_def();
		if (!self::compact_header($index)) return null;
		return new structural_collection($values->element_type, $values_name, $keys, $index->element_type);
	}

	/** A standard collection of independent compact headers has a closed layout even with open elements.
	 * @return array<string,int>|null */
	public static function owner_offsets(type_definition $type, ?int &$width = null): ?array
	{
		if (!Generic_Policy::compact_buffers() || !$type instanceof record_type_definition
			|| !$type->application?->origin->standard_family || !Collection_Roles::mask($type)) return null;
		return self::compact_offsets($type, $width);
	}

	/** Physical backing alone confers no standard collection role or initialization grant.
	 * @return array<string,int>|null */
	public static function compact_offsets(record_type_definition $type, ?int &$width /** uint32 */ = null): ?array
	{
		foreach ($type->declaration->fields as $field) {
			if (!self::compact_header($field->type_def())) return null;
		}
		$layout = (new self())->record($type);
		if (!$layout || ($layout->geometry->size > Generic_Capabilities::FRAME_BYTES)) return null;
		$width = $layout->geometry->size;
		return $layout->composition?->offsets;
	}

	/** @return array{size:int,alignment:int,offsets:array<string,int>}|null */
	public static function projection_geometry(record_type_definition $type): ?array
	{
		$layout = (new self(projection: true))->record($type);
		if (!$layout || ($layout->geometry->size > Generic_Capabilities::FRAME_BYTES)) return null;
		return ['size'=>$layout->geometry->size, 'alignment'=>$layout->geometry->alignment, 'offsets'=>$layout->composition?->offsets ?? []];
	}

	public static function owner(buffer_type_definition $type): int
	{
		return (new self())->owner_bytes($type);
	}

	/** An exact scalar borrow must agree with the reference ABI without widening a compact slot. */
	public static function exact_field_address(type_definition $type): bool
	{
		$field = self::describe($type, physical_position::field);
		$value = self::describe($type, physical_position::value);
		return $field && $value && $field->representation === $value->representation && $field->geometry == $value->geometry
			&& $field->encoding == $value->encoding && !$field->guard_offset;
	}

	/** A projected element address is passed directly to the value operations of its binder. */
	public static function exact_member(type_definition $type): bool
	{
		if (record_type_definition::struct_field_type($type) !== $type) return false;
		$layout = new self();
		$value = $layout->slot($type)?->geometry;
		$field = $layout->slot($type, true)?->geometry;
		return $value && $field && ($value->stride === $field->stride) && ($value->alignment === $field->alignment);
	}

	/** Only a materialized snapshot must fit the shared temporary, never the pointee of a borrow. */
	public static function fits_snapshot(type_definition $type, int $limit /** uint32 */ = Generic_Capabilities::SLOT_BYTES,
		?int &$stride /** uint32 */ = null, ?bool &$oversized = null): bool
	{
		$storage = new self();
		$layout = $storage->slot($type)?->geometry;
		$stride = $layout?->stride;
		$oversized = $storage->oversized;
		return $layout && $layout->fits_shared_storage($limit);
	}

	/** Charge each independently aligned temporary against the shared activation budget. */
	public static function fits_record(record_type_definition $type, int $count /** uint32 */): bool
	{
		$layout = (new self())->record($type)?->geometry;
		return $layout && ($layout->size + $layout->alignment - 1 <= intdiv(Generic_Capabilities::FRAME_BYTES, $count));
	}

	/** Only these scalar results can be delivered into an independent normalized word. */
	public static function normalized_word_slot(type_definition $type): bool
	{
		return $type->scalar_kind() === value_kind::boolean || type_registry::is_numeric_scalar($type);
	}

	/** An exact narrow Integer argument can use a call-local slot of its own width. */
	public static function narrow_integer_input(type_definition $type): bool
	{
		return type_registry::is_integer_provider($type) && $type->integer_value_bits() < 63;
	}

	/** A shared field place can transfer these values directly as a word or a normalized flag. */
	public static function direct_field_word(type_definition $type): bool
	{
		return $type->signed_word_scalar() || $type->scalar_kind() === value_kind::boolean;
	}

	public static function byte_member(type_definition $type): bool
	{
		return $type->integer_value_bits() === 8 && !$type->integer_is_signed();
	}

	/** Native and boxed storage has a fixed layout independent of semantic eligibility. */
	public static function managed_kind(type_definition $type): ?string
	{
		if (type_exception::uses_handle($type)) return 'exception';
		if (Generic_Policy::projected_locals() && $type instanceof text_builder_type && isset(type_registry::NATIVE_STORAGE[$type->name])) return $type->name;
		return $type instanceof boxed_type_definition ? $type->name : null;
	}

	/** Native fields with no inert default reserve a separate live byte. */
	public static function guard_offset(string $kind): int
	{
		$profile = type_registry::NATIVE_STORAGE[$kind] ?? null;
		return $profile && !$profile['inert_default'] ? $profile['size'] : 0;
	}

	/**
	 * Preserve the published order of text, owner and word slots, followed by the discriminant.
	 * @return array<string,string>
	 */
	public static function variant_fields(ast_payload_enum_declaration $record): array
	{
		$text = $owners = $fields = [];
		foreach ($record->variants as $variant)
		{
			foreach ($variant->payloads as $position => $payload) {
				[$field, $kind] = self::variant($payload->type, $position);
				if ($kind === 'string') $text[$field] = $kind;
				elseif ($kind === 'shared') $owners[$field] = $kind;
				else $fields[$field] = $kind;
			}
		}
		$fields['case_tag'] = 'i64';
		return $text + $owners + $fields;
	}

	/** Variant payloads at the same position share storage within their physical family.
	 * @return array{string,string} Field name and storage.
	 */
	public static function variant(type_definition $type, int $position): array
	{
		[$prefix, $kind] = match (true) {
			$type instanceof shared_record_type_definition => ['case_owner', 'shared'],
			$type->scalar_kind() === value_kind::string => ['case_text', 'string'],
			$type->scalar_kind() === value_kind::floating => ['case_float', 'f64'],
			default => ['case_word', 'i64'],
		};
		return [$prefix . '_' . $position, $kind];
	}

	/** Integer value bits exclude the sign. */
	public static function integer_stride(type_definition $type): int
	{
		return intdiv($type->integer_value_bits() + (int)$type->integer_is_signed(), 8);
	}
}
