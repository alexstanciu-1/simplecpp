<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical evidence for an admitted compact owner. No lowering or emitter state is required.
 * Unbound parameters are deferred until substitution. Never cache across declaration edits.
 */
final class Physical_Storage
{
	/** PROPERTIES */
	/** @var array<int,array{int,int}> Settled children within this query only. */
	private array $records = [];
	private bool $projection;

	/** CONSTRUCTOR */
	/** A published projection uses the target's reserved nullable-text field. */
	private function __construct(bool $projection = false)
	{
		$this->projection = $projection;
	}

	/** METHODS */
	/** Saturate rejected extents before multiplying, including nested owners. */
	private function owner_bytes(buffer_type_definition $type): int
	{
		$header = $type->wide ? sequence_header::wide : sequence_header::compact;
		if (!$type->inline) return $header->size();
		$layout = self::compact_nullable_text($type) ? [8, 8] : $this->element($type->element_type);
		if (!$layout) return 0;
		[$stride, $alignment] = $layout;
		if ($stride > intdiv(Generic_Capabilities::FRAME_BYTES, $type->inline)) return Generic_Capabilities::FRAME_BYTES + 1;
		return $header->layout($stride, $alignment, $type->inline)['size'];
	}

	/** A dense scalar retains its width. Record members use addressable words except for byte and enum storage.
	 * @return array{int,int}|null Stride and alignment after binding.
	 */
	private function element(type_definition $type, bool $field = false): ?array
	{
		if ($type instanceof generic_parameter_type) return null;
		if ($type instanceof sparse_buffer_type_definition) return [24, 8];
		if (Generic_Policy::projected_locals() && type_exception::uses_handle($type)) return [8, 8];
		if ($type instanceof buffer_type_definition) {
			$size = $this->owner_bytes($type);
			return $size ? [$size, 8] : null;
		}
		if ($type instanceof record_type_definition) return $this->record($type);
		if ($type instanceof nullable_record_type_definition) {
			$layout = $this->record($type->payload_type);
			if ($layout !== null && ($owner = nullable_record_type_definition::reserved_owner($type->payload_type)) !== null) {
				return $layout === [$owner['size'], $owner['alignment']] ? $layout : null;
			}
			return $layout ? [8 + (($layout[0] + 7) & -8), 8] : null;
		}
		$kind = $type instanceof native_snapshot_value ? $type->name : self::managed_kind($type);
		if ($kind !== null) {
			$profile = type_registry::NATIVE_STORAGE[$kind] ?? type_registry::BOXED_STORAGE[$kind];
			$alignment = $profile['alignment'];
			$guard = $field && self::guard_offset($kind) ? $alignment : 0;
			return [$profile['size'] + $guard, $alignment];
		}
		if ($type instanceof nullable_type_definition) {
			$payload = $type->operand_payload();
			if ($type === type_nullable_string::instance() && ($this->projection || Generic_Policy::projected_locals())) {
				$geometry = nullable_type_definition::reserved_layout('nullable_string');
				return $geometry === null ? null : [$geometry['size'], $geometry['alignment']];
			}
			if ($type instanceof published_collection_optional || $payload->scalar_kind() === value_kind::string) return [8, 8];
			$width = $payload->integer_value_bits() === null ? 8 : self::integer_stride($payload);
			return [2 * $width, $width];
		}
		if ($type->scalar_kind() === value_kind::string) {
			return [type_registry::STRING_PROVIDER['size'], type_registry::STRING_PROVIDER['alignment']];
		}
		$width = match (true) {
			$type instanceof enum_type_definition => self::integer_stride($field ? $type->storage() : $type->backing()),
			$field => self::byte_member($type) ? 1 : 8,
			$type->scalar_kind() === value_kind::boolean => 1,
			$type->integer_value_bits() !== null => self::integer_stride($type),
			default => 8,
		};
		return [$width, $width];
	}

