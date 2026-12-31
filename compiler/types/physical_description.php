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
	/** PROPERTIES */
	public private(set) int $size /** uint32 */;
	public private(set) int $alignment /** uint32 */;
	public private(set) int $stride /** uint32 */;

	/** CONSTRUCTOR */
	/** Round up each repeated slot to its required byte alignment. */
	public function __construct(int $size /** uint32 */, int $alignment /** uint32 */)
	{
		if (($size < 1) || ($alignment < 1) || (($alignment & ($alignment - 1)) !== 0)) {
			throw new \LogicException('Expected positive storage with power-of-two alignment');
		}
		$this->size = $size;
		$this->alignment = $alignment;
		$this->stride = self::align($size, $alignment);
	}

	/** METHODS */
	/** The shared ABI aligns range entries and private snapshots alike. Only snapshots have a byte limit. */
	public function fits_shared_storage(?int $limit /** uint32 */): bool
	{
		return $this->alignment <= 8 && ($limit === null || $this->stride <= $limit);
	}

	/** STATIC METHODS */
	/** Round a byte extent up to a known power-of-two alignment. */
	public static function align(int $bytes /** uint32 */, int $alignment /** uint32 */): int /** uint32 */
	{
		return ($bytes + $alignment - 1) & -$alignment;
	}
}

/** Accumulate natural field offsets and the trailing padding of a physical product. */
final class physical_layout_builder
{
	private int $bytes /** uint32 */ = 0;
	private int $alignment /** uint32 */ = 1;

	public function append(int $stride /** uint32 */, int $alignment /** uint32 */): int /** uint32 */
	{
		$start = physical_geometry::align($this->bytes, $alignment);
		$this->alignment = max($this->alignment, $alignment);
		$this->bytes = $start + $stride;
		return $start;
	}

	/** Empty records occupy one addressable byte. */
	public function geometry(): physical_geometry
	{
		$size = max(1, physical_geometry::align($this->bytes, $this->alignment));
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

/** Location and representation of a closed field inside a projected row. */
final class physical_member_layout
{
	public function __construct(public private(set) int $offset /** uint32 */, public private(set) bool $normalized)
	{
	}
}

/** Distinct projections of the same binder may coexist in one private signature. */
enum generic_projection
{
	case element;
	case delivery;
	case member;
	case equality;
	case hashing;
	case presence;
	case table;
	case entry;
	case storage;
	case stride;
	case buffer;
	case inline_buffer;
	case inline_codec;
	case transfer;
	case initialize;
}

/** A declaration-relative demand. Destination overrides belong to a parameter, even for equal binders. */
final class physical_projection
{
	/** PROPERTIES */
	public private(set) int|string $slot;
	public private(set) generic_projection $kind;
	public private(set) ?int $destination /** uint32 */;

	/** CONSTRUCTOR */
	/** Table and entry slots refer to the source input. Other slots refer to a binder or composed path. */
	public function __construct(int|string $slot, generic_projection $kind, ?int $destination /** uint32 */ = null,
		public private(set) ?int $member /** uint32 */ = null)
	{
		$this->slot = $slot;
		$this->kind = $kind;
		$this->destination = $destination;
	}

	/** METHODS */
	/** Stable convention data for comparison across preparation generations.
	 * @return array{int|string,generic_projection} */
	public function tuple(): array
	{
		return [$this->slot, $this->kind];
	}

	public function matches(int|string $slot, generic_projection $kind): bool
	{
		return $this->destination === null && $this->slot === $slot && $this->kind === $kind;
	}

	public function table_input(): bool
	{
		return $this->kind === generic_projection::table || $this->kind === generic_projection::entry;
	}

	/** STATIC METHODS */
	/** Locate a companion demand without decoding an ABI identifier.
	 * @param array<string,physical_projection> $providers */
	public static function name_in(array $providers, int|string $slot, generic_projection $kind): ?string
	{
		foreach ($providers as $name => $reference) {
			if ($reference->matches($slot, $kind)) return $name;
		}
		return null;
	}
}

/** An open description borrows its declaration's promises. No layout or concrete provider is implied. */
final class physical_binder
{
	/** PROPERTIES */
	/** Identity is local to the owning declaration and never serialized. */
	public private(set) generic_parameter_type $parameter;
	public private(set) int|string $slot;

	/** CONSTRUCTOR */
	public function __construct(generic_parameter_type $parameter, int|string $slot)
	{
		$this->parameter = $parameter;
		$this->slot = $slot;
	}

	/** METHODS */
	public function element(): bool
	{
		return $this->parameter->promises(Generic_Capabilities::ELEMENT);
	}

	public function integer(): bool
	{
		return $this->parameter->promises(Generic_Capabilities::INTEGER);
	}

	public function projection(generic_projection $kind): physical_projection
	{
		return new physical_projection($this->slot, $kind);
	}
}
