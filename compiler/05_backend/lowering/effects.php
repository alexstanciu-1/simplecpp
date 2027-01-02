<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/physical_resolver.php';

/**
 * Exceptional successor of an executable IR operation.
 * Stage 3: propagate the bound failure edge through both operation paths.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M03')]
interface lowered_operation
{
	public function may_throw(): bool;
}
