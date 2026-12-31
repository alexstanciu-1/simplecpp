<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Written type syntax, e.g. int in int value = 8; resolved facts remain on the owning declaration/expression.
 * Nested references use first_child and next_sibling in argument order, e.g. vector<int>.
 */
class ast_type_reference extends ast_node
{
	public private(set) string $name;
	/** Native owning first argument or compound operand; null for a simple type. */
	public private(set) ?ast_type_reference $first_child;
	/** Native owning next type in written order; all siblings attach to the containing type. */
	public private(set) ?ast_type_reference $next_sibling;

	/** $start/$end: token boundaries; an empty range anchors an implicit type. Build sibling chains from the end. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name,
		?ast_type_reference $first_child = null, ?ast_type_reference $next_sibling = null)
	{
		parent::__construct($start, $end);
		$this->name = $name;
		$this->first_child = $first_child;
		$this->next_sibling = $next_sibling;
		for ($child = $first_child; $child !== null; $child = $child->next_sibling) {
			$child->attach($this);
		}
	}

	/** Derive the full written identity for diagnostics, inspection and incremental contracts; no retained copy. */
	public function spelling(): string
	{
		if ($this->first_child === null) {
			return $this->name;
		}
		if ($this->name === 'function') {
			$signature = 'function<' . $this->first_child->spelling() . '(';
			$separator = '';
			for ($part = $this->first_child->next_sibling; $part !== null; $part = $part->next_sibling) {
				$signature .= $separator . $part->spelling();
				$separator = ',';
			}
			return $signature . ')>';
		}
		$name = $this->name . '<';
		$separator = '';
		for ($child = $this->first_child; $child !== null; $child = $child->next_sibling) {
			$name .= $separator . $child->spelling();
			$separator = ',';
		}
		return $name . '>';
	}

}

/** The closing angle shares a token with assignment. Retain its exact source boundary. */
final class ast_joined_type_reference extends ast_type_reference
{
	public function __construct(int $start, int $end, string $name, ?ast_type_reference $child,
		?ast_type_reference $next, private int $closing_end /** uint32 */)
	{
		parent::__construct($start, $end, $name, $child, $next);
	}

	public function byte_end(): int /** uint32 */
	{
		return $this->closing_end;
	}

	public function source_text(): string
	{
		$start = $this->byte_start();
		return substr($this->source()->content, $start, $this->closing_end - $start);
	}
}

/** A trailing T... parameter owns the same storage as vector<T>. */
final class ast_variadic_type_reference extends ast_type_reference
{
	public function __construct(?ast_type_reference $element, int $end, public private(set) bool $read_only = false)
	{
		parent::__construct($element?->start ?? $end - 1, $end, '...', $element);
	}

	public function spelling(): string
	{
		return $this->first_child?->spelling() . ($this->read_only ? '&...' : '...');
	}
}

/** A reference component in a callable signature, e.g. callback<int&,int&>. */
final class ast_callable_reference_component extends ast_type_reference
{
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name,
		?ast_type_reference $child, ?ast_type_reference $next, public private(set) passing_mode $mode)
	{
		parent::__construct($start, $end, $name, $child, $next);
	}

	public function spelling(): string
	{
		return $this->mode->qualify(parent::spelling());
	}
}

/** A fixed-array dimension. A named dimension uses the namespace constant path in name. */
class ast_extent_reference extends ast_type_reference
{
}

/** Written integer argument, e.g. 0x4 in fixed_array<byte, 0x4>. Its token range preserves the authored radix. */
final class ast_extent_literal extends ast_extent_reference
{
	public private(set) int $extent /** int64 */;

	public function __construct(token_list $tokens, int $position /** uint32 */, ?self $next = null)
	{
		parent::__construct($position, $position + 1, $tokens->text_at($position), null, $next);
		$this->extent = type_registry::integer()->literal_value($tokens, $position, $position);
	}
}

/** Infix type syntax such as Base&Readable; the children form one chain in written order. */
final class ast_compound_type_reference extends ast_type_reference
{
	/** Render written operands with their infix separator for diagnostics and signature inspection. */
	public function spelling(): string
	{
		$first = $this->first_child;
		$text = $first->spelling();
		for ($part = $first->next_sibling; $part !== null; $part = $part->next_sibling) {
			$text .= $this->name . $part->spelling();
		}
		return $text;
	}
}

/** Factory target in new static(...), resolved from the called class during body preparation. */
final class ast_called_type_reference extends ast_type_reference
{
}
