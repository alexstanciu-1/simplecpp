<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/physical_resolver.php';

/** Exceptional successor of an executable IR operation. */
interface lowered_operation
{
	public function may_throw(): bool;
}
