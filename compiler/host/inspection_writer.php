<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One transient output row. PHP consumers can also read the ordered fields before JSON encoding. */
final class inspection_writer
{
	/** @var mixed[] */
	public private(set) array $fields /** array<string,mixed> */;

	/** @param mixed[] $fields */
	public function __construct(array $fields /** array<string,mixed> */)
	{
		$this->fields = $fields;
	}

	public function field(string $key, mixed $value): void
	{
		$this->fields[$key] = $value;
	}

	public function append(string $key, mixed $value): void
	{
		$this->fields[$key][] = $value;
	}
}