	/** Count the discriminant and unique payload positions, or align ordinary fields in declaration order.
	 * @param array<string,int>|null $offsets
	 * @return array{int,int}|null
	 */
	private function record(record_type_definition $type, ?array &$offsets = null): ?array
	{
		$key = spl_object_id($type);
		if (isset($this->records[$key])) return $this->records[$key];
		$record = $type->declaration;
		if ($record instanceof ast_payload_enum_declaration) {
			$widths = ['case_tag' => 8];
			foreach ($record->variants as $variant) {
				foreach ($variant->payloads as $position => $payload) {
					[$field, $kind] = self::variant($payload->type, $position);
					$widths[$field] ??= $kind === 'string' ? type_registry::STRING_PROVIDER['size'] : 8;
				}
			}
			return $this->records[$key] = [array_sum($widths), 8];
		}
		if (($overlay = self::scalar_union_overlay($type)) !== null) return $this->records[$key] = $overlay;
		$alignment = 1;
		// Match the addressable byte used by LLVM 2 for an empty record slot.
		$bytes = $record->fields === [] ? 1 : 0;
		$track_subobjects = Generic_Policy::projected_locals() && $type->tracks_struct_subobjects();
		$completed = 0;
		foreach ($record->fields as $field) {
			$field_type = $field->type_def();
			if ($track_subobjects && $field_type instanceof record_type_definition
				&& ($field_type->storage_facts() & (Value_Storage::AUTHORED_DROP | Value_Storage::NESTED_DROP))) {
				++$completed;
			}
			$child = $this->element($field_type, true);
			if (!$child) return null;
			[$stride, $align] = $child;
			$alignment = max($alignment, $align);
			$bytes = ($bytes + $align - 1) & -$align;
			if ($offsets !== null) $offsets[$field->short_name] = $bytes;
			$bytes += $stride;
			if ($bytes > Generic_Capabilities::FRAME_BYTES) break;
		}
		// Completion words are appended by lowering after the ordinary field layout.
		if ($completed) {
			$alignment = max(8, $alignment);
			$bytes = (($bytes + 7) & -8) + 8 * $completed;
		}
		return $this->records[$key] = [($bytes + $alignment - 1) & -$alignment, $alignment];
	}

	/** STATIC METHODS */
	/** Dense string-backed enums carry an ordinal. Fields use the prepared compact storage. */
	private static function enum_slot(enum_type_definition $type, bool $field): ?type_definition
	{
		if (!$type->prepared()) return null;
		$slot = $field ? $type->storage() : $type->backing();
		return $slot->scalar_kind() === value_kind::string ? type_int64::instance() : $slot;
	}

	/**
	 * Describe settled physical leaves. Aggregate layout and open parameters are separate queries.
	 * A field's addressable width can exceed the logical width of its integer.
	 */
	public static function describe(type_definition $type, physical_position $position): ?physical_type_description
	{
		$field = $position === physical_position::field;
		$guard = 0;
		$integer = null;
		if ($type instanceof enum_type_definition) {
			$integer = self::enum_slot($type, $field);
			if ($integer === null) return null;
			$type = $integer;
			$field = false;
			$representation = physical_representation::scalar;
		}
		elseif (Generic_Policy::projected_locals() && type_exception::uses_handle($type)) {
			$representation = physical_representation::handle;
		}
		elseif (($kind = $type instanceof native_snapshot_value ? $type->name : self::managed_kind($type)) !== null) {
			if (!isset(type_registry::NATIVE_STORAGE[$kind]) && !isset(type_registry::BOXED_STORAGE[$kind])) return null;
			$representation = physical_representation::opaque;
			if ($field) $guard = self::guard_offset($kind);
		}
		elseif ($type instanceof record_owner_type || $type instanceof owned_callable_type) {
			$representation = physical_representation::handle;
		}
		elseif ($type instanceof nullable_type_definition)
		{
			$payload = $type->operand_payload();
			if ($payload->scalar_kind() === value_kind::string) {
				$representation = $type === type_nullable_string::instance() && Generic_Policy::projected_locals()
					? physical_representation::tagged : physical_representation::handle;
			}
			elseif ($payload->scalar_kind() === value_kind::boolean || $payload->scalar_kind() === value_kind::floating
				|| $payload->integer_value_bits() !== null) $representation = physical_representation::tagged;
			else return null;
		}
		elseif ($type->scalar_kind() === value_kind::string) $representation = physical_representation::opaque;
		elseif ($type->integer_value_bits() !== null) {
			$integer = $type;
			$representation = physical_representation::scalar;
		}
		elseif ($type->scalar_kind() === value_kind::boolean || $type->scalar_kind() === value_kind::floating) {
			$representation = physical_representation::scalar;
		}
		else return null;

		$layout = (new self())->element($type, $field);
		if ($layout === null) return null;
		[$size, $alignment] = $layout;
		$encoding = $integer === null ? null : new physical_encoding(8 * self::integer_stride($integer), $integer->integer_is_signed());
		return new physical_type_description($representation, new physical_geometry($size, $alignment), $encoding, $guard);
	}

