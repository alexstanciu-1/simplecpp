<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical evidence after semantic admission. A value can travel through an
 * address without fitting fixed scratch or supporting range relocation.
 */
final class Element_Provider
{
	/** A complete external managed slot. Payload kind never participates in layout selection. */
	public static function managed_slot(type_definition $type): ?string
	{
		if (Generic_Policy::projected_locals() && type_exception::uses_handle($type)) {
			return Generic_Capabilities::supports_element($type) ? 'shared' : null;
		}
		$slot = Physical_Storage::managed_kind($type);
		if ($slot === null) return null;
		$layout = type_registry::NATIVE_STORAGE[$slot] ?? type_registry::BOXED_STORAGE[$slot] ?? null;
		return $layout && $layout['size'] <= Generic_Capabilities::SLOT_BYTES && $layout['alignment'] <= 8
			&& Generic_Capabilities::supports_element($type) ? $slot : null;
	}

	/** Qualified reserved compact layouts reuse their presence-aware payload lifetime. */
	public static function nullable_reserved_element(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof nullable_record_type_definition) return false;
		$payload = $type->payload_type;
		$arguments = $payload->application?->arguments;
		return match (nullable_record_type_definition::reserved_owner($payload)['payload'] ?? null) {
			'vector' => in_array($arguments, [[type_registry::integer()], [type_string::instance()],
				[type_uint8::instance()], [type_bool::instance()], [type_float64::instance()]], true),
			'hash' => in_array($arguments[0] ?? null, [type_registry::integer(), type_string::instance()], true)
				&& in_array($arguments[1] ?? null, [type_registry::integer(), type_uint8::instance(), type_string::instance()], true),
			default => false,
		};
	}

	/** Managed inline optionals use the payload descriptor under a presence guard. */
	public static function nullable_inline_element(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof nullable_record_type_definition) return false;
		$payload = $type->payload_type;
		$facts = $payload->storage_facts();
		if ($facts & Value_Storage::NESTED_DROP) return self::nullable_inline_nested_payload($payload);
		return ($facts & (Value_Storage::MANAGED | Value_Storage::AUTHORED_DROP))
			&& self::composed_record($payload) && self::nullable_inline_fields($payload, managed_leaves: true);
	}

	/** A guarded optional can transfer a fully acquired, default-constructed record tree. */
	public static function nullable_inline_nested_payload(record_type_definition $payload): bool
	{
		return Generic_Policy::projected_locals() && $payload->supports_storage()
			&& ($payload->storage_facts() & Value_Storage::NESTED_DROP)
			&& self::composed_record($payload) && self::nullable_inline_fields($payload, implicit_only: true);
	}

	/** Direct nullable text and shared fields have complete acquire and release under the outer guard. */
	private static function nullable_inline_fields(record_type_definition $type, bool $implicit_only = false, bool $managed_leaves = false): bool
	{
		return $type->declaration->kind === record_kind::structure
			&& (!$implicit_only || $type->constructor() === null)
			&& array_all($type->declaration->fields, static function (ast_instance_field $field) use ($implicit_only, $managed_leaves): bool {
				$child = $field->storage_type();
				if ($child instanceof record_type_definition) return self::nullable_inline_fields($child, $implicit_only);
				if ($managed_leaves && ($child instanceof shared_record_type_definition
					|| ($child instanceof nullable_type_definition && $child->operand_payload() === type_string::instance()))) return true;
				return $child === type_string::instance() || $child === type_bool::instance() || type_registry::is_numeric_scalar($child);
			});
	}

	public static function value(type_definition $type, bool $addressable): bool
	{
		return self::fixed_slot($type) || ($addressable && self::extended($type));
	}

	/** A record method may also carry an independent range projection. */
	public static function projected(type_definition $type, bool $layout): bool
	{
		return $layout ? self::range($type) : (self::fixed_slot($type) || self::composed_record($type));
	}

	/** Descriptor-sized scratch and member-wise copy are available for immutable record transport. */
	private static function extended(type_definition $type): bool
	{
		return Generic_Capabilities::supports_element($type) && ($type instanceof record_type_definition
			|| $type instanceof hash_type_definition || $type instanceof vector_type_definition
			|| ($type instanceof nullable_type_definition && ($type->payload_type instanceof vector_type_definition || $type->payload_type instanceof hash_type_definition))
			|| $type instanceof nullable_record_type_definition || $type instanceof native_field_value
			|| $type instanceof owned_callable_type || $type->integer_value_bits() === 64
			|| ($type instanceof nullable_type_definition && $type->operand_payload()->scalar_kind() === value_kind::string));
	}

	/** Qualify independent, addressable storage bounded by the current scratch convention. */
	public static function fixed_slot(type_definition $type): bool
	{
		if ($type instanceof generic_parameter_type || $type === type_bool::instance() || generic_call_binding::storage_provider($type) !== null) return true;
		if ($type instanceof native_module_value) {
			$profile = type_registry::NATIVE_STORAGE[$type->name] ?? null;
			return $profile && $profile['inert_default'] && !$profile['fallible_copy'] && $type->supports_value_copy()
				&& $profile['size'] <= Generic_Capabilities::SLOT_BYTES && $profile['alignment'] <= 8;
		}
		if ($type instanceof enum_type_definition) return $type->storage()->integer_fits_int64();
		if ($type instanceof nullable_type_definition) {
			$payload = $type->operand_payload();
			return $payload === type_bool::instance() || type_registry::is_numeric_scalar($payload)
				|| ($payload instanceof enum_type_definition && Generic_Capabilities::supports_element($type));
		}
		if ($owner = Resolved_Value::record_owner($type)) return Resolved_Value::storage_mode($owner) !== value_storage_mode::unique
			&& !$owner->payload->exception_descendant();
		if (!$type instanceof record_type_definition || $type->base() || $type->declaration->is_restricted_union
			|| $type->declaration instanceof ast_payload_enum_declaration || $type->declaration->method('__destruct')) return false;
		$fields = $type->declaration->fields;
		if (count($fields) === 1 && current($fields)->type_def() === type_string::instance()) return true;
		return count($fields) > 0 && count($fields) <= 3 && array_all($fields, static fn($f): bool =>
			$f->type_def() === type_bool::instance() || type_registry::is_numeric_scalar($f->type_def()));
	}

	/** An open product has no native layout yet. Require each leaf promise now.
	 * The concrete application still passes both ordinary Element and range checks. */
	public static function open_product(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition || !$type->application || !$type->layout_ready()) return false;
		$record = $type->declaration;
		if (!$record->is_data || $record->base_reference || $record->method('__destruct') || $record->is_restricted_union) return false;
		$open = false;
		foreach ($record->fields as $field) {
			$child = $field->type_def();
			if ($child instanceof generic_parameter_type) {
				if (!$child->promises(Generic_Capabilities::ELEMENT)) return false;
				$open = true;
			} elseif (self::open_product($child)) $open = true;
			elseif (!Generic_Capabilities::supports_element($child) || !self::range($child)) return false;
		}
		return $open;
	}

	/** Check the physical boundary after semantic eligibility, including deferred record fields. */
	public static function require_range(type_definition $element, ast_type_reference $site): void
	{
		if (Generic_Policy::compact_buffers() && !self::range($element)) {
			$reason = self::missing_range_lifetime($element);
			throw new diagnostic($site->source(), $site->byte_start(), 'Unavailable experimental buffer layout: ' . $element->name . $reason);
		}
		$extent = $site->next_sibling;
		if ($extent instanceof ast_extent_literal && $extent->extent > 0) {
			$owner = $element->buffer_type(($extent->next_sibling?->extent ?? 32) === 64, $extent->extent);
			if ($owner->storage_bound() > Generic_Capabilities::FRAME_BYTES)
				throw new diagnostic($site->source(), $site->byte_start(), 'Inline buffer exceeds local storage budget');
		}
	}

	/** Qualify field operations separately from the fixed-size generic scratch ABI. */
	public static function composed_record(type_definition $type): bool
	{
		return Generic_Policy::compact_buffers() && $type instanceof record_type_definition
			&& Generic_Capabilities::supports_element($type) && self::record_lifetime($type);
	}

	/** A text-bearing record uses the existing composed range lifetime during owner reset. */
	public static function text_record_reset(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition || !$type->layout_ready()
			|| $type->declaration->kind !== record_kind::structure || !self::composed_record($type)) return false;
		$fields = $type->declaration->fields;
		return array_any($fields, static fn(ast_instance_field $field): bool => $field->storage_type() === type_string::instance())
			&& array_all($fields, static function (ast_instance_field $field): bool {
				$type = $field->storage_type();
				return $type instanceof default_reset_type && $type->scalar_kind() !== null;
			});
	}

	/** Reset a qualified collection by moving its complete set of compact owners into empty storage. */
	public static function shared_collection_reset(record_type_definition $type): bool
	{
		$family = $type->application?->origin->standard_family;
		$arguments = $type->application?->arguments;
		$value = $arguments[0] ?? null;
		$key = $arguments[1] ?? null;
		$shared_value = $value instanceof shared_record_type_definition && $value->required;
		$qualified = match ($family) {
			'vector' => $shared_value,
			'hash' => ($shared_value && in_array($key, [type_string::instance(), type_uint32::instance()], true))
				|| ($value === type_string::instance() && $key instanceof shared_record_type_definition
					&& $key->required && $key->has_hash_policy())
				|| self::managed_hash_reset($value, $key),
			default => false,
		};
		return $qualified && self::compact_reset_owner($type, $family);
	}

	/** Retire the verified weak slot or a complete nested hash of strong slots. */
	private static function managed_hash_reset(type_definition $value, type_definition $key): bool
	{
		if ($value instanceof weak_record_type_definition) {
			return $key === type_uint32::instance() && self::range($value);
		}
		if (!$value instanceof record_type_definition || ($application = $value->application) === null
			|| $application->origin->standard_family !== 'hash'
			|| $application->origin->root()->type_availability->source_collection !== 'hash') return false;
		[$inner_value, $inner_key] = $application->arguments;
		if (!$inner_value instanceof shared_record_type_definition || !$inner_value->required || !self::range($inner_value)) return false;
		$keys = match ($key) {
			type_string::instance() => in_array($inner_key, [type_string::instance(), type_uint64::instance()], true),
			type_uint32::instance() => $inner_key === type_string::instance(),
			default => false,
		};
		return $keys && self::compact_reset_owner($value, 'hash');
	}

	/** Qualify compact vector and text-keyed hash elements with callback-free retirement. */
	public static function callback_free_collection_reset(record_type_definition $type): bool
	{
		$family = $type->application?->origin->standard_family;
		$arguments = $type->application?->arguments;
		return ($family === 'vector' || ($family === 'hash' && $arguments[1] === type_string::instance()))
			&& self::compact_reset_owner($type, $family) && self::callback_free_reset_element($arguments[0]);
	}

	/** An empty collection has one defaulted compact buffer for each physical field. */
	private static function compact_reset_owner(record_type_definition $type, string $family): bool
	{
		if (!$type->layout_ready() || $type->declaration->method('__destruct') !== null || !self::composed_record($type)) return false;
		$fields = $type->declaration->fields;
		return count($fields) === ($family === 'vector' ? 1 : 4)
			&& array_all($fields, static function (ast_instance_field $field): bool {
				$owner = $field->storage_type();
				return $field->initializer === null && $owner instanceof buffer_type_definition
					&& !$owner->wide && $owner->inline === 0;
			});
	}

	/** Retain the proven scalar, nullable, record and nested vector lifetime paths. */
	private static function callback_free_reset_element(type_definition $type): bool
	{
		if ($type instanceof nullable_type_definition) {
			return $type->supports_collection_copy() && self::range($type)
				&& self::callback_free_reset_element($type->operand_payload());
		}
		if ($type instanceof record_type_definition) {
			$family = $type->application?->origin->standard_family;
			if ($family !== null) {
				return $family === 'vector' && self::compact_reset_owner($type, $family)
					&& in_array($type->application->arguments, [[type_registry::integer()], [type_string::instance()]], true);
			}
			return $type->layout_ready() && self::composed_record($type)
				&& !$type->declaration instanceof ast_payload_enum_declaration
				&& !($type->storage_facts() & (Value_Storage::AUTHORED_DROP | Value_Storage::NESTED_DROP))
				&& array_all($type->declaration->fields,
					static fn(ast_instance_field $field): bool => self::callback_free_reset_element($field->storage_type()));
		}
		return ($type->scalar_kind() !== null || ($type instanceof enum_type_definition && $type->backing()->integer_fits_int64()))
			&& self::range($type);
	}

	/** Called while publishing the record's Element bit. Query settled children only.
	 * The range provider moves into inactive storage and can shift by the same
	 * nonthrowing field transfers after releasing the old physical slot.
	 */
	public static function record_lifetime(record_type_definition $type): bool
	{
		if (!Generic_Policy::compact_buffers() || !$type->supports_inline_layout()
			|| $type->polymorphic() || $type->base() || $type->declaration->is_restricted_union) return false;
		if ($type->declaration instanceof ast_payload_enum_declaration) {
			foreach ($type->declaration->variants as $variant) {
				foreach ($variant->payloads as $payload) {
					if (!Generic_Capabilities::supports_element($payload->type) || !self::range($payload->type)) return false;
				}
			}
			return true;
		}
		if (!$type->declaration->fields) return $type->declaration->kind === record_kind::structure
			&& $type->declaration->methods === [];
		$drop = $type->declaration->method('__destruct');
		if ($drop && ($drop->is_private || $drop->is_protected)) return false;
		foreach ($type->declaration->fields as $field) {
			$t = $field->type_def();
			if ($t instanceof record_type_definition) {
				if (!self::composed_record($t)) return false;
			} elseif (!self::range($t)
				&& !($t instanceof inline_box_type_definition && $t->supports_composed_element_field())) return false;
		}
		return true;
	}

	/** A scalar overlay has one opaque lifetime across both active arms and the unset state.
	 * @return array{int,int}|null
	 */
	public static function scalar_union_slot(type_definition $type): ?array
	{
		return Generic_Policy::compact_buffers() && $type instanceof record_type_definition
			&& Generic_Capabilities::supports_element($type) ? Physical_Storage::scalar_union_overlay($type) : null;
	}

	/** One shared text slot is qualified when every nonempty case has one canonical string. */
	public static function tagged_text_empty_case(record_type_definition $type): ?int
	{
		$record = $type->declaration;
		if (!Generic_Policy::projected_locals() || !$record instanceof ast_payload_enum_declaration
			|| count($record->variants) < 2) return null;
		$empty = null;
		foreach ($record->variants as $variant) {
			if ($variant->payloads === []) {
				if ($empty !== null) return null;
				$empty = $variant->tag;
			} elseif (count($variant->payloads) !== 1 || $variant->payloads[0]->type !== type_string::instance()) return null;
		}
		return $empty;
	}

	/** LLVM 2 needs whole-slot lifetime operations when presence or a case tag guards managed fields. */
	private static function missing_range_lifetime(type_definition $type): string
	{
		if (!Generic_Policy::projected_locals()) return '';
		if ($type instanceof nullable_record_type_definition) {
			$payload = $type->payload_type;
			if (($payload->storage_facts() & Value_Storage::MANAGED)
				&& nullable_record_type_definition::reserved_owner($payload) === null && !self::nullable_inline_element($type)) {
				return ' needs presence-aware range lifetime';
			}
		} elseif ($type instanceof record_type_definition && $type->declaration instanceof ast_payload_enum_declaration
			&& ($type->storage_facts() & Value_Storage::MANAGED) && !self::composed_record($type)) {
			return ' needs active-case range lifetime';
		}
		return '';
	}

	/** A compact owner needs a complete element lifetime independent of its own address. */
	public static function range(type_definition $type): bool
	{
		if ($type instanceof buffer_type_definition || $type instanceof sparse_buffer_type_definition) return self::range($type->element_type);
		if (self::missing_range_lifetime($type) !== '') return false;
		if ($type instanceof nullable_record_type_definition) {
			if (self::nullable_reserved_element($type)) return true;
			if (nullable_record_type_definition::reserved_owner($type->payload_type) !== null || !self::composed_record($type->payload_type)) return false;
			// A standard provider's compact buffer uses the composed range lifetime.
			// Preserve the corresponding published optional element permission.
			$published = Type_Resolution::published_collection($type->payload_type);
			return $published ? Type_Resolution::nullable_value($published)?->supports_collection_copy() === true
				: $type->supports_collection_copy();
		}
		if (generic_call_binding::collection($type)) return false;
		// An owned target uses the ordinary retained shared slot, independent of its signature.
		if ($type instanceof owned_callable_type) return Generic_Capabilities::supports_element($type);
		if ($type instanceof native_snapshot_value) {
			$profile = type_registry::NATIVE_STORAGE[$type->name] ?? null;
			return $profile && $profile['alignment'] <= 8 && Generic_Capabilities::supports_element($type);
		}
		if (self::composed_record($type) || self::scalar_union_slot($type) !== null) return true;
		if ($type instanceof nullable_type_definition) {
			if (!$type->supports_collection_copy()) return false;
			if ($type->operand_payload()->scalar_kind() === value_kind::string) return true;
		}
		return self::fixed_slot($type);
	}
}
