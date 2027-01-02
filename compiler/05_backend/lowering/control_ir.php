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

/**
 * A function return from inside a control-flow region.
 * Stage 3: carry the result through intervening cleanup before reaching the function exit.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M11')]
final readonly class lowered_exit implements lowered_operation
{
	public function __construct(public scalar_return $kind, public int|string|scalar_place $value)
	{
	}

	public function may_throw(): bool
	{
		return $this->kind === scalar_return::result || $this->kind === scalar_return::checked || $this->kind === scalar_return::string;
	}
}
