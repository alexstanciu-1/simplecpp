<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepared delivery permissions for one result in the selected runtime. */
final class async_task_binding
{
	/** PROPERTIES */
	public private(set) bool $cooperative_split_scalar;
	public private(set) bool $cooperative_checked_nullable_int;
	public private(set) bool $cooperative_shared_or_weak;
	public private(set) bool $cooperative_inline_record;
	public private(set) bool $cooperative_collection;
	public private(set) bool $cooperative_checked_unique;

	/** CONSTRUCTOR */
	/** Keep each cooperative delivery permission independent of the other result forms. */
	public function __construct(bool $cooperative_split_scalar = false, bool $cooperative_checked_nullable_int = false,
		bool $cooperative_shared_or_weak = false, bool $cooperative_inline_record = false,
		bool $cooperative_collection = false, bool $cooperative_checked_unique = false)
	{
		$this->cooperative_split_scalar = $cooperative_split_scalar;
		$this->cooperative_checked_nullable_int = $cooperative_checked_nullable_int;
		$this->cooperative_shared_or_weak = $cooperative_shared_or_weak;
		$this->cooperative_inline_record = $cooperative_inline_record;
		$this->cooperative_collection = $cooperative_collection;
		$this->cooperative_checked_unique = $cooperative_checked_unique;
	}

	/** STATIC METHODS */
	/** Earlier default catalogs have no private frame qualification flag. */
	public static function cooperative_words(): bool
	{
		return defined(type_registry::class . '::COOPERATIVE_WORD_FRAMES') && type_registry::COOPERATIVE_WORD_FRAMES;
	}

	/** Prepare direct delivery for the qualified compact collection provider applications. */
	public static function supports_cooperative_collection(type_definition $type): bool
	{
		if (!self::cooperative_words() || !Generic_Policy::compact_buffers()
			|| Resolved_Value::record_layout($type) !== $type || !$type->supports_inline_layout() || !$type->supports_value_copy()) return false;
		$shape = $type->standard_arguments();
		if (!$shape) return false;
		$key = $shape->collection_key();
		return $key === null ? Collection_Transport::matches('cooperative', 'positions', $shape->collection_element())
			: Collection_Transport::matches('cooperative', 'entries', $shape->collection_element(), $key);
	}
}

/** An owned concrete value can publish the shared async recipe on demand. */
trait concrete_async_task
{
	/** Prepared fact: successful task binding for this layout generation, populated only on demand. */
	private ?async_task_binding $task_binding = null;

	protected function supports_async_storage(): bool
	{
		return true;
	}

	/** Cache the concrete task binding after checking delivery support in the selected runtime. */
	public function async_task(): ?async_task_binding
	{
		if ($this->task_binding !== null) return $this->task_binding;
		$cooperative = async_task_binding::cooperative_words();
		$mode = Resolved_Value::storage_mode($this);
		$direct_unique = $cooperative && $mode === value_storage_mode::unique;
		$direct_copyable_owner = $cooperative && ($mode === value_storage_mode::shared || $mode === value_storage_mode::weak)
			&& $this->supports_value_copy() && Resolved_Value::record_owner($this)?->payload->exception_descendant() === false;
		if (async_task_binding::supports_cooperative_collection($this)) {
			return $this->task_binding = new async_task_binding(cooperative_collection: true);
		}
		$direct_record = $cooperative && Resolved_Value::record_layout($this) === $this && $this->supports_cooperative_inline_result();
		if ((!type_registry::HAS_ASYNC_FRAMES && !$direct_unique && !$direct_copyable_owner && !$direct_record)
			|| (!$direct_record && !$this->supports_async_storage())) return null;
		return $this->task_binding = new async_task_binding(cooperative_shared_or_weak: $direct_copyable_owner, cooperative_inline_record: $direct_record);
	}
}

/** The outer alternative owns its state. Its active payload must independently support delivery. */
trait composed_async_task
{
	private ?async_task_binding $task_binding = null;

	/** The payload layout can be invalidated independently of this canonical wrapper. */
	public function async_task(): ?async_task_binding
	{
		// A direct Boolean word does not qualify a separate carrier transport.
		if ($this->payload_type->scalar_kind() === value_kind::boolean
			&& async_task_binding::cooperative_words() && !type_registry::HAS_ASYNC_FRAMES) return null;
		$payload = $this->payload_type->async_task();
		if ($payload === null) return null;
		if ($payload->cooperative_inline_record && !type_registry::HAS_ASYNC_FRAMES) {
			if (Resolved_Value::optional_payload($this) !== $this->payload_type || Resolved_Value::record_layout($this->payload_type) !== $this->payload_type) return null;
			return $this->task_binding ??= new async_task_binding(cooperative_inline_record: true);
		}
		if ($this->result_protocol()?->supports_cooperative_unique_result()) {
			return $this->task_binding ??= new async_task_binding(cooperative_checked_unique: true);
		}
		if ($payload->cooperative_checked_unique || $payload->cooperative_checked_nullable_int
			|| (($payload->cooperative_shared_or_weak || $payload->cooperative_collection)
				&& !type_registry::HAS_ASYNC_FRAMES)) return null;
		if ($payload->cooperative_split_scalar && !type_registry::HAS_ASYNC_FRAMES) {
			// Qualify the wrapper's owned error slot separately from its nullable payload.
			if (!$this instanceof aggregate_result_type_definition || !$this->has_error_alternative()
				|| !$this->payload_type instanceof type_nullable_int64) return null;
			return $this->task_binding ??= new async_task_binding(cooperative_checked_nullable_int: true);
		}
		return $this->task_binding ??= new async_task_binding();
	}
}