	/** The inline intrinsic can use a retained cell without changing standalone nullable text. */
	public static function compact_nullable_text(buffer_type_definition $type): bool
	{
		return Generic_Policy::projected_locals() && $type->inline > 0
			&& $type->element_type === type_nullable_string::instance();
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
			if ($arm === type_bool::instance() || type_registry::is_numeric_scalar($arm)) continue;
			if (!$arm instanceof record_type_definition || !$arm->supports_inline_layout() || $arm->base() !== null
				|| $arm->declaration->kind !== record_kind::structure || $arm->declaration->is_restricted_union
				|| $arm->polymorphic() || $arm->declaration->methods !== [] || !$arm->declaration->fields
				|| !array_all($arm->declaration->fields, static fn(ast_instance_field $member): bool =>
					in_array($member->type_def(), [type_int64::instance(), type_int16::instance()], true))) return null;
			$offsets = [];
			$layout = (new self())->record($arm, $offsets);
			if ($layout === null || $layout[1] !== 8 || $layout[0] > Generic_Capabilities::FRAME_BYTES - 8) return null;
			if (array_values($offsets) !== range(0, $layout[0] - 8, 8)) return null;
			$bytes = max($bytes, $layout[0]);
		}
		return [8 + (($bytes + 7) & -8), 8];
	}

	/** A standard collection of independent compact headers has a closed layout even with open elements.
	 * @return array<string,int>|null */
	public static function owner_offsets(type_definition $type, ?int &$width = null): ?array
	{
		if (!Generic_Policy::compact_buffers() || !$type instanceof record_type_definition
			|| !$type->application?->origin->standard_family || !Collection_Roles::mask($type)) return null;
		foreach ($type->declaration->fields as $field) {
			$child = $field->type_def();
			if (!$child instanceof buffer_type_definition || $child->inline || $child->wide) return null;
		}
		$offsets = [];
		$layout = (new self())->record($type, $offsets);
		if (!$layout || $layout[0] > Generic_Capabilities::FRAME_BYTES) return null;
		$width = $layout[0];
		return $offsets;
	}

	/** @return array{size:int,alignment:int,offsets:array<string,int>}|null */
	public static function projection_geometry(record_type_definition $type): ?array
	{
		$offsets = [];
		$layout = (new self(projection: true))->record($type, $offsets);
		if ($layout === null || $layout[0] > Generic_Capabilities::FRAME_BYTES) return null;
		return ['size'=>$layout[0], 'alignment'=>$layout[1], 'offsets'=>$offsets];
	}

	public static function owner(buffer_type_definition $type): int
	{
		return (new self())->owner_bytes($type);
	}

	/** A projected element address is passed directly to the value operations of its binder. */
	public static function exact_member(type_definition $type): bool
	{
		if (record_type_definition::struct_field_type($type) !== $type) return false;
		$layout = new self();
		$value = $layout->element($type);
		return $value !== null && $value === $layout->element($type, true);
	}

	/** Only a materialized snapshot must fit the shared temporary, never the pointee of a borrow. */
	public static function fits_snapshot(type_definition $type, int $limit /** uint32 */ = Generic_Capabilities::SLOT_BYTES): bool
	{
		$layout = (new self())->element($type);
		return $layout && $layout[0] <= $limit && $layout[1] <= 8;
	}

	/** Charge each independently aligned temporary against the shared activation budget. */
	public static function fits_record(record_type_definition $type, int $count /** uint32 */): bool
	{
		$layout = (new self())->record($type);
		return $layout && $layout[0] + $layout[1] - 1 <= intdiv(Generic_Capabilities::FRAME_BYTES, $count);
	}

	public static function byte_member(type_definition $type): bool
	{
		return $type === type_uint8::instance();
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
