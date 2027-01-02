<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks inferred types against the declared operation promises.
 * Stage 3. Check promised operations through the same admission rules as concrete operands.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::CAPABILITIES, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M03')]
trait Preparation_Capabilities
{
	/**
	 * Check the selected binding at its source occurrence and watch the nominal contract it relies on.
	 * Stage 3. Check promised operations through the same admission rules as concrete operands.
	 */
	#[Migrated('M03')]
	#[Action('require_capabilities')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function require_generic_capabilities(type_definition $element, ast_node $type_site, int $flags /** int64 */, flavor $flavor): void
	{
		$record = Resolved_Value::declared_record($element);
		if ($record !== null) {
			$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
		}
		Generic_Capabilities::require_argument($element, $type_site, $flags, 'Generic argument', $flavor);
	}
}
