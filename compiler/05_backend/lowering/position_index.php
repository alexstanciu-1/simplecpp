<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Build the prepared scoped index while the ID vector's storage is live and stable. */
final readonly class lowered_position_index implements lowered_operation
{
	public function __construct(public scalar_place $result, public scalar_place $ids, public string $key,
		public int|string $strategy, public int|string|null $budget)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Read the published nullable position after checking the prepared key conversion. */
final readonly class lowered_position_lookup implements lowered_operation
{
	public function __construct(public scalar_place $result, public scalar_place $index, public string $key_type, public int|string $key)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}
