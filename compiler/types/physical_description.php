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
	case product;
	case buffer;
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

	/** The shared ABI aligns range entries and private snapshots alike. Only snapshots have a byte limit. */
	public function fits_shared_storage(?int $limit /** uint32 */): bool
	{
		return $this->alignment <= 8 && ($limit === null || $this->stride <= $limit);
	}
}

/** Accumulate natural field offsets and the trailing padding of a physical product. */
final class physical_layout_builder
{
	private int $bytes /** uint32 */ = 0;
	private int $alignment /** uint32 */ = 1;

	public function append(int $stride /** uint32 */, int $alignment /** uint32 */): int /** uint32 */
	{
		$start = ($this->bytes + $alignment - 1) & -$alignment;
		$this->alignment = max($this->alignment, $alignment);
		$this->bytes = $start + $stride;
		return $start;
	}

	/** Empty records occupy one addressable byte. */
	public function geometry(): physical_geometry
	{
		$size = max(1, ($this->bytes + $this->alignment - 1) & -$this->alignment);
		return new physical_geometry($size, $this->alignment);
	}
}

/** Ordered physical fields. Completion words follow the ordinary fields. */
final class physical_composition
{
	/** @var array<string,int> Byte offsets by physical field name. */
	public private(set) array $offsets;
	/** @var array<string,physical_type_description> Shared ownership of settled children. */
	public private(set) array $children;
	/** @var array<string,int> Completion word offsets by field name. */
	public private(set) array $completion;

	/**
	 * @param array<string,int> $offsets
	 * @param array<string,physical_type_description> $children
	 * @param array<string,int> $completion
	 */
	public function __construct(array $offsets, array $children, array $completion = [])
	{
		$this->offsets = $offsets;
		$this->children = $children;
		$this->completion = $completion;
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
	/** Owns the ordered member layout for a composed representation. */
	public private(set) ?physical_composition $composition;
	/** Shares published lifetime evidence. Geometry-only queries and synthetic slots can omit it. */
	public private(set) ?physical_lifetime $lifetime;
	public private(set) int $guard_offset /** uint32 */;

	/** Bind a representation to the selected storage convention and any requested operation evidence. */
	public function __construct(physical_representation $representation, physical_geometry $geometry,
		?physical_encoding $encoding = null, int $guard_offset /** uint32 */ = 0, ?physical_composition $composition = null,
		?physical_lifetime $lifetime = null)
	{
		$this->representation = $representation;
		$this->geometry = $geometry;
		$this->encoding = $encoding;
		$this->guard_offset = $guard_offset;
		$this->composition = $composition;
		$this->lifetime = $lifetime;
	}
}
