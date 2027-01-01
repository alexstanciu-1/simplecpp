<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One transient proof per protected selection. Never retain facts across preparation revisions. */
final class Storage_Stability
{
	public private(set) ?storage_effect $conflict = null;

	public function __construct(
		public private(set) storage_interval $interval,
		private ast_expression|ast_local_binding|null $protected = null
	)
	{
	}

	/** Disjoint ordinary locals cannot denote an enclosing collection or an escaped reference slot. */
	public function effect(storage_effect $effect, ?ast_local_binding $binding = null): bool
	{
		if ($this->conflict !== null) return false;
		if ($effect === storage_effect::read) return true;
		if ($effect === storage_effect::write && $binding !== null && $this->protected !== null) {
			if ($this->interval === storage_interval::iteration && $this->protected instanceof ast_writable_element
				&& ($binding === $this->protected || $binding === $this->protected->parent->key)) return true;
			if ($binding::class === ast_local_declaration::class && $binding !== $this->protected
				&& $binding->type_def()->scalar_kind() !== null) return true;
		}
		$this->conflict = $effect;
		return false;
	}

	/** Conversions participate even when the operand itself was an ordinary read. */
	public function conversion(int $operation /** uint16 */): bool
	{
		return value_conversion::preserves_inline_storage($operation) || $this->effect(storage_effect::unknown);
	}
}
