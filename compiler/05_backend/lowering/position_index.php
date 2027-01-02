<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Build the prepared scoped index while the ID vector's storage is live and stable.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
final class lowered_position_index implements lowered_operation
{
	public function __construct(public private(set) scalar_place $result, public private(set) scalar_place $ids, public private(set) string $key,
		public private(set) int|string $strategy, public private(set) int|string|null $budget)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Read the published nullable position after checking the prepared key conversion.
 * Stage 3: keep lookup state and key identity stable across table representations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PROVIDERS)]
#[MigrationPending('M12')]
final class lowered_position_lookup implements lowered_operation
{
	public function __construct(public private(set) scalar_place $result, public private(set) scalar_place $index, public private(set) string $key_type, public private(set) int|string $key)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}
