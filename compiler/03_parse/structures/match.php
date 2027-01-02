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

/** Selection facts shared by ternary, match and coalescing reference arguments. */
trait prepared_reference_selection
{
	/** Prepared fact: a reachable field arm needs its shared receiver through the call. False before binding or after reset. */
	public private(set) bool $retains_reference_receiver = false;

	public function settle_reference_selection(bool $readonly, bool $retain): void
	{
		$this->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
		$this->retains_reference_receiver = $retain;
	}
}

/** A truth consumer tests the selected arm directly. A value consumer uses the joined result. */
abstract class ast_selection_expression extends ast_expression
{
	use prepared_reference_selection;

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
		$this->retains_reference_receiver = false;
	}
}

/** A conditional expression with two alternative results. */
final class ast_ternary_expression extends ast_selection_expression
{
	use published_inputs;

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
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->type_def?->has_scalar_storage_effects() && $proof->condition($this->condition)
			&& ($this->when_true === null || $proof->observe($this->when_true)) && $proof->conversion($this->true_conversion)
			&& $proof->observe($this->when_false)
			&& $proof->conversion($this->false_conversion);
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
	use published_inputs;

	/** PROPERTIES */
	public private(set) ast_expression $subject;
	/** @var ast_match_arm[] Owning arms in written order, including erroneous duplicate labels/defaults. */
	public private(set) array $arms /** list<ast_match_arm> */;

	/** PREP FACTS */
	/** Prepared fact: non-owning final selection after all tests fail. Null until exhaustiveness is proved. */
	public private(set) ?ast_match_arm $fallback = null;
	/** Prepared fact: literal true admits ordered condition tests instead of constant comparisons. */
	public private(set) bool $ordered_conditions = false;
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
	/** Without a written default, exhaustiveness proves the remaining arm. */
	public function settle_dispatch(?ast_match_arm $default, bool $ordered_conditions): void
	{
		$this->fallback = $default ?? $this->arms[array_key_last($this->arms)];
		$this->ordered_conditions = $ordered_conditions;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->fallback = null;
		$this->ordered_conditions = false;
		$this->suspends = false;
	}

	/** Only scalar comparisons and effect-proven results can preserve an enclosing slot. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if (!$this->type_def || $this->suspends || $this->subject->type_def()->scalar_kind() === null || !$this->subject->observe_storage($proof)
			|| $this->type_def()->scalar_kind() === null) return false;
		$conditions = $this->ordered_conditions;
		foreach ($this->arms as $arm) {
			foreach ($arm->labels as $label) {
				if ($conditions ? !$proof->condition($label) : !$proof->value($label)) return false;
			}
			if ($arm->result->type_def() !== $this->type_def() || !$proof->observe($arm->result)) return false;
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
