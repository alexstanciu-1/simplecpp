<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Static at each use, including when a generic child supplies the stride. */
final class buffer_policy
{
	public function __construct(public private(set) bool $wide, public private(set) int $slots)
	{
	}
}

/** The retained owner has an additional leading layout pointer. */
enum sequence_header
{
	case retained;
	case compact;
	case wide;

	public static function owner(string $slot): self
	{
		return str_starts_with($slot, 'wide_') ? self::wide : self::compact;
	}

	public function size(): int
	{
		return $this === self::compact ? 16 : 24;
	}

	/** @return array{int,int} Minimum owner bytes and trailing inline metadata bytes. */
	public function inline_geometry(int $inline): array
	{
		// Wide capacity has a spare high bit. A compact heap needs an independent tag.
		return [$this->size() + ($this === self::wide ? 0 : 1), $inline <= 127 ? 1 : ($this === self::wide ? 9 : 5)];
	}

	/** Worst admissible slot geometry in one bounded shared activation. */
	public function shared_bound(int $inline): int
	{
		return $this->layout(Generic_Capabilities::SLOT_BYTES, 8, $inline)['size'];
	}

	/** Qualified little-endian LP64 layout for a heap or inline owner.
	 * Small counts use the trailing discriminator byte. Larger counts need a full counter plus tag.
	 * @return array{size:int,alignment:int,tag:?int,maximum:int} */
	public function layout(int $stride, int $alignment, int $inline = 0): array
	{
		if ($stride < 1 || $alignment < 1 || ($alignment & ($alignment - 1)) || $stride % $alignment)
			throw new \InvalidArgumentException('Invalid buffer element layout');
		$maximum = min($this === self::wide ? PHP_INT_MAX : 4294967295, intdiv(PHP_INT_MAX, $stride));
		if (!$inline) return ['size'=>$this->size(), 'alignment'=>8, 'tag'=>null, 'maximum'=>$maximum];
		if ($inline < 0 || $inline > $maximum || $this === self::retained)
			throw new \InvalidArgumentException('Invalid inline buffer capacity');
		$alignment = max(8, $alignment);
		[$floor, $extra] = $this->inline_geometry($inline);
		if ($inline > intdiv(PHP_INT_MAX - $extra - ($alignment - 1), $stride))
			throw new \OverflowException('Inline buffer layout exceeds target size');
		$size = (max($floor, $stride * $inline + $extra) + $alignment - 1) & -$alignment;
		return ['size'=>$size, 'alignment'=>$alignment, 'tag'=>$size - 1, 'maximum'=>$maximum];
	}

	public function data(): int
	{
		return $this === self::retained ? 8 : 0;
	}

	public function counter(bool $capacity): int
	{
		return $this->data() + 8 + ($capacity ? ($this === self::wide ? 8 : 4) : 0);
	}
}
