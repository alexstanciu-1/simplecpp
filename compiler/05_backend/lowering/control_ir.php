<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/effects.php';

/**
 * Destinations remember their lexical depth so an escaping edge can end intervening lifetimes.
 * Stage 3: retain destination depth when resolving cleanup on direct and projected transfers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M10')]
final readonly class lowered_label
{
	public function __construct(public string $name, public int $depth)
	{
	}
}

/**
 * Unconditional transfer to a resolved destination.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
final readonly class lowered_jump
{
	public function __construct(public lowered_label $target)
	{
	}
}

/**
 * Compare two i64 words as integers or binary64 bits and transfer to exactly one successor.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
final readonly class lowered_branch
{
	public function __construct(public string $predicate, public int|string $left, public int|string $right,
		public lowered_label $yes, public lowered_label $no)
	{
	}

	public function floating(): bool
	{
		return in_array($this->predicate, ['oeq', 'une', 'olt', 'ole', 'ogt', 'oge'], true);
	}
}

/**
 * Bound lifetimes of temporaries within a lexical region.
 * Stage 3: keep temporary lifetimes bounded by the lexical region on both operand paths.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME)]
#[MigrationPending('M10')]
final class lowered_region
{
	public bool $allocates_pack = false;
}

/**
 * End of the current lexical region.
 * Stage 3: end the lexical lifetime at the same point for concrete and projected temporaries.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M10')]
enum lowered_scope
{
	case leave;
}

/**
 * End construction's temporary region and leave the published record live.
 * Stage 3: close construction temporaries while preserving the successfully published record.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final class lowered_scope_publish_record
{
	public private(set) scalar_place $record;

	public function __construct(scalar_place $record)
	{
		$this->record = $record;
	}
}

/** Delivery refinements for returns whose storage alone does not determine the ABI. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M11')]
enum return_delivery
{
	case direct;
	case boxed_copy;
	case boxed_value;
	case nullable;
	case exception;
	case builder;
	case indirect_move;
	case indirect_status;
	case staged_word;
	case split_word;
	case buffer_copy;
	case staged_scalar;

	/** Select once for an explicit exit, a resumed return or a function's final value. */
	public static function bind(scalar_signature $signature, scalar_return $kind, int|string|scalar_place $value): self
	{
		if ($kind === scalar_return::integer && $signature->staged_task_scalar) return self::staged_scalar;
		if ($kind !== scalar_return::result) return self::direct;
		if ($value instanceof scalar_place) {
			if ($signature->boxed_result()) return inline_box_type_definition::has_private_tables() ? self::boxed_copy : self::boxed_value;
			if (isset(type_registry::NULLABLE_STORAGE[$value->type])) return self::nullable;
		}
		if ($signature->root_exception_result) return self::exception;
		if (!$value instanceof scalar_place) throw new \LogicException('Expected an addressable result');
		if ($value->transfer_layout === physical_transfer_layout::builder || $value->transfer_layout === physical_transfer_layout::parts)
			return self::builder;
		if ($signature->result_transport === physical_result_transport::compact_indirect)
			return $signature->direct_task_staging() ? self::indirect_move : self::indirect_status;
		if ($signature->result_transport === physical_result_transport::compact_word)
			return $signature->direct_task_staging() ? self::staged_word : self::split_word;
		if ($value->buffer !== null) return self::buffer_copy;
		throw new \LogicException("Unbound physical result $value->type");
	}
}

/**
 * A function return from inside a control-flow region.
 * Stage 3: carry the result through intervening cleanup before reaching the function exit.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M11')]
final class lowered_exit implements lowered_operation
{
	public private(set) return_delivery $delivery;

	public function __construct(scalar_signature $signature, public private(set) scalar_return $kind,
		public private(set) int|string|scalar_place $value)
	{
		$this->delivery = return_delivery::bind($signature, $kind, $value);
	}

	public function may_throw(): bool
	{
		return $this->kind === scalar_return::result || $this->kind === scalar_return::checked || $this->kind === scalar_return::string;
	}
}
