<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Invoice projection and its diagnostic position in the original source. */
final class invoice_syntax extends provider_syntax
{
	/** @param list<int> $captures */
	public function __construct(int $end, array $captures, public private(set) string $field_name,
		public private(set) int $field_offset /** uint32 */)
	{
		parent::__construct($end, $captures);
	}
}
