<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the storage convention at a use of a canonical definition. */
enum physical_position
{
	case value;
	case field;
	case dense_element;
}

/** Physical leaves carry no permission to perform a source operation. */
enum physical_representation
{
	case scalar;
	case handle;
	case opaque;
	case tagged;
}

/** Concrete byte extents for one slot and its repetition in a range. */
final class physical_geometry
{
	public private(set) int $size /** uint32 */;
	public private(set) int $alignment /** uint32 */;
	public private(set) int $stride /** uint32 */;

	/** Round up each repeated slot to its required byte alignment. */
	public function __construct(int $size /** uint32 */, int $alignment /** uint32 */)
	{
		if (($size < 1) || ($alignment < 1) || (($alignment & ($alignment - 1)) !== 0)) {
			throw new \LogicException('Expected positive storage with power-of-two alignment');
		}
		$this->size = $size;
		$this->alignment = $alignment;
		$this->stride = ($size + $alignment - 1) & -$alignment;
	}
}

/** Integer domain before slot widening. Width includes the sign bit. */
final class physical_encoding
{
	public private(set) int $bits /** uint8 */;
	public private(set) bool $signed;

	public function __construct(int $bits /** uint8 */, bool $signed)
	{
		$this->bits = $bits;
		$this->signed = $signed;
	}
}

/** A settled representation. Zero guard offset means no separate live byte. */
final class physical_type_description
{
	public private(set) physical_representation $representation;
	/** Owns the geometry for this storage convention. */
	public private(set) physical_geometry $geometry;
	/** Owns the integer encoding when the slot carries an integer domain. */
	public private(set) ?physical_encoding $encoding;
	public private(set) int $guard_offset /** uint32 */;

	public function __construct(physical_representation $representation, physical_geometry $geometry,
		?physical_encoding $encoding, int $guard_offset /** uint32 */)
	{
		$this->representation = $representation;
		$this->geometry = $geometry;
		$this->encoding = $encoding;
		$this->guard_offset = $guard_offset;
	}
}
