<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Read argument and result conventions from the published signature.
 * Stage 3: preserve ordinary results when only input storage is projected.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::STORAGE)]
#[MigrationPending('M09')]
trait Lowering_Delivery
{
	/** A physical place or view can carry a borrow. A snapshot also has an address but owns separate storage. */
	public function reference_input(int $slot /** uint32 */): bool
	{
		return in_array($this->inputs[$slot] ?? null, ['place', 'view'], true);
	}

	/**
	 * Projecting inputs does not by itself change the return convention.
	 * Stage 3: choose delivery from the result contract independently of projected inputs.
	 */
	#[Migrated('M09')]
	#[Action('result_delivery')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public function uses_element_result(): bool
	{
		return $this->shared !== null && $this->shared->ordinary_result === null;
	}
}
