<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Report each relevant effect in evaluation order. A checked failure by itself leaves storage intact.
 * Stage 3. Preserve effect order and observation intervals when unifying alias checks.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::EFFECTS)]
#[MigrationPending('M08')]
enum storage_effect
{
	case read;
	case write;
	case replace;
	case structural_change;
	case release;
	case reenter;
	case escape;
	case suspend;
	case unknown;
}

/**
 * End of the interval for which a selected address must survive.
 * Stage 3. Check that the selected address survives through the last required operation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
enum storage_interval
{
	case selection;
	case store;
	case read_modify_write;
	case iteration;
	case invocation;
	case reference;
}
