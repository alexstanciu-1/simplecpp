<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical evidence after semantic admission. A value can travel through an
 * address without fitting fixed scratch or supporting range relocation.
 * Stage 3. Settle element borrow requirements before selecting any concrete provider.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::CAPABILITIES, Responsibility::BORROWING)]
#[MigrationPending('M12')]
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
		return Physical_Storage::fits_snapshot($type) && Generic_Capabilities::supports_element($type) ? $slot : null;
	}

	/** Qualified reserved compact layouts reuse their presence-aware payload lifetime. */
	public static function nullable_reserved_element(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof nullable_record_type_definition) return false;
		$payload = $type->payload_type;
		$arguments = $payload->application?->arguments;
		return match (nullable_record_type_definition::reserved_owner($payload)['payload'] ?? null) {
			'vector' => Collection_Transport::matches('nullable_reserved', 'positions', ...$arguments),
			'hash' => Collection_Transport::matches('nullable_reserved', 'entries', ...$arguments),
			default => false,
		};
	}

	/** Managed inline optionals use the payload descriptor under a presence guard. */
	public static function nullable_inline_element(type_definition $type): bool
	{
		if (!Generic_Policy::projected_locals() || !$type instanceof nullable_record_type_definition) return false;
		$payload = $type->payload_type;
		$facts = $payload->storage_facts();
		return ($facts & (Value_Storage::MANAGED | Value_Storage::AUTHORED_DROP_MASK))
			&& self::composed_record($payload) && Lifetime_Evidence::guarded_payload($payload);
	}

	/** An absent slot must be inert before the fallback constructs a new value in place. */
	public static function presence(type_definition $type): ?string
	{
		if (!Resolved_Value::allows_absence($type)) return 'always';
		if (Generic_Policy::projected_locals() && Physical_Storage::published_optional_text($type)
			&& Physical_Storage::describe($type, physical_position::value)?->representation === physical_representation::tagged
			&& self::range($type)) return 'text';
		$payload = Resolved_Value::implicit_nullable_payload($type);
		return $payload && Physical_Storage::direct_field_word($payload) ? 'word' : null;
	}

	/** A live address needs the Element promise and its provider, with no private snapshot or fixed copy recipe. */
	#[Migrated('M12')]
	#[Action('borrow_element')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_COLLECTION)]
	public static function borrow(type_definition $type): bool
	{
		if (!Generic_Capabilities::supports_element($type)) return false;
		if ($type instanceof generic_parameter_type || $type instanceof retained_element_provider
			|| $type instanceof record_type_definition || $type instanceof native_field_value || $type instanceof stored_callable_source) return true;
		if (self::leaf_slot($type)) return true;
		if (value_projection::resolve($type) === value_projection::nullable) {
			$payload = $type->operand_payload();
			return $type instanceof nullable_record_type_definition || $payload instanceof retained_element_provider
				|| $payload->scalar_kind() === value_kind::string;
		}
		if (Physical_Storage::managed_kind($type) !== null)
			return Physical_Storage::describe($type, physical_position::value)?->geometry->fits_shared_storage(null) === true;
		return generic_collection_layout::of($type) !== null;
	}

	/** Scalar and handle conventions shared by direct addresses and fixed copies. */
	private static function leaf_slot(type_definition $type): bool
	{
		if (Physical_Storage::normalized_word_slot($type) || $type->integer_value_bits() === 64
			|| $type->scalar_kind() === value_kind::string) return true;
		if ($type instanceof enum_type_definition) return $type->storage()->integer_fits_int64();
		if (value_projection::resolve($type) === value_projection::nullable) {
			$payload = $type->operand_payload();
			return Physical_Storage::normalized_word_slot($payload) || $payload instanceof enum_type_definition;
		}
		if ($owner = Resolved_Value::record_owner($type)) return Resolved_Value::storage_mode($owner) !== value_storage_mode::unique
			&& !$owner->payload->exception_descendant();
		return false;
	}

	/** An inline destination replaces one scalar independently of managed siblings. */
	public static function writable_leaf(type_definition $type): bool
	{
		return $type->scalar_kind() !== null && Physical_Storage::lifetime($type)?->can_replace();
	}

	/** An exact scalar borrow must agree with the reference ABI without widening a compact slot. */
	public static function borrowable_leaf(type_definition $type): bool
	{
		if (!self::writable_leaf($type)) return false;
		$field = Physical_Storage::describe($type, physical_position::field);
		$value = Physical_Storage::describe($type, physical_position::value);
		return $field && $value && $field->representation === $value->representation && $field->geometry == $value->geometry
			&& $field->encoding == $value->encoding && !$field->guard_offset;
	}

	/** Borrow a live product in place. Managed siblings need no copy or retirement. */
	public static function writable_product(type_definition $element): bool
	{
		return $element instanceof record_type_definition && $element->declaration->kind === record_kind::structure
			&& $element->supports_inline_layout() && !$element->declaration->is_restricted_union
			&& !($element->storage_facts() & (Value_Storage::AUTHORED_DROP_MASK | Value_Storage::IN_PLACE_ONLY));
	}

	/** Member operations can project a composed record independently of its range layout. */
	public static function projection(type_definition $type): bool
	{
		return self::fixed_slot($type) || self::composed_record($type);
	}

	/** An empty owner needs a published header recipe as well as a composed lifetime. */
	public static function initialize(type_definition $type): bool
	{
		return Physical_Storage::owner_offsets($type) && self::composed_record($type);
	}

	/** Reserve the incoming copy and displaced record alongside the live snapshots. */
	public static function staged_replacement(type_definition $type, int $snapshots /** uint32 */): bool
	{
		return self::record_transfer($type) && Physical_Storage::fits_record($type, $snapshots + 2);
	}

	/** A whole record can publish member operations independently of the collection storage profile. */
	public static function record_transfer(type_definition $type): bool
	{
		if (self::composed_record($type)) return true;
		if (!self::writable_product($type) || !Lifetime_Evidence::product($type)
			|| !Generic_Capabilities::supports_element($type) || !self::members($type->declaration)) return false;
		$lifetime = Physical_Storage::lifetime($type);
		return $lifetime?->can_acquire() && $lifetime->can_replace() && $lifetime->can_retire();
	}

	/** A fixed ABI recipe. Materializing a snapshot also requires a separate size and alignment check. */
	public static function fixed_slot(type_definition $type): bool
	{
		// A copy descriptor can exist without a complete Element lifetime, including on an open collection.
		if (!Generic_Capabilities::supports_element($type)) return false;
		if ($type instanceof generic_parameter_type || self::leaf_slot($type) || self::managed_slot($type) !== null
			|| generic_collection_layout::of($type) !== null) return true;
		if ($type instanceof native_module_value) {
			$profile = type_registry::NATIVE_STORAGE[$type->name] ?? null;
			return $profile && $profile['inert_default'] && !$profile['fallible_copy'] && $type->supports_value_copy()
				&& Physical_Storage::fits_snapshot($type);
		}
		if (!$type instanceof record_type_definition || $type->base() || $type->declaration->is_restricted_union
			|| $type->declaration instanceof ast_payload_enum_declaration || $type->declaration->method('__destruct')) return false;
		$fields = $type->declaration->fields;
		if (count($fields) === 1 && current($fields)->type_def()->scalar_kind() === value_kind::string) return true;
		return count($fields) > 0 && count($fields) <= 3 && array_all($fields, static fn($f): bool =>
			Physical_Storage::normalized_word_slot($f->type_def()));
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
			&& Generic_Capabilities::supports_element($type) && Lifetime_Evidence::product($type)
			&& self::members($type->declaration);
	}

	/** Choose a published source reset before falling back to ordinary default initialization. */
	public static function collection_reset(record_type_definition $type): ?reset_intent
	{
		$arguments = self::reset_arguments($type);
		if (!$arguments) return null;
		// Both release paths require the same checked owner. Scalar and text resets have independent grants.
		$owner = type_registry::AUTHORED_SHARED_COLLECTION_RESET || type_registry::AUTHORED_COMPOSED_COLLECTION_RESET
			? self::reset_owner($type, $arguments) : null;
		if ($owner && type_registry::AUTHORED_SHARED_COLLECTION_RESET && self::shared_reset_elements($owner)) {
			return reset_intent::restore_collection_before_release;
		}
		$value = $arguments->collection_element();
		$key = $arguments->collection_key();
		// The source grant supplies the reset recipe. Keyed storage has an independent key lifetime.
		$scalar_reset = $key === null ? type_registry::AUTHORED_SCALAR_VECTOR_RESET : type_registry::AUTHORED_SCALAR_HASH_RESET;
		// The whole hash retires unsigned word keys through their qualified buffer.
		$scalar_key = $key === null || ($key instanceof default_reset_type && $key->scalar_kind() !== null)
			|| ($key->scalar_kind() === value_kind::integer && !$key->integer_is_signed() && $key->integer_value_bits() === 64);
		if ($scalar_reset && $scalar_key && $value instanceof default_reset_type && $value->scalar_kind() !== null) {
			return reset_intent::restore_default;
		}
		if (type_registry::AUTHORED_TEXT_RECORD_RESET && ($key === null || $key->scalar_kind() === value_kind::string)
			&& self::text_record_reset($value)) {
			return reset_intent::restore_default;
		}
		return $owner && type_registry::AUTHORED_COMPOSED_COLLECTION_RESET && self::callback_free_reset_elements($owner)
			? reset_intent::restore_collection_before_release : null;
	}

	/** A weak cache hides its raw slots from ordinary observers. Reset retires the stored weak handles. */
	private static function reset_arguments(record_type_definition $type): ?standard_collection_arguments
	{
		$application = $type->application;
		if (!$application?->weak_cache) return $type->source_arguments();
		$origin = $application->origin;
		return $origin->standard_family !== null && $origin->root()->type_availability->source_collection === $origin->standard_family
			? new standard_collection_application($application) : null;
	}

	/** A text-bearing record uses the existing composed range lifetime during owner reset. */
	private static function text_record_reset(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition || !$type->layout_ready()
			|| $type->declaration->kind !== record_kind::structure || !self::composed_record($type)) return false;
		$fields = $type->declaration->fields;
		return array_any($fields, static fn(ast_instance_field $field): bool => $field->storage_type()->scalar_kind() === value_kind::string)
			&& array_all($fields, static function (ast_instance_field $field): bool {
				$type = $field->storage_type();
				return $type instanceof default_reset_type && $type->scalar_kind() !== null;
			});
	}

	/** A required owner may run an authored callback when its last reference is released. */
	public static function shared_collection_reset(record_type_definition $type): bool
	{
		$arguments = self::reset_owner($type);
		return $arguments && self::shared_reset_elements($arguments);
	}

	/** Only published key and value combinations can retire shared or weak handles after publication. */
	private static function shared_reset_elements(standard_collection_arguments $arguments): bool
	{
		$value = $arguments->collection_element();
		$key = $arguments->collection_key();
		if (Resolved_Value::owner_mode($value) === value_storage_mode::shared && !Resolved_Value::allows_absence($value)) {
			return $key === null || Collection_Transport::matches('reset', 'shared_value_keys', $key);
		}
		if ($key === null) return false;
		if (Resolved_Value::owner_mode($key) === value_storage_mode::shared && !Resolved_Value::allows_absence($key) && $key->has_hash_policy()) {
			return Collection_Transport::matches('reset', 'shared_key_values', $value);
		}
		if (Resolved_Value::owner_mode($value) === value_storage_mode::weak) {
			return self::range($value) && Collection_Transport::matches('reset', 'weak_value_keys', $key);
		}
		if (!$value instanceof record_type_definition) return false;
		$inner = self::reset_owner($value);
		$inner_key = $inner?->collection_key();
		$inner_value = $inner?->collection_element();
		return $inner_key !== null && Resolved_Value::owner_mode($inner_value) === value_storage_mode::shared
			&& !Resolved_Value::allows_absence($inner_value) && self::range($inner_value)
			&& Collection_Transport::matches('reset', 'nested_shared_keys', $key, $inner_key);
	}

	/** Qualify compact owners whose elements can be retired without authored callbacks. */
	public static function callback_free_collection_reset(record_type_definition $type): bool
	{
		$arguments = self::reset_owner($type);
		return $arguments && self::callback_free_reset_elements($arguments);
	}

	private static function callback_free_reset_elements(standard_collection_arguments $arguments): bool
	{
		$key = $arguments->collection_key();
		return ($key === null || Collection_Transport::matches('reset', 'callback_free_keys', $key))
			&& self::callback_free_reset_element($arguments->collection_element());
	}

	/** The source projection identifies the dense owners. Reset moves the old headers aside,
	 * publishes empty storage and retires the displaced owners after publication.
	 */
	private static function reset_owner(record_type_definition $type, ?standard_collection_arguments $arguments = null): ?standard_collection_arguments
	{
		$arguments ??= self::reset_arguments($type);
		if (!$arguments || !$type->layout_ready()) return null;
		$projection = $type->collection_projection($type->application->origin->root()->type_availability);
		if (!$projection || $type->declaration->method('__destruct') || !self::initialize($type)) return null;
		$lifetime = Physical_Storage::lifetime($type);
		if (!$lifetime?->can_initialize() || !$lifetime->can_relocate() || !$lifetime->can_retire()) return null;
		$fields = $type->declaration->fields;
		$key = $arguments->collection_key();
		// The qualified ABI owns one values header, plus keys, saved hashes and buckets for a map.
		if (count($fields) !== ($key === null ? 1 : 4)
			|| !array_all($fields, static fn(ast_instance_field $field): bool => $field->initializer === null)) return null;
		$values = $fields[$projection['values']] ?? null;
		$keys = $fields[$projection['keys'] ?? ''] ?? null;
		if (!$values || !Physical_Storage::compact_header($values->storage_type(), $arguments->collection_element())
			|| ($key !== null && (!$keys || !Physical_Storage::compact_header($keys->storage_type(), $key)))) return null;
		return $arguments;
	}

	/** A nullable slot must also prove callback-free retirement of its live payload. */
	private static function callback_free_reset_element(type_definition $type): bool
	{
		if (!Physical_Storage::lifetime($type)?->can_retire()) return false;
		if (value_projection::resolve($type) === value_projection::nullable) {
			return $type->supports_collection_copy() && self::range($type)
				&& self::callback_free_reset_element($type->operand_payload());
		}
		if ($type instanceof record_type_definition) {
			if ($type->standard_arguments() !== null || $type->application?->weak_cache) {
				$nested = self::reset_owner($type);
				return $nested && $nested->collection_key() === null
					&& Collection_Transport::matches('reset', 'nested_vector_elements', $nested->collection_element());
			}
			return self::composed_record($type) && !$type->declaration instanceof ast_payload_enum_declaration
				&& !($type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
				&& array_all($type->declaration->fields,
					static fn(ast_instance_field $field): bool => self::callback_free_reset_element($field->storage_type()));
		}
		return ($type->scalar_kind() !== null || ($type instanceof enum_type_definition && $type->backing()->integer_fits_int64()))
			&& self::range($type);
	}

	/**
	 * Check settled child providers only. The enclosing record has no published capability yet.
	 * A field-specific inline box transport does not grant standalone Element operations.
	 */
	public static function members(ast_record_declaration $record): bool
	{
		if ($record instanceof ast_payload_enum_declaration) {
			foreach ($record->variants as $variant) {
				foreach ($variant->payloads as $payload) {
					if (!Generic_Capabilities::supports_element($payload->type) || !self::range($payload->type)) return false;
				}
			}
			return true;
		}
		foreach ($record->fields as $field) {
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
			} elseif (count($variant->payloads) !== 1 || $variant->payloads[0]->type?->scalar_kind() !== value_kind::string) return null;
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
		if ($type instanceof stored_callable_source) return Generic_Capabilities::supports_element($type);
		if ($type instanceof native_snapshot_value) {
			if (!isset(type_registry::NATIVE_STORAGE[$type->name]) || !Generic_Capabilities::supports_element($type)) return false;
			return Physical_Storage::describe($type, physical_position::dense_element)?->geometry->fits_shared_storage(null) === true;
		}
		if (self::composed_record($type) || self::scalar_union_slot($type) !== null) return true;
		if (value_projection::resolve($type) === value_projection::nullable) {
			if (!$type->supports_collection_copy()) return false;
			if ($type->operand_payload()->scalar_kind() === value_kind::string) return true;
		}
		return self::fixed_slot($type);
	}
}
