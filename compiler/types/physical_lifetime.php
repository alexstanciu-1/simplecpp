<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical guarantees of a settled slot. Unknown native evidence never grants an operation. */
final class physical_lifetime
{
	/** PROPERTIES */
	private int $facts /** uint32 */;
	private bool $retirement;
	private bool $transferable;

	/** CONSTRUCTOR */
	/** The declaring layout separately proves access to authored retirement. */
	public function __construct(int $facts /** uint32 */, bool $retirement = true, bool $transferable = true)
	{
		$this->facts = $facts;
		$this->retirement = $retirement;
		$this->transferable = $transferable;
	}

	/** METHODS */
	/** Start inactive backing. Source default construction has its own admission rule. */
	public function can_initialize(): bool
	{
		return (bool)($this->facts & Value_Storage::INACTIVE);
	}

	public function can_acquire(): bool
	{
		return Value_Storage::evidence($this->facts, 'copy_constructible') === true;
	}

	/** Physical assignment can transfer a staged value even without native move assignment. */
	public function can_replace(): bool
	{
		return !($this->facts & Value_Storage::IN_PLACE_ONLY)
			&& ((Value_Storage::evidence($this->facts, 'nothrow_move_assignable') === true)
				|| Value_Storage::can_replace($this->facts));
	}

	public function can_relocate(): bool
	{
		return !($this->facts & Value_Storage::IN_PLACE_ONLY)
			&& (Value_Storage::evidence($this->facts, 'nothrow_move_constructible') === true);
	}

	public function can_retire(): bool
	{
		return $this->retirement && $this->can_discard();
	}

	/** Discard releases acquired resources without running the unpublished value's authored body. */
	public function can_discard(): bool
	{
		return Value_Storage::evidence($this->facts, 'nothrow_destructible') === true;
	}

	/** Copy into staging, replace the destination and retire displaced storage. */
	public function can_copy_replace(): bool
	{
		return $this->can_acquire() && $this->can_replace() && $this->can_retire();
	}

	/** Reinstall empty backing before retiring the displaced owner. */
	public function can_reset(): bool
	{
		return $this->can_initialize() && $this->can_relocate() && $this->can_retire();
	}

	public function supports_element_storage(): bool
	{
		return $this->transferable && ($this->facts & Value_Storage::STORABLE) && $this->can_copy_replace() && $this->can_relocate();
	}
}

/** Derive authored and guarded retirement from already settled children before publishing capabilities. */
final class Lifetime_Evidence
{
	/** A complete product requires an accessible authored body and independently addressable children. */
	public static function product(record_type_definition $type): bool
	{
		$record = $type->declaration;
		if (!$type->supports_inline_layout() || $type->polymorphic() || $type->base() || $record->is_restricted_union) return false;
		if ($record instanceof ast_payload_enum_declaration) return true;
		if (!$record->fields) return ($record->kind === record_kind::structure) && ($record->methods === []);
		$drop = $record->method('__destruct');
		return !$drop || (!$drop->is_private && !$drop->is_protected);
	}

	/** A nullable slot masks the child drop bits and needs a presence-aware retirement path. */
	public static function optional(nullable_record_type_definition $type): ?physical_lifetime
	{
		$payload = $type->payload_type;
		$life = $payload->physical_lifetime();
		if ($life === null) return null;
		$facts = $payload->storage_facts();
		$guarded = !($facts & Value_Storage::AUTHORED_DROP_MASK)
			|| ($life->supports_element_storage() && $type->supports_collection_copy()
				&& (!Generic_Policy::projected_locals() || !($facts & Value_Storage::MANAGED) || self::guarded_payload($payload)));
		return new physical_lifetime($type->storage_facts(), $guarded);
	}

	/** A nested nullable payload must already have a complete transfer contract. */
	public static function nested_payload(record_type_definition $payload): bool
	{
		return ($payload->storage_facts() & Value_Storage::NESTED_DROP) && self::guarded_payload($payload);
	}

	/** Nested authored fields need an implicit constructor at each level under the outer guard. */
	public static function guarded_payload(record_type_definition $payload): bool
	{
		if (!Generic_Policy::projected_locals() || !$payload->supports_storage()
			|| !$payload->physical_lifetime()?->supports_element_storage()) return false;
		$nested = (bool)($payload->storage_facts() & Value_Storage::NESTED_DROP);
		return self::guarded_fields($payload, $nested, !$nested);
	}

	/** Only direct managed leaves can share the enclosing value's active flag. */
	private static function guarded_fields(record_type_definition $type, bool $implicit, bool $managed): bool
	{
		if (($type->declaration->kind !== record_kind::structure) || ($implicit && $type->constructor())) return false;
		foreach ($type->declaration->fields as $field)
		{
			$child = $field->storage_type();
			if ($child instanceof record_type_definition) {
				if (!self::guarded_fields($child, $implicit, false)) return false;
				continue;
			}
			if ($managed && (Resolved_Value::storage_mode($child) === value_storage_mode::shared
				|| (Resolved_Value::allows_absence($child) && Resolved_Value::payload($child)?->scalar_kind() === value_kind::string))) continue;
			if (!in_array($child->scalar_kind(), [value_kind::string, value_kind::boolean], true)
				&& !type_registry::is_numeric_scalar($child)) return false;
		}
		return true;
	}
}
