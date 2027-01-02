<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Publish requirements while visiting the selected operation, preserving its exact source occurrence.
 * Stage 3. Keep ordinary facts on the prepared node. Lowering should bind unresolved providers from the
 * same occurrence, keeping the order of effects and the distinction between a borrow and a snapshot.
 * The current optional collector still chooses shared conventions. Move that decision in M04.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
trait Semantic_Requirements
{
	/** Publish a settled input once. A missing provider retires only the shared
	 * candidate. Source checking and the independent lifetime proofs continue. */
	#[Action('publish_input')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		if (!$this->requirements) return;
		if ($output) $this->requirements->exclude_worker();
		if (!Generic_Routes::attempt(fn() => $delivery ? $this->requirements->delivery($value)
			: $this->requirements->input($value), $this->generic_failure))
			$this->requirements = null;
	}
}
