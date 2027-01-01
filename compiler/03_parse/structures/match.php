<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A case pattern owns fresh positional bindings, e.g. State::Formula($value, $label). */
final class ast_payload_pattern extends ast_expression
{
	/** PROPERTIES */
	public private(set) string $name;
	/** @var list<ast_produced_binding> */
	public private(set) array $bindings /** list<ast_produced_binding> */;
	public private(set) ?ast_payload_enum_case $variant = null;

	/** CONSTRUCTOR */
	/** @param list<ast_produced_binding> $bindings */
	public function __construct(string $name, array $bindings /** list<ast_produced_binding> */,
		int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->name = $name;
		$this->bindings = $bindings;
		$this->attach_children($bindings);
	}

	/** METHODS */
	public function settle_variant(ast_payload_enum_case $case, type_definition $type): void
	{
		$this->variant = $case;
		$this->settle_value($type, null);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->variant = null;
		foreach ($this->bindings as $binding) $binding->reset_preparation();
	}
}

/** One owned match arm, e.g. Kind::Word => classify(); an empty label list denotes default. */
final class ast_match_arm extends ast_node
{
	/** @var ast_expression[] Labels in written order. */
	public private(set) array $labels /** list<ast_expression> */;
	public private(set) ast_expression $result;

	/** @param list<ast_expression> $labels */
	public function __construct(array $labels /** list<ast_expression> */, ast_expression $result,
		int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->labels = $labels;
		$this->result = $result;
		$this->attach_children([...$labels, $result]);
	}
}

/** A truth consumer tests the selected arm directly. A value consumer uses the joined result. */
abstract class ast_selection_expression extends ast_expression
{
	public private(set) bool $condition_only = false;

	public function settle_result(type_definition $type, bool $condition_only = false): void
	{
		$this->settle_value($type, null);
		$this->condition_only = $condition_only;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->condition_only = false;
	}
}

/** A conditional expression with two alternative results. */
final class ast_ternary_expression extends ast_selection_expression
{
	/** CONSTANTS */
	/** Between xor and coalescing in the common expression grammar. */
	public const int PRECEDENCE = 1;

	/** PREP FACTS */
	/** Prepared fact: conversion from the selected true arm or saved Elvis operand to the result type. */
	public int $true_conversion /** uint16 */ = value_conversion::identity;
	/** Prepared fact: conversion from the selected false arm to the result type. */
	public int $false_conversion /** uint16 */ = value_conversion::identity;

	/** CONSTRUCTOR */
	public function __construct(public private(set) ast_expression $condition, public private(set) ?ast_expression $when_true,
		public private(set) ast_expression $when_false, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->attach_children([$condition, $when_true, $when_false]);
	}

	/** METHODS */
	/** Selection stays lazy. No arm may relocate an already selected place. */
	public function preserves_inline_storage(): bool
	{
		return $this->type_def?->scalar_kind() !== null && $this->condition->type_def()->scalar_kind() !== null
			&& $this->condition->preserves_inline_storage() && ($this->when_true?->preserves_inline_storage() ?? true)
			&& $this->when_false->preserves_inline_storage() && value_conversion::preserves_inline_storage($this->true_conversion)
			&& value_conversion::preserves_inline_storage($this->false_conversion);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->true_conversion = value_conversion::identity;
		$this->false_conversion = value_conversion::identity;
	}
}

/** One lazy selection; the syntax inventory owns arms, with no retained label index or prepared tree. */
final class ast_match_expression extends ast_selection_expression
{
	/** PROPERTIES */
	public private(set) ast_expression $subject;
	/** @var ast_match_arm[] Owning arms in written order, including erroneous duplicate labels/defaults. */
	public private(set) array $arms /** list<ast_match_arm> */;

	/** PREP FACTS */
	/** Prepared fact: an operand suspends in the enclosing coroutine. */
	public bool $suspends = false;

	/** CONSTRUCTOR */
	/** @param ast_match_arm[] $arms */
	public function __construct(ast_expression $subject, array $arms /** list<ast_match_arm> */, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->subject = $subject;
		$this->arms = $arms;
		$this->attach_children([$subject, ...$arms]);
	}

	/** METHODS */
	/** Only scalar comparisons and effect-proven results can preserve an enclosing slot. */
	public function preserves_inline_storage(): bool
	{
		if (!$this->type_def || $this->suspends || $this->subject->type_def()->scalar_kind() === null || !$this->subject->preserves_inline_storage()
			|| $this->type_def()->scalar_kind() === null) return false;
		foreach ($this->arms as $arm) {
			if ($arm->result->type_def() !== $this->type_def() || !$arm->result->preserves_inline_storage()) return false;
			foreach ($arm->labels as $label) {
				if ($label->type_def()->scalar_kind() === null || !$label->preserves_inline_storage()) return false;
			}
		}
		return true;
	}

	/** STATIC METHODS */
	/** Literal true selects ordered conditions; do not infer this mode from mutable value facts. */
	public static function is_condition_subject(ast_expression $subject): bool
	{
		return $subject instanceof ast_keyword_expression && $subject->word === 'true';
	}
}

/** A prepared operation per selected source leaf. The syntax tree retains all source operands. */
final class mutation_branches
{
	/** @param array<int,ast_statement> $operations
	 * @param array<int,int> $conversions
	 * @param array<int,type_definition> $payloads */
	public function __construct(public private(set) type_definition $type, public private(set) ?ast_expression $common_slot,
		private array $operations /** map<uint64,ast_statement> */,
		private array $conversions /** map<uint64,uint16> */,
		private array $payloads /** map<uint64,type_definition> */)
	{
	}

	public function operation(ast_expression $leaf): ast_statement
	{
		return $this->operations[spl_object_id($leaf)];
	}

	public function conversion(ast_expression $leaf): int /** uint16 */
	{
		return $this->conversions[spl_object_id($leaf)] ?? value_conversion::identity;
	}

	/** Present payload of a nullable destination selected through coalescing. */
	public function payload(ast_expression $leaf): ?type_definition
	{
		return $this->payloads[spl_object_id($leaf)] ?? null;
	}
}
