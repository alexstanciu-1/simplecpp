<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Width of a captured integer operation. A projected shift reads its count limit from the parameter descriptor.
 * Stage 3: keep representation evidence separate from the evaluated SSA operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
final class lowered_integer_width
{
	/** A fixed width and a borrowed descriptor are mutually exclusive. */
	public private(set) ?int $bits /** ?uint8 */;
	public private(set) ?lowered_descriptor $descriptor;

	/** Projected words are extended before shifting. Every admitted unsigned value also fits signed i64. */
	public function __construct(int|lowered_descriptor $bits /** uint8|lowered_descriptor */, public private(set) bool $signed)
	{
		if ($bits instanceof lowered_descriptor) {
			if ($bits->role !== descriptor_role::parameter || !$signed) throw new \LogicException('Invalid projected shift width');
			$this->descriptor = $bits;
			$this->bits = null;
		} else {
			if ($bits < 1 || $bits > 64 || ($bits === 64 && !$signed)) throw new \LogicException('Invalid fixed integer width');
			$this->descriptor = null;
			$this->bits = $bits;
		}
	}

	/** The resolver supplies either the declared fixed width or the descriptor of this execution parameter. */
	public static function from_binding(physical_integer_binding $binding): self
	{
		return $binding->descriptor ? new self($binding->descriptor, true) : new self($binding->bits, $binding->signed);
	}
}
