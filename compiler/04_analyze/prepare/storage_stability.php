<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One transient proof per protected selection. Never retain facts across preparation revisions. */
final class Storage_Stability
{
	/** PROPERTIES */
	public private(set) ?storage_effect $conflict = null;

	/** CONSTRUCTOR */
	public function __construct(
		public private(set) storage_interval $interval,
		private ast_expression|ast_local_binding|null $protected = null
	)
	{
	}

	/** METHODS */
	/** Disjoint ordinary locals cannot denote an enclosing collection or an escaped reference slot. */
	public function effect(storage_effect $effect, ?ast_local_binding $binding = null): bool
	{
		if ($this->conflict !== null) return false;
		if ($effect === storage_effect::read) return true;
		if ($effect === storage_effect::write && $binding !== null) {
			if ($this->interval === storage_interval::invocation && $this->protected === null
				&& $binding instanceof ast_parameter_declaration && self::plain($binding->type_def())) return true;
			if ($this->protected === null && $this->interval !== storage_interval::invocation) return false;
			if ($this->interval === storage_interval::iteration && $this->protected instanceof ast_writable_element
				&& ($binding === $this->protected || $binding === $this->protected->parent->key)) return true;
			if ($binding::class === ast_local_declaration::class && $binding !== $this->protected
				&& self::plain($binding->type_def())) return true;
		}
		$this->conflict = $effect;
		return false;
	}

	/** Conversions participate even when the operand itself was an ordinary read. */
	public function conversion(int $operation /** uint16 */): bool
	{
		return value_conversion::preserves_inline_storage($operation) || $this->effect(storage_effect::unknown);
	}

	/** A detached scalar value requires no authored retirement at the end of its scope. */
	public function value(ast_expression $value): bool
	{
		return self::plain($value->type_def()) && $value->observe_storage($this);
	}

	/** Only a callee summary may write the inline receiver itself. */
	public function payload(ast_expression $receiver): bool
	{
		if ($this->interval === storage_interval::invocation && $this->protected === null && $receiver instanceof ast_this_expression) return true;
		$origin = $receiver->reference_origin();
		// The field producer has already proved a scalar leaf and an uninterrupted inline path.
		if ($this->interval === storage_interval::invocation && $this->protected === null
			&& $origin instanceof ast_parameter_declaration) return true;
		return $origin !== null && $this->effect(storage_effect::write, $origin);
	}

	/** STATIC METHODS */
	public static function plain(type_definition $type): bool
	{
		return in_array($type->scalar_kind(), [value_kind::integer, value_kind::floating, value_kind::boolean, value_kind::string], true);
	}
}
