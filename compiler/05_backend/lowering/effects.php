<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Exceptional successor of an executable IR operation. */
interface lowered_operation
{
	public function may_throw(): bool;
}
