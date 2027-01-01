<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Count independent reservations while preparing one shared body. Check the completed
 * frame separately because forwarding can require padding or staged storage. */
final class shared_scratch
{
	/** CONSTANTS */
	/** One fixed slot covers the current normalized word, string and qualified collection transports. */
	public const int SLOT_BYTES = Generic_Capabilities::SLOT_BYTES;
	public const int FRAME_BYTES = Generic_Capabilities::FRAME_BYTES;
	/** A dynamically aligned slot may start up to seven bytes after the preceding value. */
	public const int ALIGNMENT_PADDING /** uint8 */ = 7;

	/** PROPERTIES */
	public private(set) int $slots /** uint64 */ = 0;

	/** METHODS */
	public function reserve(int $count /** uint64 */ = 1): void
	{
		if ($count < 0) throw new \InvalidArgumentException('Negative scratch reservation');
		$this->slots += $count;
	}

	/** STATIC METHODS */
	/** Reserve whole scratch slots for a local owner before its element is bound. */
	public static function buffer_slots(buffer_type_definition $type): int /** uint32 */
	{
		$header = $type->wide ? sequence_header::wide : sequence_header::compact;
		return intdiv($header->shared_bound($type->inline) + self::SLOT_BYTES - 1, self::SLOT_BYTES);
	}

	/** Bound fixed slots and the padding required for each dynamically aligned forward. */
	public static function fits(int $count /** uint64 */, int $padding /** uint8 */ = 0): bool
	{
		$stride = (self::SLOT_BYTES + $padding + self::ALIGNMENT_PADDING) & ~self::ALIGNMENT_PADDING;
		return $count <= intdiv(self::FRAME_BYTES, $stride);
	}
}
