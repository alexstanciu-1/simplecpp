<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One resolved task ABI, shared by signature admission, dependency collection and C++ lowering. */
final class async_task_binding
{
	/** PROPERTIES */
	private string $identity;

	/** CONSTRUCTOR */
	public function __construct(string $identity, public private(set) bool $cooperative_split_scalar = false,
		public private(set) bool $cooperative_checked_nullable_int = false, public private(set) bool $cooperative_shared_or_weak = false,
		public private(set) bool $cooperative_inline_record = false, public private(set) bool $cooperative_collection = false,
		public private(set) bool $cooperative_checked_unique = false)
	{
		$this->identity = $identity;
	}

	/** METHODS */
	/**
	 * A suspending unit needs the complete promise. The emitter collects private demand by concrete task name.
	 * @param array<string,bool> $headers
	 * @param array<string,type_definition> $application_results
	 */
	public function require_definition(string $root, type_definition $type, array &$headers /** array<string,bool> */, array &$application_results /** array<string,type_definition> */): string
	{
		$name = $this->cpp_name($root);
		$headers['coroutine'] = true;
		$application_results[$name] = $type;
		return $name;
	}

	/** A producer prototype needs only a forward declaration. */
	public function forward_name(string $root): string
	{
		return 'class ' . $this->cpp_name($root);
	}

	public function cpp_name(string $root): string
	{
		return 'scpp_async_task_' . Cpp_Identifier::qualified_path($this->identity);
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
			|| !$type instanceof record_type_definition || !$type->supports_inline_layout() || !$type->supports_value_copy()) return false;
		$kind = $type->application?->origin->standard_family;
		$arguments = $type->application?->arguments ?? [];
		$word = type_int64::instance();
		$text = type_string::instance();
		return match ($kind) {
			'vector' => $arguments === [$word] || $arguments === [$text],
			'hash' => in_array($arguments, [[$word, $word], [$word, $text], [$text, $text], [$text, $word], [type_uint8::instance(), $word]], true),
			default => false,
		};
	}

	public static function header_path(string $task): string
	{
		return 'units/' . $task . '.hpp';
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

	protected function async_task_identity(): string
	{
		return $this->concrete_identity();
	}

	/** Cache the concrete task binding after checking delivery support in the selected runtime. */
	public function async_task(): ?async_task_binding
	{
		if ($this->task_binding !== null) return $this->task_binding;
		$cooperative = async_task_binding::cooperative_words();
		$direct_unique = $cooperative && $this instanceof unique_record_type_definition;
		$direct_copyable_owner = $cooperative && ($this instanceof shared_record_type_definition || $this instanceof weak_record_type_definition)
			&& !$this->payload->exception_descendant();
		if (async_task_binding::supports_cooperative_collection($this)) {
			return $this->task_binding = new async_task_binding($this->async_task_identity(), cooperative_collection: true);
		}
		$direct_record = $cooperative && $this instanceof record_type_definition && $this->supports_cooperative_inline_result();
		if ((!type_registry::HAS_ASYNC_FRAMES && !$direct_unique && !$direct_copyable_owner && !$direct_record)
			|| (!$direct_record && !$this->supports_async_storage())) return null;
		return $this->task_binding = new async_task_binding($this->async_task_identity(),
			cooperative_shared_or_weak: $direct_copyable_owner, cooperative_inline_record: $direct_record);
	}
}

/** Nominal value tasks keep their original declaration-based publication keys. */
trait nominal_async_task
{
	use concrete_async_task;

	protected function async_task_identity(): string
	{
		return $this->declaration->symbol_key();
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
		if ($this->payload_type === type_bool::instance()
			&& async_task_binding::cooperative_words() && !type_registry::HAS_ASYNC_FRAMES) return null;
		$payload = $this->payload_type->async_task();
		if ($payload === null) return null;
		if ($payload->cooperative_inline_record && !type_registry::HAS_ASYNC_FRAMES) {
			if (!$this instanceof nullable_record_type_definition || !$this->payload_type instanceof record_type_definition) return null;
			return $this->task_binding ??= new async_task_binding($this->concrete_identity(), cooperative_inline_record: true);
		}
		if ($this instanceof aggregate_result_type_definition && $this->supports_cooperative_unique_result()) {
			return $this->task_binding ??= new async_task_binding($this->concrete_identity(), cooperative_checked_unique: true);
		}
		if ($payload->cooperative_checked_unique || $payload->cooperative_checked_nullable_int
			|| (($payload->cooperative_shared_or_weak || $payload->cooperative_collection)
				&& !type_registry::HAS_ASYNC_FRAMES)) return null;
		if ($payload->cooperative_split_scalar && !type_registry::HAS_ASYNC_FRAMES) {
			// Qualify the wrapper's owned error slot separately from its nullable payload.
			if (!$this instanceof aggregate_result_type_definition || !$this->has_error_alternative()
				|| !$this->payload_type instanceof type_nullable_int64) return null;
			return $this->task_binding ??= new async_task_binding($this->concrete_identity(), cooperative_checked_nullable_int: true);
		}
		return $this->task_binding ??= new async_task_binding($this->concrete_identity());
	}
}
