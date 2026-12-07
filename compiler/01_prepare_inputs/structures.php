<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One-based line and byte column in a source snapshot, including EOF. */
final class source_location
{
	public readonly int $line /** uint64 */;
	public readonly int $column /** uint64 */;

	public function __construct(int $line /** uint64 */, int $column /** uint64 */)
	{
		$this->line = $line;
		$this->column = $column;
	}
}

/** Immutable input snapshot; every downstream span refers to these exact bytes. */
final readonly class source_file
{
	/** PROPERTIES */
	/**
	 * @var int[]
	 * Element offsets, count can reach 0x100000000.
	 */
	private array $line_starts /** list<uint32> */;
	public string $path;
	public string $content;
	public flavor $flavor;
	public ?Expression_Providers $expressions;

	/** CONSTRUCTOR */
	/** Retain immutable source bytes and build the line-start index for diagnostics. */
	public function __construct(string $path, string $content, flavor $flavor, public ?string $logical_path = null, ?Expression_Providers $expressions = null)
	{
		$this->expressions = $expressions;
		$this->path = $path;
		$this->content = $content;
		$this->flavor = $flavor;

		if (strlen($content) > 4294967295) {
			throw new \LengthException('Source exceeds 32-bit byte capacity');
		}
		$starts = [0];
		$offset = 0;
		while (($newline = strpos($content, "\n", $offset)) !== false) {
			$starts[] = $newline + 1;
			$offset = $newline + 1;
		}
		$this->line_starts = $starts;
	}

	/** METHODS */
	/**
	 * Return one-based line and byte column, including the EOF position.
	 *
	 * $offset: byte position including EOF.
	 * Return: each in 1..0x100000000.
	 */
	public function location(int $offset /** uint32 */): source_location
	{
		if (($offset < 0) || ($offset > strlen($this->content))) {
			throw new \OutOfRangeException('Source offset is outside its snapshot');
		}
		$low = 0;
		$high = count($this->line_starts);
		while (($low + 1) < $high)
		{
			$middle = $low + (($high - $low) >> 1);
			if ($this->line_starts[$middle] <= $offset) {
				$low = $middle;
			}
			else {
				$high = $middle;
			}
		}
		return new source_location($low + 1, $offset - $this->line_starts[$low] + 1);
	}
}
